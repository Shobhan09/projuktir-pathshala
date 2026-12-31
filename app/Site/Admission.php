<?php

namespace App\Site;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/* A batch a teacher asks for, alone or together with a course. After the approval of the admin it is a batch with an
   open admission (Batch.php), and this row only remembers what was asked. */
class Admission extends Model
{
    /* "draft" is of a course that is saved as a draft: only the teacher sees it */
    public const STATES = [
        'draft' => ['খসড়া', 'Draft'],
        'waiting' => ['অপেক্ষায়', 'Waiting'],
        'approved' => ['অনুমোদিত', 'Approved'],
        'rejected' => ['বাতিল', 'Rejected'],
    ];

    /* What a batch gets from it */
    private const FIELDS = ['mode', 'admission_ends_on', 'starts_on', 'ends_on', 'days', 'time_from', 'time_to', 'support', 'seats'];

    protected $table = 'site_admissions';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'mode' => 'online', 'days' => '[]'];

    protected $casts = [
        'admission_ends_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date',
        'days' => 'array', 'support' => 'array', 'number' => 'integer', 'seats' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function scopeOfTeacher(Builder $query, int $teacher): void
    {
        $query->whereHas('course', fn ($query) => $query->where('instructor_id', $teacher));
    }

    /* The courses of a teacher that can have batches: [id => title]. A free course has none */
    public static function coursesOf(int $teacher): Collection
    {
        return Course::where('instructor_id', $teacher)->where('status', '!=', 'archived')->where('pricing_model', '!=', 'free')
            ->orderBy('title')->pluck('title', 'id');
    }

    public static function countWaiting(): int
    {
        return self::where('status', 'waiting')->count();
    }

    public function canChange(): bool
    {
        return $this->status !== 'approved';
    }

    public function time(): ?array
    {
        return Batch::timeText($this->days, $this->time_from, $this->time_to);
    }

    /* The rows of the emails */
    public function describe(): array
    {
        $date = fn (?Carbon $date) => Batch::dateText($date)['en'] ?? '';

        return [
            'Course' => $this->course->title,
            'Batch' => (string) $this->number,
            'Classes' => Batch::MODES[$this->mode][1],
            'Admission until' => $date($this->admission_ends_on),
            'Classes start' => $date($this->starts_on),
            'Time' => $this->time()['en'] ?? '',
            'Seats' => (string) $this->seats,
        ];
    }

    /* The next number of a course, for the empty form */
    public static function nextNumber(?int $course): int
    {
        return $course === null ? 1 : 1 + max(
            (int) Batch::where('course_id', $course)->where('status', '!=', 'draft')->max('number'),
            (int) self::where('course_id', $course)->where('status', 'waiting')->max('number'),
            Batch::code($course) === null && self::hasStudents($course) ? 1 : 0, // they become batch 01
        );
    }

    /* As a new batch shows it: for the form of the admin */
    public function asBatch(): Batch
    {
        return new Batch($this->only(self::FIELDS) + ['course_id' => $this->course_id]);
    }

    /* The fields of the form, checked. A draft can be without everything
       $own  the row that is changed, its number is not taken */
    public static function read(array $form, ?int $course, ?self $own = null, bool $isDraft = false): array
    {
        $needed = $isDraft ? 'nullable' : 'required';
        $isDate = fn (string $name) => is_string($form[$name] ?? null) && strtotime($form[$name]) !== false;
        $form = Validator::make($form, [
            'number' => [$needed, 'integer', 'between:1,9999', function ($name, $value, $fail) use ($course, $own) {
                if ($course !== null && self::isTaken($course, (int) $value, $own)) {
                    $fail(self::say("এই কোর্সে $value নম্বর ব্যাচ আগে থেকেই আছে, অন্য নম্বর দিন", "This course already has a batch $value, please choose another number"));
                }
            }],
            'mode' => ['required', Rule::in(array_keys(Batch::MODES))],
            'admission_ends_on' => [$needed, 'date_format:Y-m-d', ...($isDraft ? [] : ['after_or_equal:'.Batch::today()]), ...($isDate('starts_on') ? ['before:starts_on'] : [])],
            'starts_on' => [$needed, 'date_format:Y-m-d'],
            'ends_on' => [$needed, 'date_format:Y-m-d', ...($isDate('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'days' => [$needed, 'array'],
            'days.*' => 'integer|between:0,6',
            'time_from' => [$needed, 'date_format:H:i'],
            'time_to' => [$needed, 'date_format:H:i'],
            'seats' => [$needed, 'integer', 'between:1,10000'],
            ...Batch::SUPPORT_RULES,
        ], [
            'required' => self::say('ব্যাচের জন্য এটি লাগবে: :attribute', 'The batch needs this: :attribute'),
            'admission_ends_on.after_or_equal' => self::say('ভর্তির শেষ তারিখ পার হয়ে গেছে', 'The last day of admission is over already'),
            'admission_ends_on.before' => self::say('ভর্তির শেষ দিন ক্লাস শুরুর আগে হতে হবে', 'The admission has to end before the first class'),
            'ends_on.after_or_equal' => self::say('শেষ ক্লাস প্রথম ক্লাসের আগে হতে পারে না', 'The last class can not be before the first class'),
        ], [
            'number' => self::say('ব্যাচ নম্বর', 'batch number'),
            'admission_ends_on' => self::say('ভর্তির শেষ তারিখ', 'last day of admission'),
            'starts_on' => self::say('প্রথম ক্লাস', 'first class'),
            'ends_on' => self::say('শেষ ক্লাস', 'last class'),
            'days' => self::say('ক্লাসের দিন', 'days of the classes'),
            'time_from' => self::say('ক্লাস শুরুর সময়', 'start time'),
            'time_to' => self::say('ক্লাস শেষের সময়', 'end time'),
            'seats' => self::say('আসন', 'seats'),
        ])->validate();

        return [
            'number' => $form['number'] ?? null,
            'mode' => $form['mode'],
            'admission_ends_on' => $form['admission_ends_on'] ?? null,
            'starts_on' => $form['starts_on'] ?? null,
            'ends_on' => $form['ends_on'] ?? null,
            'days' => array_values(array_unique(array_map('intval', $form['days'] ?? []))),
            'time_from' => $form['time_from'] ?? null,
            'time_to' => $form['time_to'] ?? null,
            'support' => Batch::readSupport($form['support'] ?? null, self::say('সাপোর্ট ক্লাসের দিন ও দুটি সময়ই দিন', 'A support class needs its days and both times')),
            'seats' => $form['seats'] ?? null,
        ];
    }

    /* The stored fields as the form sends them */
    public function toForm(): array
    {
        $date = fn (string $name) => $this->$name?->toDateString();

        return ['admission_ends_on' => $date('admission_ends_on'), 'starts_on' => $date('starts_on'), 'ends_on' => $date('ends_on')]
            + $this->only(['number', 'mode', 'days', 'time_from', 'time_to', 'support', 'seats']);
    }

    /* The teacher keeps it as a draft, or sends it to the admin */
    public function send(array $values, bool $isDraft = false): void
    {
        $isNew = ! $isDraft && $this->status !== 'waiting';
        $this->fill($values + ['reason' => null])->fill(['status' => $isDraft ? 'draft' : 'waiting'])->save();
        if ($isNew) {
            $this->tellOffice();
        }
    }

    /* Opens the admission. $values: read() */
    public function approve(array $values): Batch
    {
        $batch = DB::transaction(function () use ($values) {
            $now = self::lockForUpdate()->find($this->id);
            $course = $this->course;
            if ($now?->status !== 'waiting') {
                throw ValidationException::withMessages(['status' => self::say('এটি আর অপেক্ষায় নেই', 'It is not waiting any more')]);
            }
            if ($course->pricing_model === 'free') {
                throw ValidationException::withMessages(['status' => self::say('কোর্সটি এখন ফ্রি, ফ্রি কোর্সে ব্যাচ হয় না', 'The course is free now, a free course has no batches')]);
            }
            $this->fillDetails($course, $values);
            Batch::ensureCode($course->id, Batch::suggestCode($course->title, $course->id));
            $batch = Batch::open($course->id, (int) $values['number'], array_intersect_key($values, array_flip(self::FIELDS)));
            if (! $batch) {
                throw ValidationException::withMessages(['number' => self::say('এই নম্বরের ব্যাচ আগে থেকেই আছে', 'There is a batch with this number already')]);
            }
            $this->update($values + ['status' => 'approved', 'reason' => null, 'batch_id' => $batch->id]);

            return $batch;
        });
        $this->tellTeacher('approved', "Batch $batch->name of '{$this->course->title}' is approved.".($this->course->status === 'published'
            ? ' The admission is open.' : ' The admission opens when the course is approved.'));

        return $batch;
    }

    public function reject(string $reason): bool
    {
        $isDone = self::where(['id' => $this->id, 'status' => 'waiting'])->update(['status' => 'rejected', 'reason' => $reason]) === 1;
        if ($isDone) {
            $this->refresh();
            $this->tellTeacher('rejected', "Batch $this->number of '{$this->course->title}' needs a change: $reason");
        }

        return $isDone;
    }

    /* The website sells batches only for an online or offline course, and shows its length */
    private function fillDetails(Course $course, array $values): void
    {
        $old = $more = SiteDetail::of('course', $course->id);
        if (CourseGroups::of($course, $more) !== 'batch') {
            $more['type'] = $values['mode'] === 'offline' ? 'offline' : 'live';
        }
        if (empty($more['months']) && empty($more['days'])) {
            $days = (int) Carbon::parse($values['starts_on'])->diffInDays(Carbon::parse($values['ends_on'])) + 1;
            $more += $days < 28 ? ['days' => $days] : ['months' => max(1, (int) round($days / 30.4))];
        }
        if ($more !== $old) {
            SiteDetail::store('course', $course->id, $more);
        }
    }

    private static function isTaken(int $course, int $number, ?self $own): bool
    {
        $batch = Batch::where(['course_id' => $course, 'number' => $number])->first();

        return ($batch && ($batch->status !== 'draft' || $batch->taken > 0))
            || ($number === 1 && Batch::code($course) === null && self::hasStudents($course)) // they become batch 01
            || self::where(['course_id' => $course, 'number' => $number, 'status' => 'waiting'])->when($own, fn ($query) => $query->whereKeyNot($own->id))->exists();
    }

    private static function hasStudents(int $course): bool
    {
        return Enrollment::where('course_id', $course)->whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])
            ->whereHas('user', fn ($query) => $query->where('role', 'student'))->exists();
    }

    private function tellOffice(): void
    {
        $teacher = $this->course->instructor;
        $text = "$teacher->name asks to open batch $this->number of '{$this->course->title}'.";
        foreach (User::where('role', 'admin')->get() as $admin) {
            $admin->notify(new GeneralNotification('New admission request', $text, 'course_update', null, route('admin.website.admissions')));
        }
        OfficeNotice::admission($this, $teacher);
    }

    private function tellTeacher(string $answer, string $text): void
    {
        $teacher = $this->course->instructor;
        $teacher->notify(new GeneralNotification($answer === 'approved' ? 'Batch approved' : 'Batch needs a change', $text, "course_$answer", null, route('instructor.batches')));
        PersonNotice::admission($answer, $this, $teacher);
    }

    /* The pages of the teachers are in English, the ones of the admin in the chosen language */
    private static function say(string $bn, string $en): string
    {
        return Auth::user()?->role === 'admin' ? AdminLanguage::pick($bn, $en) : $en;
    }
}
