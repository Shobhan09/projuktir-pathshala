<?php

namespace App\Site;

use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/* A batch of an online or offline course: WEB-05. Every course counts its own batches, online and offline together, and
   a number never changes.

   The admin chooses draft, upcoming or open. The dates do the rest: from the first day the classes are running, after
   the last day the batch is finished. When it is full or running, the draft of the next batch is made. */
class Batch extends Model
{
    public const STATES = [
        'draft' => ['খসড়া', 'Draft'],
        'upcoming' => ['আসছে', 'Upcoming'],
        'open' => ['ভর্তি চলছে', 'Admission open'],
        'closed' => ['ভর্তি শেষ', 'Admission closed'],
        'running' => ['ক্লাস চলছে', 'Classes running'],
        'finished' => ['শেষ', 'Finished'],
        'cancelled' => ['বাতিল', 'Cancelled'],
    ];

    public const MODES = ['online' => ['অনলাইন', 'Online'], 'offline' => ['অফলাইন', 'Offline']];

    /* In the order of our week */
    public const DAYS = [
        6 => ['শনি', 'Sat'], 0 => ['রবি', 'Sun'], 1 => ['সোম', 'Mon'], 2 => ['মঙ্গল', 'Tue'],
        3 => ['বুধ', 'Wed'], 4 => ['বৃহস্পতি', 'Thu'], 5 => ['শুক্র', 'Fri'],
    ];

    private const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    protected $table = 'site_batches';

    protected $guarded = ['id'];

    protected $casts = ['admission_ends_on' => 'date', 'support' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'days' => 'array', 'has_next' => 'boolean', 'seats' => 'integer', 'paused_at' => 'datetime', 'finished_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /* "taken": the seats. A cancelled student has none */
    protected static function booted(): void
    {
        static::addGlobalScope('taken', fn (Builder $query) => $query->select('site_batches.*')->selectSub(
            DB::table('site_batch_students as s')->selectRaw('count(*)')
                ->whereColumn('s.batch_id', 'site_batches.id')
                ->whereNotExists(fn ($query) => $query->from('enrollments as e')
                    ->whereColumn('e.user_id', 's.user_id')->whereColumn('e.course_id', 's.course_id')
                    ->where('e.status', Enrollment::STATUS_CANCELLED)),
            'taken'
        ));
    }

    public static function today(): string
    {
        return now(config('website.timezone'))->toDateString();
    }

    public function state(): string
    {
        $today = self::today();

        return match (true) {
            $this->cancelled_at !== null => 'cancelled', // Closing.php
            $this->status === 'draft' => 'draft',
            $this->finished_at !== null => 'finished',
            $this->ends_on !== null && $this->ends_on->toDateString() < $today => 'finished',
            $this->starts_on !== null && $this->starts_on->toDateString() <= $today => 'running',
            $this->status === 'open' && $this->paused_at !== null => 'closed',
            $this->status === 'open' && $this->admission_ends_on !== null && $this->admission_ends_on->toDateString() < $today => 'closed',
            default => $this->status,
        };
    }

    /* What the teacher can do now: [action => its text]. Everything else is a question for the admin */
    public function actions(): array
    {
        $state = $this->state();

        return array_filter([
            'pause' => $this->isOpen() ? 'Close admission' : null,
            'open' => $state === 'closed' && $this->paused_at !== null ? 'Open admission again' : null,
            'finish' => $state === 'running' ? 'Finish batch' : null,
            'resume' => $state === 'finished' && $this->finished_at !== null && ($this->ends_on === null || $this->ends_on->toDateString() >= self::today()) ? 'Undo finish' : null,
        ]);
    }

    /* false: it is not possible any more, for example in a second tab */
    public function act(string $action): bool
    {
        if (! isset($this->actions()[$action])) {
            return false;
        }
        $this->update(match ($action) {
            'pause' => ['paused_at' => now()],
            'open' => ['paused_at' => null],
            'finish' => ['finished_at' => now()],
            'resume' => ['finished_at' => null],
        });
        self::prepareNext($this->course_id);

        return true;
    }

    /* null: no limit */
    public function seatsLeft(): ?int
    {
        return $this->seats === null ? null : max(0, $this->seats - (int) $this->taken);
    }

    public function isFull(): bool
    {
        return $this->seatsLeft() === 0;
    }

    /* Can be ordered on the website */
    public function isOpen(): bool
    {
        return $this->state() === 'open' && ! $this->isFull();
    }

    /* A recorded course is always open, one in batches only with an open batch */
    public static function admits(Course $course): bool
    {
        if (Closing::isClosed('teacher', $course->instructor_id)) {
            return false;
        }

        return CourseGroups::of($course, SiteDetail::of('course', $course->id)) !== 'batch'
            || self::where('course_id', $course->id)->get()->contains(fn ($batch) => $batch->isOpen());
    }

    /* Any batch that has not started yet and has no students can be deleted in one click */
    public function canDelete(): bool
    {
        return in_array($this->state(), ['draft', 'upcoming', 'open', 'closed'], true) && (int) $this->taken === 0;
    }

    /* "Sat, Mon, Wed · 8:30 PM – 10:00 PM" in both languages, or null when nothing is filled in */
    public function time(): ?array
    {
        return self::timeText($this->days, $this->time_from, $this->time_to);
    }

    public static function timeText(?array $chosen, ?string $from, ?string $to): ?array
    {
        $days = array_filter(self::DAYS, fn ($day) => in_array($day, $chosen ?? [], true), ARRAY_FILTER_USE_KEY);
        $clock = $from && $to;
        if (! $days && ! $clock) {
            return null;
        }
        [$bn, $en] = [implode(', ', array_column($days, 0)), implode(', ', array_column($days, 1))];

        return [
            'bn' => implode(' · ', array_filter([$bn, $clock ? self::clockBn($from).' – '.self::clockBn($to) : ''])),
            'en' => implode(' · ', array_filter([$en, $clock ? self::clock($from).' – '.self::clock($to) : ''])),
        ];
    }

    /* The support classes: a list of texts like time() */
    public static function supportTexts(?array $support): array
    {
        return array_map(fn ($one) => self::timeText($one['days'], $one['from'], $one['to']), $support ?? []);
    }

    /* The rules of the fields "support[0][days][]", "[from]" and "[to]". There is room for two */
    public const SUPPORT_RULES = [
        'support' => 'nullable|array|max:2',
        'support.*' => 'array',
        'support.*.days' => 'nullable|array',
        'support.*.days.*' => 'integer|between:0,6',
        'support.*.from' => 'nullable|date_format:H:i',
        'support.*.to' => 'nullable|date_format:H:i',
    ];

    /* Checked fields to what is kept, or null. $problem: the text when one of them is filled in only half */
    public static function readSupport(?array $fields, string $problem): ?array
    {
        $support = [];
        foreach ($fields ?? [] as $one) {
            $days = array_values(array_unique(array_map('intval', $one['days'] ?? [])));
            $filled = array_filter([$days, $one['from'] ?? null, $one['to'] ?? null]);
            if ($filled && count($filled) < 3) {
                throw ValidationException::withMessages(['support' => $problem]);
            }
            if ($filled) {
                $support[] = ['days' => $days, 'from' => $one['from'], 'to' => $one['to']];
            }
        }

        return $support ?: null;
    }

    /* How long the admission goes on: 0 is its last day. null: it has none, or is not open */
    public function daysLeft(): ?int
    {
        $last = $this->admission_ends_on ?? $this->starts_on?->copy()->subDay();

        return $last && $this->isOpen() ? (int) Carbon::parse(self::today())->diffInDays(Carbon::parse($last->toDateString())) : null;
    }

    public static function dayText(?Carbon $date): ?array
    {
        return $date ? ['bn' => self::DAYS[$date->dayOfWeek][0].'বার', 'en' => $date->format('l')] : null;
    }

    public static function dateText(?Carbon $date): ?array
    {
        return $date ? [
            'bn' => self::digits($date->format('j')).' '.self::MONTHS[$date->month - 1].' '.self::digits($date->format('Y')),
            'en' => $date->format('j F Y'),
        ] : null;
    }

    private static function clock(string $time): string
    {
        return Carbon::parse($time)->format('g:i A');
    }

    private static function clockBn(string $time): string
    {
        $hour = (int) $time;
        $part = match (true) {
            $hour < 4, $hour >= 20 => 'রাত',
            $hour < 6 => 'ভোর',
            $hour < 12 => 'সকাল',
            $hour < 15 => 'দুপুর',
            $hour < 18 => 'বিকেল',
            default => 'সন্ধ্যা',
        };

        return $part.' '.self::digits(Carbon::parse($time)->format('g:i'));
    }

    private static function digits(string $text): string
    {
        return strtr($text, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);
    }

    /* The last day: a course of 7 days that starts on the 1st ends on the 7th */
    public static function lastDay(int $course, Carbon $start): Carbon
    {
        $more = SiteDetail::of('course', $course);
        $days = (int) ($more['days'] ?? 0);

        return $days > 0
            ? $start->copy()->addDays($days - 1)
            : $start->copy()->addMonthsNoOverflow(max(1, (int) ($more['months'] ?? 1)))->subDay();
    }

    /* The online and offline courses: [id => title] */
    public static function courses(): Collection
    {
        $details = SiteDetail::allOf('course');

        return Course::where('status', '!=', 'archived')->orderBy('title')->get(['id', 'title', 'pricing_model', 'is_live_course'])
            ->filter(fn ($course) => CourseGroups::of($course, $details[$course->id] ?? []) === 'batch')
            ->pluck('title', 'id');
    }

    /* Before the first batch of a course. Who is in the course already is in a batch of its own */
    public static function ensure(int $course): void
    {
        DB::transaction(function () use ($course) {
            if (! DB::table('site_course_codes')->insertOrIgnore(['course_id' => $course, 'created_at' => now(), 'updated_at' => now()])) {
                return;
            }
            $students = Enrollment::where('course_id', $course)->whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])
                ->whereHas('user', fn ($query) => $query->where('role', 'student'))->get();
            if ($students->isEmpty()) {
                return;
            }
            $start = Carbon::parse($students->min(fn ($one) => $one->enrolled_at ?? $one->created_at))->startOfDay();
            $batch = self::add($course, [
                'mode' => CourseGroups::modes(Course::find($course), SiteDetail::of('course', $course))[0],
                'status' => 'open',
                'starts_on' => $start,
                'ends_on' => self::lastDay($course, $start),
                'days' => [],
            ]);
            $students->each(fn ($one) => $batch->put($one->user_id));
            BatchUpdates::know($batch, $students->pluck('user_id'));
            self::prepareNext($course);
        });
    }

    /* After ensure(). Two new batches never get the same number: BatchSeries.php */
    public static function add(int $course, array $values): self
    {
        return DB::transaction(function () use ($course, $values) {
            DB::table('site_course_codes')->where('course_id', $course)->lockForUpdate()->first();
            [$name, $number] = BatchSeries::take($course);

            return self::create(['course_id' => $course, 'number' => $number, 'name' => $name] + $values);
        });
    }

    /* A batch with its dates: the draft of prepareNext() gets them, or it is a new one */
    public static function open(int $course, array $values): self
    {
        return DB::transaction(function () use ($course, $values) {
            self::ensure($course);
            DB::table('site_course_codes')->where('course_id', $course)->lockForUpdate()->first();
            $values += ['status' => 'open'];
            $draft = self::emptyDrafts($course)->sortBy(fn ($batch) => $batch->mode === $values['mode'] ? 0 : 1)->first();
            $draft?->update($values);

            return $draft ?? self::add($course, $values);
        });
    }

    /* The name that open() will give */
    public static function nextName(int $course): string
    {
        return self::emptyDrafts($course)->first()->name ?? BatchSeries::peek($course);
    }

    private static function emptyDrafts(int $course): Collection
    {
        return self::where(['course_id' => $course, 'status' => 'draft'])->whereNull('starts_on')->orderBy('number')->get()
            ->filter(fn ($batch) => (int) $batch->taken === 0)->values();
    }

    /* Any batch that has not started yet and has no students can be removed */
    public function remove(): bool
    {
        return DB::transaction(function () {
            DB::table('site_course_codes')->where('course_id', $this->course_id)->lockForUpdate()->first();
            if (! in_array($this->state(), ['draft', 'upcoming', 'open', 'closed'], true)
                || DB::table('site_batch_students')->where('batch_id', $this->id)->exists()) {
                return false;
            }
            $this->delete();
            if ($this->status === 'draft') {
                BatchSeries::giveBack($this);
            }

            return true;
        });
    }

    /* Puts a student in this batch, also out of another one of the course */
    public function put(int $user): void
    {
        DB::table('site_batch_students')->upsert(
            [['batch_id' => $this->id, 'user_id' => $user, 'course_id' => $this->course_id, 'created_at' => now(), 'updated_at' => now()]],
            ['user_id', 'course_id'],
            ['batch_id', 'updated_at']
        );
    }

    /* A student has paid: into the ordered batch, or into the next one that is open. When there is none, or when nobody
       knows if it is online or offline, the student waits in "Without batch" for the admin.
       $name  the batch of the order */
    public static function place(int $user, int $course, ?string $mode = null, ?string $name = null): void
    {
        DB::transaction(function () use ($user, $course, $mode, $name) {
            if (! DB::table('site_course_codes')->where('course_id', $course)->lockForUpdate()->exists()) {
                return;
            }
            $batches = self::where('course_id', $course)->orderBy('number')->lockForUpdate()->get();
            $now = DB::table('site_batch_students')->where(['user_id' => $user, 'course_id' => $course])->lockForUpdate()->value('batch_id');
            $isAgain = $name !== null && $batches->firstWhere('id', $now)?->state() === 'finished'; // bought a second time
            if ($now && ! $isAgain) {
                return;
            }
            $ordered = $batches->first(fn ($batch) => $batch->name === $name && ! $batch->isFull() && ! in_array($batch->state(), ['draft', 'finished', 'cancelled'], true));
            $modes = $batches->filter(fn ($batch) => ! in_array($batch->state(), ['finished', 'cancelled'], true))->pluck('mode')->unique();
            $mode ??= $modes->count() === 1 ? $modes->first() : null;
            $batch = $ordered ?? $batches->first(fn ($batch) => $batch->isOpen() && $batch->mode === $mode);
            $batch?->put($user);
        });
        self::prepareNext($course);
    }

    /* A batch that is full or running closes the admission: the admin finds the draft of the next one, with the same
       times and seats, and only gives the dates */
    public static function prepareNext(?int $course = null): void
    {
        $ready = fn (Builder $query) => $query->where('has_next', false)->where('status', '!=', 'draft')->whereNull('cancelled_at')
            ->when($course, fn ($query) => $query->where('course_id', $course));

        foreach ($ready(self::query())->get() as $batch) {
            if ($batch->state() === 'closed' && $batch->paused_at !== null && ! $batch->isFull()) {
                continue; // it may open again
            }
            if (! $batch->isFull() && ! in_array($batch->state(), ['closed', 'running', 'finished'], true)) {
                continue;
            }
            DB::transaction(function () use ($batch) {
                DB::table('site_course_codes')->where('course_id', $batch->course_id)->lockForUpdate()->first();
                if (! self::whereKey($batch->id)->where('has_next', false)->lockForUpdate()->exists()) {
                    return; // another request was faster
                }
                $batch->update(['has_next' => true]);
                $hasOther = self::where(['course_id' => $batch->course_id, 'mode' => $batch->mode])->where('number', '>', $batch->number)->exists();
                if (! $hasOther) {
                    self::add($batch->course_id, ['status' => 'draft'] + $batch->only(['mode', 'days', 'time_from', 'time_to', 'support', 'seats']));
                }
            });
        }
    }

    /* What the website shows: [course id => the batches that are open or come next]. Empty or not here: no admission now */
    public static function forWebsite(): Collection
    {
        self::prepareNext();

        return self::orderBy('number')->get()->groupBy('course_id')->map(fn ($batches) => $batches
            ->filter(fn ($batch) => in_array($batch->state(), ['open', 'upcoming', 'closed'], true))
            ->map(fn ($batch) => array_filter([
                'name' => $batch->name,
                'mode' => $batch->mode,
                'number' => $batch->number,
                'status' => $batch->isFull() ? 'full' : $batch->state(),
                'admissionEnds' => self::dateText($batch->admission_ends_on),
                'daysLeft' => $batch->daysLeft(),
                'startDay' => self::dayText($batch->starts_on),
                'startDate' => self::dateText($batch->starts_on),
                'endDate' => self::dateText($batch->ends_on),
                'time' => $batch->time(),
                'support' => self::supportTexts($batch->support) ?: null,
                'seats' => $batch->seats,
                'seatsLeft' => $batch->seatsLeft(),
            ], fn ($value) => $value !== null))->values()->all());
    }

    /* After every change of an enrolment, also the ones the dashboard makes itself */
    public static function enrolled(Enrollment $enrollment): void
    {
        if (! in_array($enrollment->status, [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED], true)
            || (! $enrollment->wasRecentlyCreated && ! $enrollment->wasChanged('status'))) {
            return;
        }
        Roll::giveMissing($enrollment->user_id);
        if ($enrollment->user?->role === 'student') {
            self::place($enrollment->user_id, $enrollment->course_id);
        }
    }

    /* The batches of a student: [course id => batch] */
    public static function ofStudent(int $user): Collection
    {
        $ids = DB::table('site_batch_students')->where('user_id', $user)->pluck('batch_id');

        return self::with('course:id,title')->whereIn('id', $ids)->get()->keyBy('course_id');
    }
}
