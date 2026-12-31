<?php

namespace App\Site;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/* The course form of the teachers and of the admin: says at once that a picture or video is too big, and shows how much
   of the files is sent. Without it "Saving..." stands there for minutes, and a too big file only gives an error at the end.
   Added to the finished page, as in AddMenuItem.php. What it does: public/assets/site/course-files.js */
class CourseFiles
{
    private const PAGES = ['instructor.courses.create', 'instructor.courses.edit', 'admin.website.courses.create', 'admin.website.courses.edit'];

    private const PLACE = '~<script src="[^"]*/instructor/course-builder\.js[^"]*"></script>~';

    private const MB = 1024 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! AddMenuItem::isPage($response) || ! in_array($request->route()?->getName(), self::PAGES, true)) {
            return $response;
        }

        $script = view('site.course-files', ['video' => self::biggestVideo(), 'all' => self::biggestForm()])->render();
        $html = preg_replace_callback(self::PLACE, fn ($found) => $found[0].$script, $response->getContent(), 1, $count);
        if ($count !== 1) {
            Log::warning('The course form has changed: app/Site/CourseFiles.php');

            return $response;
        }
        $view = $response->original ?? null;
        $response->setContent(str_replace('(Max 500MB)', '(Max '.self::biggestVideo().'MB)', $html));
        $response->original = $view;

        return $response;
    }

    /* In MB. StoreCourseRequest allows 500, this server may take less */
    private static function biggestVideo(): int
    {
        return max(1, min(500, self::biggestForm(), intdiv(UploadedFile::getMaxFilesize(), self::MB)));
    }

    /* All files of one save together, with some room for the texts */
    private static function biggestForm(): int
    {
        $limit = ini_parse_quantity(ini_get('post_max_size') ?: '0');

        return $limit > 0 ? max(1, intdiv($limit, self::MB) - 2) : 2048;
    }
}
