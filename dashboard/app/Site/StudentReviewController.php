<?php

namespace App\Site;

use App\Models\Enrollment;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\View\View;

/* /student/reviews: a student writes about the own courses. EduEx had this on its public course page, which is not used.
   The form goes to its address (Front\ReviewController). A review is on the website after the admin approved it */
class StudentReviewController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('site.student-reviews', [
            'courses' => Enrollment::where('user_id', $user->id)
                ->whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])
                ->with('course:id,title,featured_image')->latest('enrolled_at')->get()->pluck('course')->filter(),
            'reviews' => Review::where('user_id', $user->id)->get()->keyBy('course_id'),
        ]);
    }

    /* A new text waits for the admin, also when the old one was approved */
    public static function saving(Review $review): void
    {
        if (config('website.url') !== '' && (! $review->exists || $review->isDirty(['comment', 'rating']))) {
            $review->is_approved = false;
        }
    }
}
