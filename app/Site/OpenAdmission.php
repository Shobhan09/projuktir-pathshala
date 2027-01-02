<?php

namespace App\Site;

use App\Models\Course;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Courses are bought on the website, which asks for an open batch. The dashboard has own addresses for buying too:
   they follow the same rule, so nobody enrols there after the last day. The staff can still add a student */
class OpenAdmission
{
    private const COURSES = '~^(?:api/)?(?:courses/(\d+)/(?:enroll|checkout)|subscriptions/enroll(?:-course)?/(\d+))$~';

    private const BUNDLES = '~^(?:api/)?bundles/(\d+)/checkout$~';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('post')) {
            return $next($request);
        }
        $path = trim($request->path(), '/');
        $isBundle = preg_match(self::BUNDLES, $path, $found) === 1;
        if (! $isBundle && ! preg_match(self::COURSES, $path, $found)) {
            return $next($request);
        }
        $id = (int) end($found);
        $isBundle = $isBundle || $request->input('type') === 'bundle'; // EduEx takes bundles at both addresses
        $courses = $isBundle ? Course::whereHas('bundles', fn ($query) => $query->whereKey($id))->get() : Course::whereKey($id)->get();

        $closed = $courses->first(fn ($course) => ! Batch::admits($course));
        if (! $closed) {
            return $next($request);
        }
        $message = "$closed->title: the admission is closed. Please wait for the next batch.";

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['success' => false, 'message' => $message], 409)
            : back()->with('error', $message);
    }
}
