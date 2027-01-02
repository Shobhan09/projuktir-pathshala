<?php

namespace App\Site;

use App\Models\Course;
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
            'Batch' => $this->batch?->name ?? '',
            'Classes' => Batch::MODES[$this->mode][1],
            'Admission until' => $date($this->admission_ends_on),
            'Classes start' => $date($this->starts_on),
            'Time' => $this->time()['en'] ?? '',
            'Seats' => (string) $this->seats,
        ];
    }

    /* As a new batch shows it: for the form of the admin */
    public function asBatch(): Batch
    {
        return new Batch($this->only(self::FIELDS) + ['course_id' => $this->course_id]);
    }

    /* The fields of the form, checked. A draft can be without everything
       $own     the row that is changed
       $inForm  it comes with the course, which says itself if it is online or offline */
    public static function read(array $form, ?int $course, ?self $own = null, bool $isDraft = false, bool $inForm = false): array
    {
        $needed = $isDraft ? 'nullable' : 'required';
        $modes = $inForm ? array_keys(Batch::MODES) : self::modesOf($course, $own?->mode);
        $isDate = fn (string $name) => is_string($form[$name] ?? null) && strtotime($form[$name]) !== false;
        $form = Validator::make($form, [
            'mode' => ['required', Rule::in($modes)],
            'admission_ends_on' => [$needed, 'date_format:Y-m-d', ...($isDraft ? [] : ['after_or_equal:'.Batch::today()]), ...($isDate('starts_on') ? ['before:starts_on'] : [])],
            'starts_on' => [$needed, 'date_format:Y-m-d', function ($name, $value, $fail) use ($course, $own, $form) {
                if ($course !== null && self::isSent($course, (string) $value, (string) ($form['mode'] ?? ''), $own)) {
                    $fail(self::say('এই তারিখের একটি ব্যাচ আগেই পাঠানো হয়েছে', 'A batch with this first class was sent already'));
                }
            }],
            'ends_on' => [$needed, 'date_format:Y-m-d', ...($isDate('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'days' => [$needed, 'array'],
            'days.*' => 'integer|between:0,6',
            'time_from' => [$needed, 'date_format:H:i'],
            'time_to' => [$needed, 'date_format:H:i'],
            'seats' => [$needed, 'integer', 'between:1,10000'],
            ...Batch::SUPPORT_RULES,
        ], [
            'required' => self::say('ব্যাচের জন্য এটি লাগবে: :attribute', 'The batch needs this: :attribute'),
            'mode.in' => self::say('এই কোর্সের ধরনের সাথে মেলে না। আগে কোর্সের ধরন বদলান।', 'The type of this course is another one. Change the course type first.'),
            'admission_ends_on.after_or_equal' => self::say('ভর্তির শেষ তারিখ পার হয়ে গেছে', 'The last day of admission is over already'),
            'admission_ends_on.before' => self::say('ভর্তির শেষ দিন ক্লাস শুরুর আগে হতে হবে', 'The admission has to end before the first class'),
            'ends_on.after_or_equal' => self::say('শেষ ক্লাস প্রথম ক্লাসের আগে হতে পারে না', 'The last class can not be before the first class'),
        ], [
            'admission_ends_on' => self::say('ভর্তির শেষ তারিখ', 'last day of admission'),
            'starts_on' => self::say('প্রথম ক্লাস', 'first class'),
            'ends_on' => self::say('শেষ ক্লাস', 'last class'),
            'days' => self::say('ক্লাসের দিন', 'days of the classes'),
            'time_from' => self::say('ক্লাস শুরুর সময়', 'start time'),
            'time_to' => self::say('ক্লাস শেষের সময়', 'end time'),
            'seats' => self::say('আসন', 'seats'),
        ])->validate();

        return [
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
            + $this->only(['mode', 'days', 'time_from', 'time_to', 'support', 'seats']);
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
            if (Closing::isClosed('teacher', $course->instructor_id) || Closing::isClosed('course', $course->id)) {
                throw ValidationException::withMessages(['status' => self::say('কোর্স বা শিক্ষকের আইডি বন্ধ আছে', 'The course or the id of the teacher is closed')]);
            }
            if ($course->pricing_model === 'free') {
                throw ValidationException::withMessages(['status' => self::say('কোর্সটি এখন ফ্রি, ফ্রি কোর্সে ব্যাচ হয় না', 'The course is free now, a free course has no batches')]);
            }
            $this->fillDetails($course, $values);
            $batch = Batch::open($course->id, array_intersect_key($values, array_flip(self::FIELDS)));
            $this->update($values + ['status' => 'approved', 'reason' => null, 'batch_id' => $batch->id, 'number' => $batch->number]);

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
            $this->tellTeacher('rejected', "The new batch of '{$this->course->title}' needs a change: $reason");
        }

        return $isDone;
    }

    /* The website sells batches only for an online or offline course, and shows its length */
    private function fillDetails(Course $course, array $values): void
    {
        $old = $more = SiteDetail::of('course', $course->id);
        if (CourseGroups::of($course, $more) !== 'batch') {
            $more['type'] = $values['mode'] === 'offline' ? 'offline' : 'live';
        } elseif (! in_array($values['mode'], CourseGroups::modes($course, $more), true)) {
            $more['type'] = 'both'; // it was a recorded one, and has the other batch already
        }
        if (empty($more['months']) && empty($more['days'])) {
            $days = (int) Carbon::parse($values['starts_on'])->diffInDays(Carbon::parse($values['ends_on'])) + 1;
            $more += $days < 28 ? ['days' => $days] : ['months' => max(1, (int) round($days / 30.4))];
        }
        if ($more !== $old) {
            SiteDetail::store('course', $course->id, $more);
        }
    }

    /* Sent twice by mistake */
    private static function isSent(int $course, string $start, string $mode, ?self $own): bool
    {
        return self::where(['course_id' => $course, 'mode' => $mode, 'status' => 'waiting'])->whereDate('starts_on', $start)
            ->when($own?->exists, fn ($query) => $query->whereKeyNot($own->id))->exists();
    }

    /* Online, offline or both, as the course. $now: what the batch is already stays possible */
    public static function modesOf(?int $course, ?string $now = null): array
    {
        $modes = CourseGroups::modes($course ? Course::find($course) : null, SiteDetail::of('course', $course));
        if ($course) { // a course from before the choice "both" can have the other batch already
            $modes = [...$modes, ...Batch::where('course_id', $course)->where('status', '!=', 'draft')->distinct()->pluck('mode')->all()];
        }

        return array_values(array_filter(array_keys(Batch::MODES), fn ($mode) => $mode === $now || in_array($mode, $modes, true)));
    }

    private function tellOffice(): void
    {
        $teacher = $this->course->instructor;
        $text = "$teacher->name asks to open a batch of '{$this->course->title}'.";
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
