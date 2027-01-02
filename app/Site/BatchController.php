<?php

namespace App\Site;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/* "Batches": the batches of the online and offline courses, and their students with the roll numbers. The teachers see
   the ones of their own courses. They can close the admission and finish a batch, the rest is for the admin */
class BatchController
{
    public function index(Request $request, string $state = 'all'): View
    {
        Batch::prepareNext();
        $search = self::search($request);
        $courses = Batch::courses();
        $batches = Batch::with('course:id,title')->orderByDesc('id')->get();
        // Nobody can enrol in these: the list for the admin
        $closed = Course::whereIn('id', $courses->keys())->where('status', 'published')->pluck('title', 'id')->diffKeys($batches->filter(fn ($batch) => $batch->isOpen())->keyBy('course_id'));
        $batches = $batches->filter(fn ($batch) => $search === ''
            || Str::contains($batch->name.' '.$batch->course->title, $search, true));

        return view('site.website.batches', [
            'state' => $state,
            'search' => $search,
            'counts' => $batches->countBy(fn ($batch) => $batch->state()),
            'all' => $batches->count(),
            'batches' => $batches->filter(fn ($batch) => $state === 'all' || $batch->state() === $state),
            'closed' => $closed,
            'series' => BatchSeries::all($courses),
            'canAdd' => $courses->isNotEmpty(),
            'without' => self::students()->whereIn('e.course_id', DB::table('site_course_codes')->pluck('course_id'))->whereNull('b.id')->count(),
        ]);
    }

    /* PUT /batches/codes/{category}: for the next batches of its courses */
    public function code(Request $request, int $category): RedirectResponse
    {
        abort_unless(BatchSeries::all(Batch::courses())->has($category), 404);
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);
        $request->validate(
            ['code' => ['required', 'regex:'.BatchSeries::CODE]],
            ['code.*' => AdminLanguage::pick('কোড হবে ২ থেকে ৮টি ইংরেজি অক্ষর বা সংখ্যা, যেমন DM', 'A code has 2 to 8 letters or numbers, for example DM')]
        );
        if (! BatchSeries::setCode($category, $request->input('code'))) {
            return back()->withErrors(['code' => AdminLanguage::pick('এই কোড অন্য ক্যাটাগরিতে আছে', 'Another category has this code')]);
        }
        self::saved();

        return back();
    }

    public function create(Request $request): View
    {
        $courses = Batch::courses();
        $course = $courses->has($request->integer('course')) ? $request->integer('course') : $courses->keys()->first();
        abort_if($course === null, 404);

        // "Next batch": the same days, times and seats. Only the dates are new
        if ($before = Batch::where('course_id', $course)->find($request->integer('after'))) {
            return $this->form(new Batch(['status' => 'open', 'course_id' => $course] + $before->only(['mode', 'days', 'time_from', 'time_to', 'support', 'seats'])), $courses);
        }

        return $this->form(new Batch([
            'mode' => Admission::modesOf($course)[0],
            'status' => 'open',
            'starts_on' => now(config('website.timezone'))->addDays(7)->startOfDay(),
            'days' => [6, 1, 3],
            'time_from' => '20:00',
            'time_to' => '22:00',
            'seats' => 30,
            'course_id' => $course,
        ]), $courses);
    }

    public function store(Request $request): RedirectResponse
    {
        $courses = Batch::courses();
        $course = (int) $request->validate(['course_id' => ['required', 'integer', Rule::in($courses->keys()->all())]])['course_id'];
        Batch::open($course, $this->read($request, $course));
        self::saved();

        return redirect()->route('admin.website.batches');
    }

    public function edit(Batch $batch): View
    {
        return $this->form($batch);
    }

    public function update(Request $request, Batch $batch): RedirectResponse
    {
        $batch->update($this->read($request, $batch->course_id, $batch));
        Batch::prepareNext($batch->course_id);
        self::saved();

        return redirect()->route('admin.website.batches');
    }

    public function destroy(Batch $batch): RedirectResponse
    {
        if (! $batch->remove()) {
            ToastMagic::error(AdminLanguage::pick('শুধু শিক্ষার্থী ছাড়া ও শুরু না হওয়া ব্যাচ মোছা যায়', 'Only a batch without students that has not started can be deleted'));

            return back();
        }
        ToastMagic::success(AdminLanguage::pick('মোছা হয়েছে', 'Deleted'));

        return redirect()->route('admin.website.batches');
    }

    public function show(Request $request, Batch $batch): View
    {
        return $this->list($request, self::students()->where('b.id', $batch->id), ['batch' => $batch->load('course:id,title')]);
    }

    /* All students with their roll. ?only=none: who has no batch yet */
    public function studentList(Request $request): View
    {
        Roll::giveMissing();
        $only = $request->query('only') === 'none' ? 'none' : null;
        $query = self::students()->when($only, fn ($query) => $query->whereNull('b.id')
            ->whereIn('e.course_id', Batch::courses()->keys())
            ->whereIn('e.course_id', DB::table('site_course_codes')->select('course_id')));

        return $this->list($request, $query, ['batch' => null, 'only' => $only]);
    }

    /* PUT /batches/students/{user}/{course}: { batch_id } */
    public function move(Request $request, User $user, int $course): RedirectResponse
    {
        $id = $request->validate(['batch_id' => ['required', Rule::exists('site_batches', 'id')->where('course_id', $course)]])['batch_id'];
        abort_unless(Enrollment::where(['user_id' => $user->id, 'course_id' => $course])->whereIn('status', ['approved', 'completed'])->exists(), 404);

        $isDone = DB::transaction(function () use ($id, $user) {
            $batch = Batch::lockForUpdate()->findOrFail($id);
            $isIn = DB::table('site_batch_students')->where(['batch_id' => $batch->id, 'user_id' => $user->id])->exists();
            if ($isIn || $batch->isFull() || in_array($batch->state(), ['draft', 'cancelled'], true)) {
                return $isIn;
            }
            $batch->put($user->id);

            return true;
        });
        Batch::prepareNext($course);
        $isDone ? self::saved() : ToastMagic::error(AdminLanguage::pick('ওই ব্যাচে আসন খালি নেই', 'That batch has no free seat'));

        return back();
    }

    /* GET /instructor/batches */
    public function teacher(Request $request): View
    {
        $batches = Batch::with('course:id,title')->where('status', '!=', 'draft')
            ->whereHas('course', fn ($query) => $query->where('instructor_id', $request->user()->id))->orderByDesc('id')->get();
        $batch = $batches->firstWhere('id', $request->integer('batch'));
        $search = self::search($request);
        $find = self::search($request, 'find');
        $counts = $batches->countBy(fn ($one) => $one->state());
        $state = $counts->has($request->query('state')) ? $request->query('state') : null;
        $order = array_flip(['open', 'closed', 'upcoming', 'running', 'finished', 'cancelled']);
        $query = self::students()->where('c.instructor_id', $request->user()->id)->when($batch, fn ($query) => $query->where('b.id', $batch->id));

        return view('site.teacher-batches', [
            'batches' => $batches->filter(fn ($one) => ($state === null || $one->state() === $state)
                && ($find === '' || Str::contains("$one->name Batch $one->number {$one->course->title} ".Batch::MODES[$one->mode][1], $find, true)))
                ->sortBy(fn ($one) => $order[$one->state()])->values(),
            'all' => $batches->count(),
            'counts' => $counts->sortBy(fn ($count, $name) => $order[$name]),
            'state' => $state,
            'find' => $find,
            'batch' => $batch,
            'search' => $search,
            'admissions' => Admission::with('course:id,title,status', 'batch')->ofTeacher($request->user()->id)->latest('id')->limit(30)->get(),
            'canAsk' => Admission::coursesOf($request->user()->id)->isNotEmpty(),
            'students' => self::find($query, $search, ['r.roll', 'u.name', 'b.name', 'c.title']), // the emails and phones are hidden from them
        ]);
    }

    /* PUT /instructor/batches/{batch}/{action} */
    public function act(Request $request, Batch $batch, string $action): RedirectResponse
    {
        abort_unless($batch->course->instructor_id === $request->user()->id && $batch->status !== 'draft', 404);
        if (! $batch->act($action)) {
            return back()->with('error', 'This is not possible any more. Here is the batch as it is now.');
        }
        $did = ['pause' => 'closed the admission of', 'open' => 'opened the admission again of', 'finish' => 'finished', 'resume' => 'took back the end of'][$action];
        foreach (User::where('role', 'admin')->get() as $admin) {
            $admin->notify(new GeneralNotification('Batch changed', "{$request->user()->name} $did $batch->name, '{$batch->course->title}'.", 'course_update', null, route('admin.website.batches')));
        }

        return back()->with('success', [
            'pause' => "The admission of $batch->name is closed. You can open it again until the first class.",
            'open' => "The admission of $batch->name is open again.",
            'finish' => "$batch->name is finished. Its students keep their course.",
            'resume' => "$batch->name is running again.",
        ][$action]);
    }

    /* PUT /batches/{batch}/{action}: the admin takes back what a teacher did */
    public function takeBack(Batch $batch, string $action): RedirectResponse
    {
        $batch->act($action) ? self::saved() : ToastMagic::error(AdminLanguage::pick('এটি এখন আর করা যায় না', 'This is not possible any more'));

        return back();
    }

    private function list(Request $request, $query, array $details): View
    {
        $search = self::search($request);
        $students = self::find($query, $search);

        return view('site.website.batch-students', $details + [
            'only' => null,
            'search' => $search,
            'students' => $students,
            'closed' => Closing::ids('student')->pluck('item_id'),
            'numbers' => OrderController::pageNumbers($students->currentPage(), $students->lastPage()),
            // Where a student can go. [course id => batches]
            'choices' => Batch::whereIn('course_id', $students->pluck('course_id')->unique())->where('status', '!=', 'draft')->whereNull('cancelled_at')
                ->orderByDesc('number')->get()->groupBy('course_id'),
        ]);
    }

    private function form(Batch $batch, $courses = null): View
    {
        return view('site.website.batch-form', ['batch' => $batch, 'courses' => $courses]);
    }

    /* The fields of the form. A batch that is open needs everything the website shows */
    private function read(Request $request, int $course, ?Batch $batch = null): array
    {
        $needed = $request->input('status') === 'open' ? 'required' : 'nullable';
        // Batch 01 of the students we had: nobody knows the times any more
        $isOld = $batch && in_array($batch->state(), ['running', 'finished'], true);
        $form = $request->validate([
            'mode' => ['required', Rule::in(Admission::modesOf($course, $batch?->mode))],
            'status' => ['required', Rule::in(['draft', 'upcoming', 'open'])],
            'starts_on' => "$needed|date_format:Y-m-d",
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'admission_ends_on' => ['nullable', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['before:starts_on'] : [])],
            'days' => [$isOld ? 'nullable' : $needed, 'array'],
            'days.*' => 'integer|between:0,6',
            'time_from' => [$isOld ? 'nullable' : $needed, 'required_with:time_to', 'date_format:H:i'],
            'time_to' => [$isOld ? 'nullable' : $needed, 'required_with:time_from', 'date_format:H:i'],
            'seats' => [$isOld ? 'nullable' : $needed, 'integer', 'between:1,10000'],
            ...Batch::SUPPORT_RULES,
        ], [
            'mode.in' => AdminLanguage::pick('এই কোর্সের ধরনের সাথে মেলে না। আগে কোর্সের ধরন বদলান।', 'The type of this course is another one. Change the course type first.'),
            'required' => AdminLanguage::pick('ভর্তি চালু করতে এটি লাগবে', 'Needed to open the admission'),
            'required_with' => AdminLanguage::pick('শুরু ও শেষ দুটি সময়ই দিন', 'Fill in both times'),
            'before' => AdminLanguage::pick('ভর্তির শেষ দিন ক্লাস শুরুর আগে হতে হবে', 'The admission ends before the first day'),
            'after_or_equal' => AdminLanguage::pick('শেষের তারিখ শুরুর আগে হতে পারে না', 'The last day can not be before the first day'),
        ]);
        if ($batch && $form['status'] === 'draft' && $batch->taken > 0) {
            $form['status'] = $batch->status; // students are in it
        }
        $start = isset($form['starts_on']) ? Carbon::parse($form['starts_on']) : null;

        return [
            'mode' => $form['mode'],
            'status' => $form['status'],
            'admission_ends_on' => $form['admission_ends_on'] ?? null,
            'starts_on' => $start,
            'ends_on' => $form['ends_on'] ?? ($start ? Batch::lastDay($course, $start) : null),
            'days' => array_values(array_unique(array_map('intval', $form['days'] ?? []))),
            'time_from' => $form['time_from'] ?? null,
            'time_to' => $form['time_to'] ?? null,
            'support' => Batch::readSupport($form['support'] ?? null, AdminLanguage::pick('সাপোর্ট ক্লাসের দিন ও দুটি সময়ই দিন', 'A support class needs its days and both times')),
            'seats' => $form['seats'] ?? null,
        ];
    }

    /* One row for each student and course */
    private static function students()
    {
        return DB::table('enrollments as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->leftJoin('site_batch_students as s', fn ($join) => $join->on('s.user_id', '=', 'e.user_id')->on('s.course_id', '=', 'e.course_id'))
            ->leftJoin('site_batches as b', 'b.id', '=', 's.batch_id')
            ->leftJoin('site_rolls as r', 'r.user_id', '=', 'u.id')
            ->whereIn('e.status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])
            ->where('u.role', 'student');
    }

    private static function find($query, string $search, array $fields = ['r.roll', 'u.name', 'u.email', 'u.phone', 'b.name', 'c.title']): LengthAwarePaginator
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $query
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($like, $fields) {
                foreach ($fields as $field) {
                    $query->orWhere($field, 'like', $like);
                }
            }))
            ->orderByRaw('r.serial is null, r.serial, e.id')
            ->select('e.id', 'e.enrolled_at', 'u.id as user_id', 'u.name', 'u.email', 'u.phone', 'c.id as course_id', 'c.title as course', 'b.id as batch_id', 'b.name as batch', 'r.roll')
            ->paginate(20)->withQueryString();
    }

    private static function search(Request $request, string $name = 'search'): string
    {
        $search = $request->query($name);

        return is_string($search) ? mb_substr(trim($search), 0, 100) : '';
    }

    private static function saved(): void
    {
        ToastMagic::success(AdminLanguage::pick('সেভ হয়েছে', 'Saved'));
    }
}
