<?php

namespace App\Site;

use App\Models\Course;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/* "Batch & Admission" in the course form of the teachers: the batch goes to the admin together with the course.
   Added to the finished page, as in AddMenuItem.php. What it does there: public/assets/site/course-batch.js */
class AddAdmission
{
    private const FORMS = ['instructor.courses.create', 'instructor.courses.edit'];

    private const SAVES = ['instructor.courses.store', 'instructor.courses.update'];

    /* The end of the left column of the first step */
    private const PLACE = '~(?=</div>\s*<!-- Right Column: Media, Visibility & Pricing -->)~';

    private const SCRIPT = '~<script src="[^"]*/instructor/course-builder\.js[^"]*"></script>~';

    public function handle(Request $request, Closure $next): Response
    {
        $page = $request->route()?->getName();
        if (in_array($page, self::SAVES, true) && is_array($request->input('batch'))) {
            return $this->save($request, $next);
        }
        $response = $next($request);

        return in_array($page, self::FORMS, true) && AddMenuItem::isPage($response) ? $this->addCard($request, $response) : $response;
    }

    /* A mistake in the batch comes before the course is saved */
    private function save(Request $request, Closure $next): Response
    {
        $id = $request->route('id');
        $course = $id ? Course::where('instructor_id', $request->user()?->id)->find($id) : null;
        if ($request->user()?->role !== 'instructor' || ($id && ! $course)) {
            return $next($request); // it says no
        }
        $form = $request->input('batch');
        $own = self::openOne($course?->id);
        $isWanted = filter_var($form['send'] ?? false, FILTER_VALIDATE_BOOLEAN) && $request->input('pricing_model') !== 'free';
        $isDraft = $request->input('status') !== 'published';
        $values = $isWanted ? Admission::read($form, $course?->id, $own, $isDraft) : null;

        $response = $next($request);
        $saved = $response instanceof JsonResponse && $response->isSuccessful() ? $response->getData(true)['course']['id'] ?? null : null;
        if ($saved && $values) {
            ($own ?? new Admission(['course_id' => $saved]))->send($values, $isDraft);
        } elseif ($saved) {
            $own?->delete(); // switched off again
        }

        return $response;
    }

    private function addCard(Request $request, Response $response): Response
    {
        $id = $request->route('id') ? (int) $request->route('id') : null;
        $course = $id ? Course::find($id) : null;
        $card = view('site.course-batch', [
            'course' => $course,
            'admission' => self::openOne($id) ?? new Admission(['number' => Admission::nextNumber($id)]),
            'batches' => $id ? Batch::where('course_id', $id)->where('status', '!=', 'draft')->orderByDesc('number')->limit(3)->get() : collect(),
        ])->render();
        $script = view('site.course-batch-script')->render();
        $html = preg_replace_callback(self::PLACE, fn () => $card, $response->getContent(), 1, $places);
        $html = preg_replace_callback(self::SCRIPT, fn ($found) => $found[0].$script, $html, 1, $scripts);
        if ($places !== 1 || $scripts !== 1) {
            Log::warning('The course form has changed: app/Site/AddAdmission.php');

            return $response;
        }
        $view = $response->original ?? null;
        $response->setContent($html);
        $response->original = $view;

        return $response;
    }

    /* The request of a course that is not decided yet */
    private static function openOne(?int $course): ?Admission
    {
        return $course ? Admission::where('course_id', $course)->where('status', '!=', 'approved')->latest('id')->first() : null;
    }
}
