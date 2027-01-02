<?php

namespace App\Site;

use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/* "Admission & classes" of the admin: every teacher with the courses on the website, and of each course which admission
   is going on, which classes are running, how many students there are and how many seats are left */
class TeacherOverview
{
    public const SHOW = [
        'all' => ['সব', 'All'],
        'admission' => ['ভর্তি চলছে', 'Admission open'],
        'classes' => ['ক্লাস চলছে', 'Classes running'],
        'closed' => ['ভর্তি বন্ধ', 'Admission closed'],
    ];

    public function __invoke(Request $request, string $show = 'all'): View
    {
        Batch::prepareNext();
        $find = $request->query('find');
        $find = is_string($find) ? mb_substr(trim($find), 0, 100) : '';
        $details = SiteDetail::allOf('course');
        $batches = Batch::orderBy('number')->get()->groupBy('course_id');
        $students = Enrollment::whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])
            ->whereHas('user', fn ($query) => $query->where('role', 'student'))
            ->groupBy('course_id')->selectRaw('course_id, count(*) as total')->pluck('total', 'course_id');

        $courses = Course::with('instructor:id,name,email')->where('status', 'published')->orderBy('title')->get()
            ->map(function ($course) use ($details, $batches, $students) {
                $more = $details[$course->id] ?? [];
                $own = ($batches[$course->id] ?? collect())->keyBy('id');
                $running = $own->filter(fn ($batch) => $batch->state() === 'running');
                $coming = $own->filter(fn ($batch) => in_array($batch->state(), ['open', 'closed', 'upcoming'], true));
                $isBatch = CourseGroups::of($course, $more) === 'batch';
                $isOpen = $coming->contains(fn ($batch) => $batch->isOpen());

                return (object) [
                    'course' => $course,
                    'type' => $course->pricing_model === 'free' ? ['ফ্রি', 'Free'] : config('site.course.fields.type.choices')[CourseGroups::choice($course, $more)],
                    'isBatch' => $isBatch,
                    'coming' => $coming->values(),
                    'running' => $running->values(),
                    'students' => (int) ($students[$course->id] ?? 0),
                    'in' => array_keys(array_filter(['all' => true, 'admission' => $isOpen, 'classes' => $running->isNotEmpty(), 'closed' => $isBatch && ! $isOpen])),
                ];
            })
            ->filter(fn ($one) => $find === '' || Str::contains($one->course->title.' '.$one->course->instructor?->name.' '
                .$one->coming->concat($one->running)->pluck('name')->implode(' '), $find, true));

        return view('site.website.overview', [
            'show' => $show,
            'find' => $find,
            'closed' => Closing::ids('teacher')->pluck('item_id'),
            'counts' => $courses->flatMap(fn ($one) => $one->in)->countBy(),
            'teachers' => $courses->filter(fn ($one) => in_array($show, $one->in, true))
                ->groupBy(fn ($one) => $one->course->instructor_id)
                ->sortBy(fn ($list) => Str::lower((string) $list->first()->course->instructor?->name)),
        ]);
    }
}
