<?php

namespace App\Site;

use App\Models\Course;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* The two parts of the courses, the same as on the website: online and offline courses have batches,
   recorded and free ones start at any time. Also puts these parts above the list of "Courses": the page
   of the dashboard stays as it is. */
class CourseGroups
{
    public const NAMES = [
        'batch' => ['অনলাইন ও অফলাইন', 'Online & Offline'],
        'recorded' => ['রেকর্ডেড', 'Recorded'],
    ];

    private const LIST = '~<div class="table-responsive">\s*<table[^>]*id="courses-table"~';

    /* $more: the extra fields for the website, "type" is one of them. The website has no "both": its batches say it */
    public static function type(Course $course, array $more): string
    {
        $type = self::choice($course, $more);

        return $course->pricing_model === 'free' ? 'free' : ($type === 'both' ? 'live' : $type);
    }

    /* What the teacher chose: live, offline, both or video */
    public static function choice(Course $course, array $more): string
    {
        $type = $more['type'] ?? ($course->is_live_course ? 'live' : 'video');

        return $type === 'free' ? 'video' : $type;
    }

    /* The batches a course of this kind can have. A recorded one becomes a course in batches with its first batch */
    public const MODES = ['live' => ['online'], 'offline' => ['offline'], 'both' => ['online', 'offline'], 'video' => ['online', 'offline']];

    public static function modes(?Course $course, array $more): array
    {
        return $course ? self::MODES[self::choice($course, $more)] : self::MODES['both'];
    }

    public static function of(Course $course, array $more): string
    {
        return in_array(self::type($course, $more), ['live', 'offline'], true) ? 'batch' : 'recorded';
    }

    /* The list asks for its courses itself, so the part is chosen here for every question of this one page */
    public static function listen(): void
    {
        Course::addGlobalScope('site-group', function ($query) {
            $ids = request()->attributes->get('site-group');
            if ($ids !== null) {
                $query->whereIn($query->getModel()->getQualifiedKeyName(), $ids);
            }
        });
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route()?->getName() !== 'admin.courses.index') {
            return $next($request);
        }

        $chosen = $request->query('group');
        $chosen = is_string($chosen) && isset(self::NAMES[$chosen]) ? $chosen : null;
        $groups = $this->groups($request);
        if ($chosen) {
            $request->attributes->set('site-group', $groups[$chosen]);
        }

        $response = $next($request);
        $request->attributes->remove('site-group');

        return AddMenuItem::isPage($response) ? $this->addTabs($response, $request, $chosen, array_map('count', $groups)) : $response;
    }

    /* ['batch' => ids, 'recorded' => ids], of the courses with the chosen status */
    private function groups(Request $request): array
    {
        $details = SiteDetail::allOf('course');
        $status = $request->query('status');
        $courses = Course::query()
            ->when(
                is_string($status) && $status !== '',
                fn ($query) => $query->where('status', $status),
                fn ($query) => $query->where('status', '!=', 'archived')
            )
            ->get(['id', 'pricing_model', 'is_live_course'])
            ->groupBy(fn ($course) => self::of($course, $details[$course->id] ?? []));

        return array_map(fn ($id) => ($courses[$id] ?? collect())->pluck('id')->all(), array_combine(array_keys(self::NAMES), array_keys(self::NAMES)));
    }

    private function addTabs(Response $response, Request $request, ?string $chosen, array $counts): Response
    {
        $view = $response->original ?? null;
        $tabs = view('site.course-groups', ['chosen' => $chosen, 'counts' => $counts, 'query' => $request->except('group', 'page')])->render();
        $html = preg_replace_callback(self::LIST, fn ($list) => $tabs.$list[0], $response->getContent(), 1);
        if ($chosen) {
            // The search and the filters stay in the same part
            $form = 'action="'.route('admin.courses.index').'">';
            $html = str_replace($form, $form.'<input type="hidden" name="group" value="'.$chosen.'">', $html);
        }
        $response->setContent($html);
        $response->original = $view; // as in AddMenuItem

        return $response;
    }
}
