<?php

namespace App\Site;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* "Close id" on the pages "All Students" and "All Instructors" of the admin, and on the page of each person.
   Added to the finished page, as in AddBatches.php */
class AddCloseButtons
{
    private const PAGES = ['admin.students.index', 'admin.students.show', 'admin.instructors.index', 'admin.instructors.show'];

    /* After "View" in a list, and after the pencil at the top of the page of one person */
    private const PLACE = '~<a href="[^"]*/admin/(students|instructors)/(\d+)(?:/edit)?"\s+class="btn (btn-sm btn-info|btn-icon btn-warning)"[^>]*>.*?</a>~s';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->user()?->role !== 'admin' || ! $request->routeIs(...self::PAGES) || ! AddMenuItem::isPage($response)) {
            return $response;
        }
        $isStudent = $request->routeIs('admin.students.*');
        $kind = $isStudent ? 'student' : 'teacher';
        $closed = Closing::ids($kind)->pluck('item_id');
        $view = $response->original ?? null;
        $response->setContent(preg_replace_callback(self::PLACE, function (array $found) use ($isStudent, $kind, $closed) {
            if (($found[1] === 'students') !== $isStudent) {
                return $found[0];
            }
            $isClosed = $closed->contains((int) $found[2]);
            $address = $isClosed
                ? route('admin.website.closings', ['group' => $isStudent ? 'students' : 'teachers'])
                : route('admin.website.closings.create', [$kind, $found[2]]);
            $size = str_contains($found[3], 'btn-sm') ? 'btn-sm' : 'btn-icon';

            return $found[0].'<a href="'.e($address).'" class="btn '.$size.($isClosed ? ' btn-secondary' : ' btn-danger').'" title="'.($isClosed ? 'Id is closed' : 'Close id').'" data-close="'.$found[2].'"><i class="fas fa-'.($isClosed ? 'lock' : 'ban').'"></i></a>';
        }, $response->getContent()) ?? $response->getContent());
        $response->original = $view;

        return $response;
    }
}
