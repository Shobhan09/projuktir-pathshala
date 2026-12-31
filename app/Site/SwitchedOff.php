<?php

namespace App\Site;

use App\Models\Assignment;
use App\Models\Quiz;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/* A teacher switches a quiz or an assignment off and on. The students do not see it while it is off, and it does not
   count for the progress. The answers they sent before stay.
   The switch is added to the finished pages "Quizzes" and "Assignments", as in AddMenuItem.php */
class SwitchedOff
{
    public const KINDS = ['quizzes' => Quiz::class, 'assignments' => Assignment::class];

    private const TABLE = 'site_switched_off';

    /* The old results of a student: they need its name also when it is off */
    private const RESULTS = ['student/quiz-attempts', 'student/assignments', 'student/courses/*/quiz/attempt/*', 'student/courses/*/assignment/submission/*', 'api/user/quizzes'];

    public static function listen(): void
    {
        foreach (self::KINDS as $kind => $model) {
            $model::addGlobalScope('switched-on', function (Builder $query) use ($kind) {
                if (Auth::user()?->role === 'student' && ! request()->is(...self::RESULTS)) {
                    $query->whereNotIn($query->getModel()->getQualifiedKeyName(), DB::table(self::TABLE)->where('kind', $kind)->select('item_id'));
                }
            });
        }
    }

    /* PUT /instructor/{kind}/{id}/switch: { on } */
    public function change(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = self::KINDS[$kind]::whereHas('topic.course', fn ($query) => $query->where('instructor_id', $request->user()->id))->findOrFail($id);
        $isOn = $request->boolean('on');
        $isOn
            ? DB::table(self::TABLE)->where(['kind' => $kind, 'item_id' => $id])->delete()
            : DB::table(self::TABLE)->insertOrIgnore(['kind' => $kind, 'item_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', "\"$item->title\" is ".($isOn ? 'on. The students see it.' : 'off. The students do not see it.'));
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $kind = ['instructor.quizzes.index' => 'quizzes', 'instructor.assignments.index' => 'assignments'][$request->route()?->getName()] ?? null;
        $page = $response->original ?? null;
        $items = $kind && AddMenuItem::isPage($response) && $page instanceof \Illuminate\View\View ? $page->getData()[$kind] ?? [] : [];
        if (count($items) === 0) {
            return $response;
        }

        $off = DB::table(self::TABLE)->where('kind', $kind)->pluck('item_id')->flip();
        $html = $response->getContent();
        foreach ($items as $item) {
            $link = '<a href="'.route("instructor.$kind.show", $item->id).'" class="eduex-filter-btn';
            if (substr_count($html, $link) !== 1) {
                Log::warning('The list has changed: app/Site/SwitchedOff.php');

                return $response;
            }
            $html = str_replace($link, view('site.switch', ['kind' => $kind, 'item' => $item, 'isOn' => ! $off->has($item->id)])->render().$link, $html);
        }
        $response->setContent($html);
        $response->original = $page;

        return $response;
    }
}
