<?php

namespace App\Site;

use App\Models\Course;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/* More fields in the course form of the teachers and of the admin, they are kept as fields of config/site.php:

   "Course Type"        type: online, offline, both or recorded. AddAdmission.php asks for the batches of that type
   "Short description"  summary, the text at the top of the course page
   "Or paste a link"    video, under "Intro / Promo Video". The website shows it before an uploaded file
   "Who This Course Is For" and "Tools Students Will Learn"
                        audience and tools, one on each line. Empty: the course page does not have them. They stand
                        before "Course Requirements", a field of EduEx that is on the course page too

   Added to the finished page, as in AddMenuItem.php. What they do there: public/assets/site/course-fields.js */
class AddCourseFields
{
    private const FORMS = ['instructor.courses.create', 'instructor.courses.edit', 'admin.website.courses.create', 'admin.website.courses.edit'];

    private const SAVES = ['instructor.courses.store', 'instructor.courses.update', 'admin.website.courses.store', 'admin.website.courses.update'];

    private const VIDEO_PLACE = '~<label for="introVideo".*?</label>~s';

    private const TYPE_PLACE = '~(?=<!-- Card: Basic Information -->)~';

    private const TEXT_PLACE = '~(?=<!-- Course Description -->)~';

    private const LISTS_PLACE = '~(?=<div class="form-group mb-4">\s*<label class="form-label-styled">Course Requirements)~';

    private const SCRIPT = '~<script src="[^"]*/instructor/course-builder\.js[^"]*"></script>~';

    /* The name in the form => the field of config/site.php */
    private const FIELDS = ['course_type' => 'type', 'short_description' => 'summary', 'intro_video_link' => 'video', 'course_audience' => 'audience', 'course_tools' => 'tools'];

    public const LINK_RULES = 'nullable|string|max:500|url:http,https';

    public function handle(Request $request, Closure $next): Response
    {
        $page = $request->route()?->getName();
        if (in_array($page, self::SAVES, true) && $request->hasAny(array_keys(self::FIELDS))) {
            return $this->save($request, $next);
        }
        $response = $next($request);

        return in_array($page, self::FORMS, true) && AddMenuItem::isPage($response) ? $this->addFields($request, $response) : $response;
    }

    private function save(Request $request, Closure $next): Response
    {
        $form = $request->validate([
            'course_type' => [
                $request->input('status') === 'published' && $request->input('pricing_model') !== 'free' ? 'required' : 'nullable',
                Rule::in(array_keys(CourseGroups::MODES)),
                fn ($name, $value, $fail) => ($batch = self::otherBatch((int) $request->route('id'), (string) $value))
                    ? $fail("$batch->name is an ".strtolower(Batch::MODES[$batch->mode][1]).' batch. The type can change when it is finished.') : null,
            ],
            'short_description' => 'nullable|string|max:'.CourseText::SHORT,
            'intro_video_link' => self::LINK_RULES,
            'course_audience' => 'nullable|string|max:2000',
            'course_tools' => 'nullable|string|max:1000',
        ], [
            'course_type.required' => 'Please choose the course type: online, offline or recorded.',
            'course_type.in' => 'Please choose the course type: online, offline or recorded.',
            'short_description.*' => 'The short description can have at most '.CourseText::SHORT.' letters.',
            'intro_video_link.*' => 'Please check the link of the promo video. It starts with https://',
        ]);
        if (! empty($form['course_type'])) {
            $request->merge(['is_live_course' => in_array($form['course_type'], ['live', 'both'], true) ? '1' : '0']); // the field of EduEx
        } else {
            unset($form['course_type']);
        }
        $response = $next($request);

        $id = $response instanceof JsonResponse && $response->isSuccessful() ? $response->getData(true)['course']['id'] ?? null : null;
        if ($id) {
            $old = $more = SiteDetail::of('course', $id);
            foreach (array_intersect_key(self::FIELDS, $form) as $name => $field) {
                $more[$field] = $form[$name];
            }
            if (array_filter($more) !== $old) {
                SiteDetail::store('course', $id, $more);
            }
        }

        return $response;
    }

    /* The batch that does not fit to a new type: its students are in the middle of it */
    private static function otherBatch(int $course, string $type): ?Batch
    {
        $modes = $type === 'video' ? [] : CourseGroups::MODES[$type] ?? null;
        if (! $course || $modes === null || $type === (SiteDetail::of('course', $course)['type'] ?? null)) {
            return null;
        }

        return Batch::where('course_id', $course)->where('status', '!=', 'draft')->whereNotIn('mode', $modes)->get()
            ->first(fn ($batch) => ! in_array($batch->state(), ['finished', 'cancelled'], true));
    }

    private function addFields(Request $request, Response $response): Response
    {
        $id = $request->route('id') ? (int) $request->route('id') : null;
        $more = SiteDetail::of('course', $id);
        $course = $id ? Course::find($id) : null;
        $chosen = $course ? CourseGroups::choice($course, $more) : null;
        if (in_array($chosen, ['live', 'offline'], true) && count(Admission::modesOf($id)) === 2) {
            $chosen = 'both';
        }
        $type = view('site.course-type', ['chosen' => $chosen])->render();
        $link = view('site.video-link', ['link' => $more['video'] ?? ''])->render();
        $text = view('site.short-description', ['text' => $more['summary'] ?? '', 'most' => CourseText::SHORT])->render();
        $lists = view('site.course-lists', ['audience' => $more['audience'] ?? '', 'tools' => $more['tools'] ?? ''])->render();
        $script = '<script src="'.asset('assets/site/course-fields.js').'?v='.filemtime(public_path('assets/site/course-fields.js')).'"></script>';
        $html = preg_replace_callback(self::VIDEO_PLACE, fn ($found) => $found[0].$link, $response->getContent(), 1, $places);
        $html = preg_replace_callback(self::TYPE_PLACE, fn () => $type, $html, 1, $types);
        $html = preg_replace_callback(self::TEXT_PLACE, fn () => $text, $html, 1, $texts);
        $html = preg_replace_callback(self::LISTS_PLACE, fn () => $lists, $html, 1, $areas);
        $html = preg_replace_callback(self::SCRIPT, fn ($found) => $found[0].$script, $html, 1, $scripts);
        if ($places !== 1 || $types !== 1 || $texts !== 1 || $areas !== 1 || $scripts !== 1) {
            Log::warning('The course form has changed: app/Site/AddCourseFields.php');

            return $response;
        }
        $view = $response->original ?? null;
        $response->setContent($html);
        $response->original = $view;

        return $response;
    }
}
