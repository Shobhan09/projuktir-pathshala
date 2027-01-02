<?php

namespace App\Site;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/* What the admin cancels or closes. Each has a reason, and who did it and when, and can be opened again:

   batch      nobody can enrol. Its students go to another batch, wait for one, or lose the course
   course     it is not on the website any more. Its students finish it, or lose it
   enrolment  one student is out of one course. The order is cancelled too (OrderSync.php)
   student    the id is closed: no login on the website, in the dashboard and in the apps. The roll is kept
   teacher    the same, and the courses are not on the website. The students keep them

   Nothing here gives money back: the office does that itself. */
class Closing extends Model
{
    public const KINDS = [
        'batch' => ['ব্যাচ', 'Batch'],
        'course' => ['কোর্স', 'Course'],
        'enrolment' => ['কোর্স থেকে বাদ', 'Out of a course'],
        'student' => ['শিক্ষার্থীর আইডি', 'Student id'],
        'teacher' => ['শিক্ষকের আইডি', 'Teacher id'],
    ];

    /* The pages: students and teachers are never in one list */
    public const GROUPS = [
        'students' => ['শিক্ষার্থী', 'Students', ['student', 'enrolment']],
        'teachers' => ['শিক্ষক', 'Teachers', ['teacher']],
        'courses' => ['কোর্স ও ব্যাচ', 'Courses & batches', ['course', 'batch']],
    ];

    public const ACTIONS = [
        'batch' => ['ব্যাচ বাতিল', 'Cancel batch'],
        'course' => ['কোর্স বাতিল', 'Cancel course'],
        'enrolment' => ['কোর্স থেকে বাদ', 'Take out of the course'],
        'student' => ['শিক্ষার্থীর আইডি বন্ধ', 'Close student id'],
        'teacher' => ['শিক্ষকের আইডি বন্ধ', 'Close teacher id'],
    ];

    /* What happens to the students */
    public const CHOICES = ['batch' => ['move', 'wait', 'end'], 'course' => ['keep', 'end']];

    private const IN = [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED];

    private static bool $isWorking = false;

    protected $table = 'site_closings';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'reopened_at' => 'datetime'];

    public static function groupOf(string $kind): string
    {
        foreach (self::GROUPS as $group => [, , $kinds]) {
            if (in_array($kind, $kinds, true)) {
                return $group;
            }
        }

        return 'students';
    }

    public static function isClosed(string $kind, ?int $id): bool
    {
        return $id !== null && self::where('active_key', "$kind:$id")->exists();
    }

    /* A list of ids for "where in" */
    public static function ids(string $kind): Builder
    {
        return DB::table('site_closings')->where('kind', $kind)->whereNotNull('active_key')->select('item_id');
    }

    public static function isClosedUser(?User $user): bool
    {
        $kind = ['student' => 'student', 'instructor' => 'teacher'][$user?->role] ?? null;

        return $kind !== null && self::isClosed($kind, $user->id);
    }

    /* The thing itself, when it can be closed now */
    public static function find(string $kind, int $id): Batch|Course|Enrollment|User|null
    {
        $item = match ($kind) {
            'batch' => Batch::with('course.instructor')->find($id),
            'course' => Course::with('instructor')->find($id),
            'enrolment' => Enrollment::with('user', 'course')->whereIn('status', self::IN)->whereHas('user', fn ($query) => $query->where('role', 'student'))->find($id),
            'student' => User::where('role', 'student')->find($id),
            'teacher' => User::where('role', 'instructor')->find($id),
            default => null,
        };

        return $item instanceof Batch && in_array($item->state(), ['draft', 'finished', 'cancelled'], true) || self::isClosed($kind, $id) ? null : $item;
    }

    public static function titleOf(string $kind, Batch|Course|Enrollment|User $item): string
    {
        return match ($kind) {
            'batch' => "$item->name · {$item->course->title}",
            'course' => $item->title,
            'enrolment' => "{$item->user->name} · {$item->course->title}",
            'student' => implode(' · ', array_filter([$item->name, Roll::of($item->id)])),
            'teacher' => $item->name,
        };
    }

    /* The enrolments it is about */
    public static function enrolments(string $kind, Batch|Course|Enrollment|User $item): Collection
    {
        return match ($kind) {
            'batch' => Enrollment::with('user')->whereIn('status', self::IN)->where('course_id', $item->course_id)
                ->whereIn('user_id', DB::table('site_batch_students')->where('batch_id', $item->id)->select('user_id'))->get(),
            'course' => Enrollment::with('user')->whereIn('status', self::IN)->where('course_id', $item->id)->whereHas('user', fn ($query) => $query->where('role', 'student'))->get(),
            'enrolment' => collect([$item]),
            'student' => Enrollment::whereIn('status', self::IN)->where('user_id', $item->id)->get(),
            'teacher' => Enrollment::whereIn('status', self::IN)->whereIn('course_id', Course::where('instructor_id', $item->id)->select('id'))->get(),
        };
    }

    /* Where the students of a batch can go: [Batch] with enough free seats */
    public static function targets(Batch $batch, int $count): Collection
    {
        return Batch::where('course_id', $batch->course_id)->whereKeyNot($batch->id)->orderByDesc('number')->get()
            ->filter(fn ($one) => in_array($one->state(), ['upcoming', 'open', 'closed', 'running'], true) && ($one->seatsLeft() ?? PHP_INT_MAX) >= $count)->values();
    }

    /* null when the website did not take it: then nothing is changed
       $choice  one of CHOICES, $target the other batch of "move" */
    public static function close(string $kind, Batch|Course|Enrollment|User $item, string $reason, ?string $choice = null, ?Batch $target = null): ?self
    {
        set_time_limit(300); // one question to the website for each student
        $key = "$kind:$item->id";
        $closing = self::create([
            'kind' => $kind, 'item_id' => $item->id, 'active_key' => $key, 'title' => mb_substr(self::titleOf($kind, $item), 0, 255),
            'reason' => $reason, 'data' => ['choice' => $choice], 'closed_by' => (string) Auth::user()?->name,
        ]);
        $students = self::enrolments($kind, $item);
        try {
            $data = self::working(fn () => match ($kind) {
                'batch' => self::closeBatch($item, $students, $choice, $target),
                'course' => self::closeCourse($item, $students, $choice),
                'enrolment' => self::endAll($students),
                default => self::closeUser($item),
            });
        } catch (Throwable $error) {
            $closing->delete();
            throw $error;
        }
        if ($data === null) {
            $closing->delete();

            return null;
        }
        $closing->update(['data' => ['choice' => $choice] + $data]);
        $done = isset($data['ended']) ? $students->whereIn('id', array_column($data['ended'], 0)) : $students;
        ClosingNotice::closed($closing, $item, $done, $target);

        return $closing;
    }

    /* How many students are still in, because the website did not answer */
    public function countLeft(): int
    {
        return $this->data['left'] ?? 0;
    }

    /* false when the website did not take it. Nothing is left to do for what was deleted since then */
    public function reopen(): bool
    {
        set_time_limit(300);
        $data = $this->data;
        $isDone = self::working(fn () => match ($this->kind) {
            'batch' => $this->reopenBatch($data),
            'course' => $this->reopenCourse($data),
            'enrolment' => self::restore($data['ended'] ?? []) === [],
            default => $this->reopenUser($data),
        });
        if ($isDone) {
            $this->markOpen();
            ClosingNotice::opened($this, $data);
        }

        return $isDone;
    }

    /* "Enrollments" and "Courses" of EduEx change the same things. An enrolment that is approved there is not closed any more */
    public static function enrolled(Enrollment $enrollment): void
    {
        if (! self::$isWorking && $enrollment->wasChanged('status') && in_array($enrollment->status, self::IN, true)) {
            self::firstWhere('active_key', "enrolment:$enrollment->id")?->markOpen();
        }
    }

    /* A cancelled course only comes back here, with its batches and students */
    public static function courseChanging(Course $course): void
    {
        if (! self::$isWorking && $course->isDirty('status') && self::isClosed('course', $course->id)) {
            $text = 'This course was cancelled. The admin can open it again under "Cancelled & closed".';
            ToastMagic::error($text);
            throw ValidationException::withMessages(['status' => $text]);
        }
    }

    private function markOpen(): void
    {
        $this->update(['active_key' => null, 'reopened_at' => now(), 'reopened_by' => (string) Auth::user()?->name]);
    }

    private static function closeBatch(Batch $batch, Collection $students, string $choice, ?Batch $target): ?array
    {
        $data = [];
        if ($choice === 'end' && ($data = self::endAll($students)) === null) {
            return null;
        }
        DB::transaction(function () use ($batch, $students, $choice, $target) {
            $batch->update(['cancelled_at' => now()]);
            foreach ($choice === 'end' ? [] : $students as $student) {
                $choice === 'move'
                    ? $target->put($student->user_id)
                    : DB::table('site_batch_students')->where(['batch_id' => $batch->id, 'user_id' => $student->user_id])->delete();
            }
        });
        if ($choice === 'move') {
            BatchUpdates::know($target, $students->pluck('user_id'));
        }

        return $data + ($choice === 'end' ? [] : ['users' => $students->pluck('user_id')->all(), 'target' => $target?->id]);
    }

    private function reopenBatch(array $data): bool
    {
        $batch = Batch::find($this->item_id);
        if (! $batch) {
            return true;
        }
        if (self::isClosed('course', $batch->course_id)) {
            return false;
        }
        $batch->update(['cancelled_at' => null]);
        // Who is still where we put them. Another batch since then was a decision of its own
        foreach ($data['users'] ?? [] as $user) {
            $now = DB::table('site_batch_students')->where(['course_id' => $batch->course_id, 'user_id' => $user])->value('batch_id');
            $isIn = Enrollment::where(['course_id' => $batch->course_id, 'user_id' => $user])->whereIn('status', self::IN)->exists();
            if ($isIn && $now === ($data['target'] ?? null)) {
                $batch->put($user);
            }
        }

        return $this->restoreRest($data);
    }

    private static function closeCourse(Course $course, Collection $students, string $choice): ?array
    {
        $data = [];
        if ($choice === 'end' && ($data = self::endAll($students)) === null) {
            return null;
        }
        $batches = Batch::where('course_id', $course->id)->get()->keyBy('id');
        $coming = $batches->filter(fn ($batch) => in_array($batch->state(), ['upcoming', 'open', 'closed'], true));
        // With "keep" a batch with students goes on, but nobody new can enrol
        $cancelled = $choice === 'end'
            ? $batches->filter(fn ($batch) => ! in_array($batch->state(), ['draft', 'finished', 'cancelled'], true))
            : $coming->filter(fn ($batch) => (int) $batch->taken === 0);
        $paused = $coming->diffKeys($cancelled)->filter(fn ($batch) => $batch->paused_at === null);
        $status = $course->status;
        DB::transaction(function () use ($course, $cancelled, $paused) {
            Batch::whereKey($cancelled->keys())->update(['cancelled_at' => now()]);
            Batch::whereKey($paused->keys())->update(['paused_at' => now()]);
            $course->update(['status' => 'archived']);
        });

        return $data + ['status' => $status, 'cancelled' => $cancelled->keys()->all(), 'paused' => $paused->keys()->all()];
    }

    private function reopenCourse(array $data): bool
    {
        $course = Course::find($this->item_id);
        if (! $course) {
            return true;
        }
        DB::transaction(function () use ($course, $data) {
            self::openBatches($data);
            $course->update(['status' => $data['status'] ?? 'draft']);
        });

        return $this->restoreRest($data);
    }

    private static function openBatches(array $data): void
    {
        Batch::whereKey($data['cancelled'] ?? [])->update(['cancelled_at' => null]);
        Batch::whereKey($data['paused'] ?? [])->update(['paused_at' => null]);
    }

    /* The website is asked first: there is the login */
    private static function closeUser(User $user): ?array
    {
        if (! self::tellWebsite($user, true)) {
            return null;
        }
        $user->tokens()->delete(); // the apps
        $open = $user->role === 'instructor'
            ? Batch::whereIn('course_id', Course::where('instructor_id', $user->id)->select('id'))->whereNull('paused_at')->get()
                ->filter(fn ($batch) => in_array($batch->state(), ['upcoming', 'open', 'closed'], true))->pluck('id')->all()
            : [];
        Batch::whereKey($open)->update(['paused_at' => now()]);

        return ['paused' => $open];
    }

    private function reopenUser(array $data): bool
    {
        $user = User::find($this->item_id);
        if (! $user) {
            return true;
        }
        if (! self::tellWebsite($user, false)) {
            return false;
        }
        self::openBatches($data);

        return true;
    }

    private static function tellWebsite(User $user, bool $isClosed): bool
    {
        $account = WebsiteApi::accountOf($user->id);

        return ! $account || WebsiteApi::change('put', "/users/$account/account", ['isClosed' => $isClosed]) !== null;
    }

    /* Gives ['ended' => [[enrolment, status before, batch]]], or null when not even the first one worked */
    private static function endAll(Collection $students): ?array
    {
        $ended = [];
        foreach ($students as $student) {
            $seat = DB::table('site_batch_students')->where($student->only(['user_id', 'course_id']));
            $row = [$student->id, $student->status, (clone $seat)->value('batch_id')];
            $student->update(['status' => Enrollment::STATUS_CANCELLED]);
            if ($student->fresh()->status === Enrollment::STATUS_CANCELLED) {
                $seat->delete();
                $ended[] = $row;
            } elseif (! $ended) {
                return null; // the website does not answer
            }
        }

        return ['ended' => $ended, 'left' => $students->count() - count($ended)];
    }

    /* Gives the ones that did not come back */
    private static function restore(array $ended): array
    {
        return array_values(array_filter($ended, function (array $row) {
            [$id, $status, $batch] = $row;
            $student = Enrollment::find($id);
            if (! $student) {
                return false; // deleted since then
            }
            if ($student->status === Enrollment::STATUS_CANCELLED) {
                $student->update(['status' => $status]);
                if (! in_array($student->fresh()->status, self::IN, true)) {
                    return true;
                }
                $batch = $batch ? Batch::find($batch) : null;
                if ($batch && $batch->state() !== 'cancelled') {
                    $batch->put($student->user_id);
                }
            }

            return false;
        }));
    }

    /* The second try only takes what is left */
    private function restoreRest(array $data): bool
    {
        $rest = self::restore($data['ended'] ?? []);
        $this->update(['data' => ['ended' => $rest, 'users' => []] + $data]);

        return $rest === [];
    }

    private static function working(callable $work): mixed
    {
        self::$isWorking = true;
        try {
            return $work();
        } finally {
            self::$isWorking = false;
        }
    }
}
