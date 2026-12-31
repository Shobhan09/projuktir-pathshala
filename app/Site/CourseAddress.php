<?php

namespace App\Site;

use App\Models\Course;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/* The address of a course on the website: /courses/advanced-excel-with-ai. It is made from the title when the course
   is on the website for the first time, and stays when the title changes. The admin can type another one
   ("slug" in config/site.php). All addresses are kept, so an old link still opens the course. */
class CourseAddress extends Model
{
    private const LONGEST = 80;

    protected $table = 'site_course_addresses';

    protected $fillable = ['course_id', 'slug'];

    /* What the website needs, by course: ['slug' => …, 'oldSlugs' => […]] */
    public static function of(Collection $courses, Collection $details): Collection
    {
        $all = self::orderBy('id')->get(['id', 'course_id', 'slug']);
        $owners = $all->pluck('course_id', 'slug')->all();
        $own = $all->groupBy('course_id')->map->pluck('slug');

        return $courses->mapWithKeys(function (Course $course) use (&$owners, $own, $details) {
            $slugs = $own[$course->id] ?? collect();
            $typed = self::clean($details[$course->id]['slug'] ?? '');
            $slug = $typed === '' ? $slugs->first() : null;
            $slug ??= self::free($typed ?: self::fromTitle($course), $course->id, $owners);

            if (! isset($owners[$slug])) {
                self::insertOrIgnore(['course_id' => $course->id, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
                $owners[$slug] = $course->id;
            }

            return [$course->id => ['slug' => $slug, 'oldSlugs' => $slugs->reject(fn ($old) => $old === $slug)->values()->all()]];
        });
    }

    /* Only the English words: Bangla in a link becomes a long row of %E0%A6… */
    private static function fromTitle(Course $course): string
    {
        $english = self::clean(preg_replace('~[^\x20-\x7E]+|[/|+.,]~u', ' ', $course->title));

        return $english ?: (self::clean($course->title) ?: "course-{$course->id}");
    }

    private static function clean(string $text): string
    {
        $slug = Str::slug($text);
        if (strlen($slug) > self::LONGEST) {
            $slug = Str::beforeLast(substr($slug, 0, self::LONGEST + 1), '-');
            $slug = rtrim(substr($slug, 0, self::LONGEST), '-');
        }

        return ctype_digit($slug) ? "course-$slug" : $slug; // a number is the id of a course
    }

    /* The same name twice: the second one gets -2 */
    private static function free(string $slug, int $course, array $owners): string
    {
        for ($place = 1; ; $place++) {
            $try = $place === 1 ? $slug : "$slug-$place";
            if (($owners[$try] ?? $course) === $course) {
                return $try;
            }
        }
    }
}
