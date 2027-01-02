<?php

namespace App\Site;

use App\Models\Course;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/* "Batch & Admission" in the course form of the teachers: the online batch, the offline one or both, as the type of the
   course says, each with its own dates. They go to the admin together with the course.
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
        $isDraft = $request->input('status') !== 'published';
        [$own, $values] = [[], []];
        foreach (array_keys(Batch::MODES) as $mode) {
            $form = $request->input("batch.$mode");
            $own[$mode] = self::openOne($course?->id, $mode);
            $type = (string) $request->input('course_type');
            $fits = $type === '' || ($type !== 'video' && in_array($mode, CourseGroups::MODES[$type] ?? [], true));
            if (is_array($form) && $fits && filter_var($form['send'] ?? false, FILTER_VALIDATE_BOOLEAN) && $request->input('pricing_model') !== 'free') {
                $values[$mode] = self::read($mode, $form, $course?->id, $own[$mode], $isDraft);
            }
        }

        $response = $next($request);
        $saved = $response instanceof JsonResponse && $response->isSuccessful() ? $response->getData(true)['course']['id'] ?? null : null;
        foreach ($saved ? $own : [] as $mode => $admission) {
            if (isset($values[$mode])) {
                ($admission ?? new Admission(['course_id' => $saved]))->send($values[$mode], $isDraft);
            } else {
                $admission?->delete(); // switched off again
            }
        }

        return $response;
    }

    /* The messages say which of the two batches is wrong */
    private static function read(string $mode, array $form, ?int $course, ?Admission $own, bool $isDraft): array
    {
        try {
            return Admission::read(['mode' => $mode] + $form, $course, $own, $isDraft, true);
        } catch (ValidationException $error) {
            $title = Batch::MODES[$mode][1];
            throw ValidationException::withMessages(collect($error->errors())
                ->mapWithKeys(fn ($texts, $field) => ["batch.$mode.$field" => array_map(fn ($text) => "$title batch: $text", $texts)])->all());
        }
    }

    private function addCard(Request $request, Response $response): Response
    {
        $id = $request->route('id') ? (int) $request->route('id') : null;
        $course = $id ? Course::find($id) : null;
        $batches = $id ? Batch::where('course_id', $id)->where('status', '!=', 'draft')->orderByDesc('number')->get() : collect();
        $admissions = [];
        foreach (array_keys(Batch::MODES) as $mode) {
            $has = $batches->contains(fn ($batch) => $batch->mode === $mode && ! in_array($batch->state(), ['finished', 'cancelled'], true)); // approved before the course
            $admission = self::openOne($id, $mode) ?? ($has ? null : new Admission(['mode' => $mode]));
            if ($admission) {
                $admissions[$mode] = $admission;
            }
        }
        $card = view('site.course-batch', [
            'course' => $course,
            'admissions' => $admissions,
            'batches' => $batches->take(3),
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

    /* The online or offline request of a course that is not decided yet */
    private static function openOne(?int $course, string $mode): ?Admission
    {
        return $course ? Admission::where(['course_id' => $course, 'mode' => $mode])->where('status', '!=', 'approved')->latest('id')->first() : null;
    }
}
