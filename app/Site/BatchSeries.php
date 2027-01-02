<?php

namespace App\Site;

use App\Models\Course;
use App\Models\CourseCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/* The batch numbers. All courses of a category count together, whoever teaches them: DM-01 and DM-02 can be two courses,
   and the next batch of the first one is DM-03. So no number is there twice, also when two admissions open at once */
class BatchSeries
{
    public const CODE = '/^[A-Z][A-Z0-9]{1,7}$/D';

    /* The address of a category => its code. The admin can change it, other categories get the first letters */
    private const CODES = [
        'marketing' => 'DM', 'design' => 'GD', 'web' => 'WEB', 'program' => 'PRG', 'video' => 'VE',
        'ai' => 'AI', 'it' => 'IT', 'cyber' => 'CS', 'english' => 'ENG',
    ];

    /* Only inside a transaction: the row stays locked, so the next one waits. [name, number] */
    public static function take(int $course): array
    {
        $category = self::categoryOf($course);
        for ($try = 0; $try < 5 && ! DB::table('site_batch_series')->where('category_id', $category)->exists(); $try++) {
            DB::table('site_batch_series')->insertOrIgnore(
                ['category_id' => $category, 'code' => self::suggest($category), 'created_at' => now(), 'updated_at' => now()]
            );
        }
        $series = DB::table('site_batch_series')->where('category_id', $category)->lockForUpdate()->first();
        $number = self::nextNumber($category, $course, $series->last_number);
        DB::table('site_batch_series')->where('category_id', $category)->update(['last_number' => $number, 'updated_at' => now()]);

        return [self::name($series->code, $number), $number];
    }

    /* Nobody saw the number of a draft: when it was the last one, the next batch gets it */
    public static function giveBack(Batch $batch): void
    {
        DB::table('site_batch_series')->where(['category_id' => self::categoryOf($batch->course_id), 'last_number' => $batch->number])
            ->update(['last_number' => max(0, $batch->number - 1)]);
    }

    /* The name the next batch of a course gets, when no other one is faster */
    public static function peek(int $course): string
    {
        $category = self::categoryOf($course);
        $series = DB::table('site_batch_series')->where('category_id', $category)->first();

        return self::name($series->code ?? self::suggest($category), self::nextNumber($category, $course, $series->last_number ?? 0));
    }

    /* For the admin: [category id => { title, code, next }], of the categories with a course in batches */
    public static function all(Collection $courses): Collection
    {
        $first = Course::whereIn('id', $courses->keys())->orderBy('id')->get(['id', 'course_category_id'])
            ->unique('course_category_id')->keyBy(fn ($course) => (int) $course->course_category_id);
        $names = CourseCategory::whereIn('id', $first->keys())->pluck('name', 'id');

        return $first->map(function ($course, $category) use ($names) {
            $next = self::peek($course->id);

            return ['title' => $names[$category] ?? AdminLanguage::pick('ক্যাটাগরি ছাড়া', 'Without a category'), 'code' => Str::beforeLast($next, '-'), 'next' => $next];
        });
    }

    /* For the next batches. The ones we have keep their names. false: the code is taken */
    public static function setCode(int $category, string $code): bool
    {
        if (in_array($code, self::usedByOthers($category), true)) {
            return false;
        }
        DB::table('site_batch_series')->insertOrIgnore(['category_id' => $category, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('site_batch_series')->where('category_id', $category)->update(['code' => $code, 'updated_at' => now()]);

        return true;
    }

    private static function categoryOf(int $course): int
    {
        return (int) Course::whereKey($course)->value('course_category_id');
    }

    /* Also higher than the numbers from before, when every course counted for itself */
    private static function nextNumber(int $category, int $course, int $last): int
    {
        $before = Batch::query()->where(fn ($query) => $query->where('course_id', $course)
            ->orWhereIn('course_id', Course::whereRaw('coalesce(course_category_id, 0) = ?', [$category])->select('id')))->max('number');

        return 1 + max($last, (int) $before);
    }

    private static function suggest(int $category): string
    {
        $slug = (string) CourseCategory::whereKey($category)->value('slug');
        $letters = Str::upper(substr(preg_replace('/[^a-z]/i', '', $slug), 0, 3));
        $code = self::CODES[$slug] ?? (strlen($letters) > 1 ? $letters : 'PPI');
        $used = self::usedByOthers($category);
        for ($number = 2, $free = $code; in_array($free, $used, true); $number++) {
            $free = $code.$number;
        }

        return $free;
    }

    private static function usedByOthers(int $category): array
    {
        $names = Batch::whereIn('course_id', Course::whereRaw('coalesce(course_category_id, 0) <> ?', [$category])->select('id'))->pluck('name');

        return DB::table('site_batch_series')->where('category_id', '<>', $category)->pluck('code')
            ->merge($names->map(fn ($name) => Str::beforeLast($name, '-')))->unique()->values()->all();
    }

    private static function name(string $code, int $number): string
    {
        return sprintf('%s-%02d', $code, $number);
    }
}
