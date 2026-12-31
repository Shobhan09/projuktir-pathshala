<?php

namespace App\Site;

use App\Models\Course;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/* "Admission": a teacher asks for a batch, the admin says yes or no. With a yes the admission is open. */
class AdmissionController
{
    /* GET /admin/website/admissions/{state?} */
    public function index(string $state = 'waiting'): View
    {
        $all = Admission::with('course.instructor:id,name', 'batch')->where('status', '!=', 'draft');

        return view('site.website.admissions', [
            'state' => $state,
            'counts' => (clone $all)->reorder()->get(['id', 'status'])->countBy('status'),
            // Who waits the longest comes first
            'admissions' => $all->where('status', $state)->orderBy('updated_at', $state === 'waiting' ? 'asc' : 'desc')->limit(200)->get(),
            'recorded' => SiteDetail::allOf('course'),
        ]);
    }

    public function edit(Admission $admission): View|RedirectResponse
    {
        return $admission->status === 'waiting'
            ? view('site.website.batch-form', ['batch' => $admission->asBatch(), 'courses' => null, 'admission' => $admission->load('course.instructor')])
            : redirect()->route('admin.website.admissions');
    }

    /* PUT /admin/website/admissions/{admission}: with the fields of the form, or as the teacher sent it */
    public function approve(Request $request, Admission $admission): RedirectResponse
    {
        abort_if($admission->status === 'draft', 404);
        try {
            $values = Admission::read($request->has('number') ? $request->all() : $admission->toForm(), $admission->course_id, $admission);
            $batch = $admission->approve($values);
        } catch (ValidationException $error) {
            ToastMagic::error($error->validator->errors()->first());

            return redirect()->route('admin.website.admissions.edit', $admission)->withErrors($error->errors())->withInput();
        }
        ToastMagic::success($admission->course->status === 'published'
            ? AdminLanguage::pick("$batch->name এর ভর্তি শুরু হয়েছে", "The admission of $batch->name is open")
            : AdminLanguage::pick("$batch->name অনুমোদিত। কোর্সটি অনুমোদন করলে ভর্তি শুরু হবে।", "$batch->name is approved. The admission opens when you approve the course."));

        return redirect()->route('admin.website.admissions');
    }

    /* PUT /admin/website/admissions/{admission}/reject: { reason } */
    public function reject(Request $request, Admission $admission): RedirectResponse
    {
        $reason = $request->validate(
            ['reason' => 'required|string|max:1000'],
            ['reason.*' => AdminLanguage::pick('কারণ লিখুন, শিক্ষক এটি দেখবেন', 'Write a reason, the teacher sees it')]
        )['reason'];
        $admission->reject($reason)
            ? ToastMagic::success(AdminLanguage::pick('শিক্ষককে জানানো হয়েছে', 'The teacher is told'))
            : ToastMagic::error(AdminLanguage::pick('এটি আর অপেক্ষায় নেই', 'It is not waiting any more'));

        return redirect()->route('admin.website.admissions');
    }

    /* ---------- The teacher ---------- */

    public function create(Request $request): View|RedirectResponse
    {
        $courses = Admission::coursesOf($request->user()->id);
        if ($courses->isEmpty()) {
            return redirect()->route('instructor.batches')->with('error', 'Add a paid course first.');
        }
        $course = $courses->has($request->integer('course')) ? $request->integer('course') : $courses->keys()->first();

        // "Next batch": the same days, times and seats. Only the dates are new
        $before = Batch::where('course_id', $course)->find($request->integer('after'));
        $same = $before ? $before->only(['mode', 'days', 'time_from', 'time_to', 'support', 'seats']) : [];

        return $this->form(new Admission($same + ['course_id' => $course, 'number' => Admission::nextNumber($course)]), $courses);
    }

    public function store(Request $request): RedirectResponse
    {
        $courses = Admission::coursesOf($request->user()->id);
        $course = (int) $request->validate(['course_id' => ['required', Rule::in($courses->keys()->all())]])['course_id'];
        (new Admission(['course_id' => $course]))->send(Admission::read($request->all(), $course));

        return $this->sent();
    }

    public function change(Request $request, Admission $admission): View
    {
        $this->check($request, $admission);

        return $this->form($admission, collect([$admission->course_id => $admission->course->title]));
    }

    public function update(Request $request, Admission $admission): RedirectResponse
    {
        $this->check($request, $admission);
        $admission->send(Admission::read($request->all(), $admission->course_id, $admission));

        return $this->sent();
    }

    public function destroy(Request $request, Admission $admission): RedirectResponse
    {
        $this->check($request, $admission);
        $admission->delete();

        return redirect()->route('instructor.batches')->with('success', 'The request is removed.');
    }

    private function form(Admission $admission, $courses): View
    {
        return view('site.teacher-admission', ['admission' => $admission, 'courses' => $courses]);
    }

    private function sent(): RedirectResponse
    {
        return redirect()->route('instructor.batches')->with('success', 'Sent to the admin. The admission opens after the approval.');
    }

    /* Only the own ones, and not after the approval */
    private function check(Request $request, Admission $admission): void
    {
        abort_unless(Course::whereKey($admission->course_id)->where('instructor_id', $request->user()->id)->exists(), 404);
        abort_unless($admission->canChange(), 403, 'This batch is approved. Please ask the admin to change it.');
    }
}
