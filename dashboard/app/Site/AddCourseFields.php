<?php

namespace App\Site;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/* More fields in the course form of the teachers and of the admin, they are kept as fields of config/site.php:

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

    private const TEXT_PLACE = '~(?=<!-- Course Description -->)~';

    private const LISTS_PLACE = '~(?=<div class="form-group mb-4">\s*<label class="form-label-styled">Course Requirements)~';

    private const SCRIPT = '~<script src="[^"]*/instructor/course-builder\.js[^"]*"></script>~';

    /* The name in the form => the field of config/site.php */
    private const FIELDS = ['short_description' => 'summary', 'intro_video_link' => 'video', 'course_audience' => 'audience', 'course_tools' => 'tools'];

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
            'short_description' => 'nullable|string|max:'.CourseText::SHORT,
            'intro_video_link' => self::LINK_RULES,
            'course_audience' => 'nullable|string|max:2000',
            'course_tools' => 'nullable|string|max:1000',
        ], [
            'short_description.*' => 'The short description can have at most '.CourseText::SHORT.' letters.',
            'intro_video_link.*' => 'Please check the link of the promo video. It starts with https://',
        ]);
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

    private function addFields(Request $request, Response $response): Response
    {
        $id = $request->route('id') ? (int) $request->route('id') : null;
        $more = SiteDetail::of('course', $id);
        $link = view('site.video-link', ['link' => $more['video'] ?? ''])->render();
        $text = view('site.short-description', ['text' => $more['summary'] ?? '', 'most' => CourseText::SHORT])->render();
        $lists = view('site.course-lists', ['audience' => $more['audience'] ?? '', 'tools' => $more['tools'] ?? ''])->render();
        $script = '<script src="'.asset('assets/site/course-fields.js').'?v='.filemtime(public_path('assets/site/course-fields.js')).'"></script>';
        $html = preg_replace_callback(self::VIDEO_PLACE, fn ($found) => $found[0].$link, $response->getContent(), 1, $places);
        $html = preg_replace_callback(self::TEXT_PLACE, fn () => $text, $html, 1, $texts);
        $html = preg_replace_callback(self::LISTS_PLACE, fn () => $lists, $html, 1, $areas);
        $html = preg_replace_callback(self::SCRIPT, fn ($found) => $found[0].$script, $html, 1, $scripts);
        if ($places !== 1 || $texts !== 1 || $areas !== 1 || $scripts !== 1) {
            Log::warning('The course form has changed: app/Site/AddCourseFields.php');

            return $response;
        }
        $view = $response->original ?? null;
        $response->setContent($html);
        $response->original = $view;

        return $response;
    }
}
