<?php

namespace App\Site;

use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/* Tells the teachers and the admins how the batches are doing, in the dashboard and with one email for everything that
   is new at that moment:

   admission is open       at once
   new student             at once, with the number of students and the free seats. The office has an email about the
                           order already, so this one is only in the dashboard of the admins
   last day of admission   7, 3 and 1 days before, with the free seats
   admission is over       the day after its last day
   seats                   when 5 are left, and when all are taken
   first class             3 and 1 days before
   last class              30, 15 and 7 days before: time for the next batch

   The dates come after 9:00 in the morning. The cron job of SendReplies.php starts it */
class BatchUpdates
{
    public const ADMISSION_DAYS = [1, 3, 7];

    public const START_DAYS = [1, 3];

    public const END_DAYS = [7, 15, 30];

    public const FEW_SEATS = 5;

    private const FIRST_HOUR = 9;

    public static function sendDue(): int
    {
        $updates = [];
        $students = self::newStudents();
        $batches = Batch::with('course.instructor')->where('status', '!=', 'draft')->whereNull('finished_at')->whereNull('cancelled_at')
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', Batch::today()))
            ->whereHas('course', fn ($query) => $query->where('status', 'published'))->orderBy('course_id')->orderBy('number')->get();
        foreach ($batches as $batch) {
            foreach (self::of($batch) as $kind => [$title, $text]) {
                if (self::isNew($batch->id, $kind)) {
                    $updates[$batch->course->instructor_id][] = [$batch, $title, $text, $kind];
                }
            }
            $names = ($students[$batch->id] ?? collect())->filter(fn ($one) => self::isNew($batch->id, "student:$one->id"))->pluck('name');
            if ($names->isNotEmpty()) {
                $title = $names->count() === 1 ? 'New student' : $names->count().' new students';
                $updates[$batch->course->instructor_id][] = [$batch, $title, $names->implode(', ').'. '.self::seats($batch), 'student'];
            }
        }
        foreach ($updates as $list) {
            self::send($list[0][0]->course->instructor, $list);
        }
        self::tellOffice(array_merge(...array_values($updates)));

        return array_sum(array_map('count', $updates));
    }

    /* These students are not news: they were in the course before it had batches */
    public static function know(Batch $batch, iterable $users): void
    {
        foreach ($users as $user) {
            self::isNew($batch->id, "student:$user");
        }
    }

    /* Who writes the row sends the update, also when two cron jobs run at the same time */
    private static function isNew(int $batch, string $kind): bool
    {
        return DB::table('site_batch_updates')->insertOrIgnore(['batch_id' => $batch, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]) > 0;
    }

    /* [batch id => the students nobody was told about yet] */
    private static function newStudents(): Collection
    {
        return DB::table('site_batch_students as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->join('enrollments as e', fn ($join) => $join->on('e.user_id', '=', 's.user_id')->on('e.course_id', '=', 's.course_id'))
            ->whereIn('e.status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])
            ->whereNotExists(fn ($query) => $query->from('site_batch_updates as k')->whereColumn('k.batch_id', 's.batch_id')
                ->whereRaw("k.kind = concat('student:', s.user_id)"))
            ->orderBy('s.id')->get(['s.batch_id', 'u.id', 'u.name'])->unique(fn ($one) => "$one->batch_id $one->id")->groupBy('batch_id');
    }

    private static function seats(Batch $batch): string
    {
        $left = $batch->seatsLeft();

        return $batch->taken.' '.Str::plural('student', (int) $batch->taken).' enrolled'.($left === null ? '.' : ", $left of $batch->seats seats left.");
    }

    /* What there is to say about a batch today: [kind => [title, text]]. A changed date or number of seats is a new kind */
    private static function of(Batch $batch): array
    {
        $updates = [];
        $state = $batch->state();
        $isBefore = in_array($state, ['open', 'closed', 'upcoming'], true);
        $left = $batch->seatsLeft();
        $seats = self::seats($batch);
        $last = $batch->admission_ends_on ?? $batch->starts_on?->copy()->subDay();

        if ($batch->isOpen()) {
            $updates['began'] = ['Admission is open', ($last ? "Last day of admission: {$last->format('j M Y')}. " : '').$seats];
        }
        if ($isBefore && $batch->status === 'open' && $left === 0) {
            $updates["full:$batch->seats"] = ['All seats taken', "All $batch->seats seats are taken, so the admission is closed. You can open the next batch now."];
        } elseif ($state === 'open' && $left !== null && $left <= self::FEW_SEATS && $batch->taken > 0) {
            $updates["few:$batch->seats"] = ['Few seats left', $seats];
        }
        if (now(config('website.timezone'))->hour < self::FIRST_HOUR) {
            return $updates;
        }

        $days = $batch->daysLeft();
        if ($days !== null && $stage = self::stage($days, self::ADMISSION_DAYS)) {
            $updates["ends-$stage:{$last->toDateString()}"] = ['Admission ends '.self::when($days), "Last day of admission: {$last->format('j M Y')}. $seats"];
        }
        if ($state === 'closed' && $batch->paused_at === null && $batch->admission_ends_on) {
            $updates["over:{$batch->admission_ends_on->toDateString()}"] = ['Admission is over', "$seats You can open the next batch now."];
        }
        $days = self::daysTo($batch->starts_on);
        if ($isBefore && $days !== null && $stage = self::stage($days, self::START_DAYS)) {
            $updates["starts-$stage:{$batch->starts_on->toDateString()}"] = ['Classes start '.self::when($days), "First class: {$batch->starts_on->format('j M Y')}. $batch->taken students."];
        }
        $days = self::daysTo($batch->ends_on);
        if ($state === 'running' && $days !== null && $stage = self::stage($days, self::endDays($batch))) {
            $next = Batch::where('course_id', $batch->course_id)->where('number', '>', $batch->number)->get()->first(fn ($one) => $one->isOpen());
            $updates["last-$stage:{$batch->ends_on->toDateString()}"] = ['Last class '.self::when($days), "Last class: {$batch->ends_on->format('j M Y')}. ".($next ? "The admission of the next batch, $next->name, is open." : 'Time to open the admission of the next batch.')];
        }

        return $updates;
    }

    /* "30 days left" is no news for a course of 30 days */
    private static function endDays(Batch $batch): array
    {
        $length = $batch->starts_on ? (int) $batch->starts_on->diffInDays($batch->ends_on) + 1 : PHP_INT_MAX;

        return array_values(array_filter(self::END_DAYS, fn ($days) => $days === min(self::END_DAYS) || $days < $length));
    }

    /* 5 days left is still the update of "7 days", when nobody could send it before */
    private static function stage(int $days, array $stages): ?int
    {
        return $days < 0 ? null : collect($stages)->first(fn ($stage) => $days <= $stage);
    }

    private static function daysTo(?Carbon $date): ?int
    {
        return $date ? (int) Carbon::parse(Batch::today())->diffInDays(Carbon::parse($date->toDateString())) : null;
    }

    private static function when(int $days): string
    {
        return match ($days) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in $days days",
        };
    }

    private static function send(?User $teacher, array $list): void
    {
        if (! $teacher || Closing::isClosed('teacher', $teacher->id)) {
            return;
        }
        $rows = [];
        foreach ($list as [$batch, $title, $text]) {
            $teacher->notify(new GeneralNotification("$batch->name: $title", "{$batch->course->title}. $text", 'course_update', null, route('instructor.batches', ['batch' => $batch->id])));
            $rows["$batch->name: $title"] = "{$batch->course->title}. $text";
        }
        PersonNotice::batchUpdates($teacher, $rows);
    }

    private static function tellOffice(array $list): void
    {
        if (! $list) {
            return;
        }
        $admins = User::where('role', 'admin')->get();
        $rows = [];
        foreach ($list as [$batch, $title, $text, $kind]) {
            $text = "{$batch->course->title} ({$batch->course->instructor?->name}). $text";
            foreach ($admins as $admin) {
                $admin->notify(new GeneralNotification("$batch->name: $title", $text, 'course_update', null, route('admin.website.batches.show', $batch->id)));
            }
            if ($kind !== 'student') {
                $rows["$batch->name: $title"] = $text;
            }
        }
        if ($rows) {
            OfficeNotice::batchUpdates($rows);
        }
    }
}
