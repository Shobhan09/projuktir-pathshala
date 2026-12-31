<?php

namespace App\Site;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/* "Or paste a link" under "Intro / Promo Video" in the course form of the teachers and of the admin. It is the field
   "video" of config/site.php, and the website shows it before an uploaded file.
   Added to the finished page, as in AddMenuItem.php. What it does there: public/assets/site/video-link.js */
class AddVideoLink
{
    private const FORMS = ['instructor.courses.create', 'instructor.courses.edit', 'admin.website.courses.create', 'admin.website.courses.edit'];

    private const SAVES = ['instructor.courses.store', 'instructor.courses.update', 'admin.website.courses.store', 'admin.website.courses.update'];

    private const PLACE = '~<label for="introVideo".*?</label>~s';

    private const SCRIPT = '~<script src="[^"]*/instructor/course-builder\.js[^"]*"></script>~';

    private const FIELD = 'intro_video_link';

    public const RULES = 'nullable|string|max:500|url:http,https';

    public function handle(Request $request, Closure $next): Response
    {
        $page = $request->route()?->getName();
        if (in_array($page, self::SAVES, true) && $request->has(self::FIELD)) {
            return $this->save($request, $next);
        }
        $response = $next($request);

        return in_array($page, self::FORMS, true) && AddMenuItem::isPage($response) ? $this->addField($request, $response) : $response;
    }

    private function save(Request $request, Closure $next): Response
    {
        $link = $request->validate([self::FIELD => self::RULES], [
            self::FIELD.'.*' => 'Please check the link of the promo video. It starts with https://',
        ])[self::FIELD] ?? null;
        $response = $next($request);

        $id = $response instanceof JsonResponse && $response->isSuccessful() ? $response->getData(true)['course']['id'] ?? null : null;
        $old = SiteDetail::of('course', $id);
        if ($id && ($old['video'] ?? null) !== $link) {
            SiteDetail::store('course', $id, ['video' => $link] + $old);
        }

        return $response;
    }

    private function addField(Request $request, Response $response): Response
    {
        $id = $request->route('id') ? (int) $request->route('id') : null;
        $field = view('site.video-link', ['name' => self::FIELD, 'link' => SiteDetail::of('course', $id)['video'] ?? ''])->render();
        $script = '<script src="'.asset('assets/site/video-link.js').'?v='.filemtime(public_path('assets/site/video-link.js')).'"></script>';
        $html = preg_replace_callback(self::PLACE, fn ($found) => $found[0].$field, $response->getContent(), 1, $places);
        $html = preg_replace_callback(self::SCRIPT, fn ($found) => $found[0].$script, $html, 1, $scripts);
        if ($places !== 1 || $scripts !== 1) {
            Log::warning('The course form has changed: app/Site/AddVideoLink.php');

            return $response;
        }
        $view = $response->original ?? null;
        $response->setContent($html);
        $response->original = $view;

        return $response;
    }
}
