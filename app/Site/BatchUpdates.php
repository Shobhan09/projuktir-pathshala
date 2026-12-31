<?php

namespace App\Site;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/* Tells the teachers how their batches are doing, in the dashboard and with one email for all courses together:

   last day of admission   7, 3 and 1 days before, with the free seats
   admission is over       the day after its last day
   seats                   when 5 are left, and when all are taken
   first class             3 and 1 days before
   last class              7 days before: time for the next batch

   The dates come after 9:00 in the morning, the seats at once. The cron job of SendReplies.php starts it */
class BatchUpdates
{
    public const ADMISSION_DAYS = [1, 3, 7];

    public const START_DAYS = [1, 3];

    public const END_DAYS = [7];

    public const FEW_SEATS = 5;

    private const FIRST_HOUR = 9;

    public static function sendDue(): int
    {
        $updates = [];
        $batches = Batch::with('course.instructor')->where('status', '!=', 'draft')->whereNull('finished_at')
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', Batch::today()))
            ->whereHas('course', fn ($query) => $query->where('status', 'published'))->orderBy('course_id')->orderBy('number')->get();
        foreach ($batches as $batch) {
            foreach (self::of($batch) as $kind => [$title, $text]) {
                // Who writes the row sends the update, also when two cron jobs run at the same time
                $isNew = DB::table('site_batch_updates')->insertOrIgnore(['batch_id' => $batch->id, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
                if ($isNew) {
                    $updates[$batch->course->instructor_id][] = [$batch, $title, $text];
                }
            }
        }
        foreach ($updates as $list) {
            self::send($list[0][0]->course->instructor, $list);
        }

        return array_sum(array_map('count', $updates));
    }

    /* What there is to say about a batch today: [kind => [title, text]]. A changed date or number of seats is a new kind */
    private static function of(Batch $batch): array
    {
        $updates = [];
        $state = $batch->state();
        $isBefore = in_array($state, ['open', 'closed', 'upcoming'], true);
        $left = $batch->seatsLeft();
        $seats = $left === null ? "$batch->taken students so far." : "$left of $batch->seats seats left.";

        if ($isBefore && $batch->status === 'open' && $left === 0) {
            $updates["full:$batch->seats"] = ['All seats taken', "All $batch->seats seats are taken, so the admission is closed. You can open the next batch now."];
        } elseif ($state === 'open' && $left !== null && $left <= self::FEW_SEATS && $batch->taken > 0) {
            $updates["few:$batch->seats"] = ['Few seats left', $seats];
        }
        if (now(config('website.timezone'))->hour < self::FIRST_HOUR) {
            return $updates;
        }

        $days = $batch->daysLeft();
        $last = $batch->admission_ends_on ?? $batch->starts_on?->copy()->subDay();
        if ($days !== null && $stage = self::stage($days, self::ADMISSION_DAYS)) {
            $updates["ends-$stage:{$last->toDateString()}"] = ['Admission ends '.self::when($days), "Last day of admission: {$last->format('j M Y')}. $seats"];
        }
        if ($state === 'closed' && $batch->paused_at === null && $batch->admission_ends_on) {
            $updates["over:{$batch->admission_ends_on->toDateString()}"] = ['Admission is over', "$batch->taken students are in this batch. You can open the next batch now."];
        }
        $days = self::daysTo($batch->starts_on);
        if ($isBefore && $days !== null && $stage = self::stage($days, self::START_DAYS)) {
            $updates["starts-$stage:{$batch->starts_on->toDateString()}"] = ['Classes start '.self::when($days), "First class: {$batch->starts_on->format('j M Y')}. $batch->taken students."];
        }
        $days = self::daysTo($batch->ends_on);
        if ($state === 'running' && $days !== null && $stage = self::stage($days, self::END_DAYS)) {
            $updates["last-$stage:{$batch->ends_on->toDateString()}"] = ['Last class '.self::when($days), "Last class: {$batch->ends_on->format('j M Y')}. Time to open the admission of the next batch."];
        }

        return $updates;
    }

    /* 5 days left is still the update of "7 days", when nobody could send it before */
    private static function stage(int $days, array $stages): ?int
    {
        return $days < 0 ? null : collect($stages)->first(fn ($stage) => $days <= $stage);
    }

    private static function daysTo(?Carbon $date): ?int
    {
        return $date ? (int) Carbon::parse(Batch::today())->diffInDays(Carbon::parse($date->toDateString())) : null;
    }

    private static function when(int $days): string
    {
        return match ($days) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in $days days",
        };
    }

    private static function send(?User $teacher, array $list): void
    {
        if (! $teacher) {
            return;
        }
        $rows = [];
        foreach ($list as [$batch, $title, $text]) {
            $teacher->notify(new GeneralNotification("$batch->name: $title", "{$batch->course->title}. $text", 'course_update', null, route('instructor.batches', ['batch' => $batch->id])));
            $rows["$batch->name: $title"] = "{$batch->course->title}. $text";
        }
        PersonNotice::batchUpdates($teacher, $rows);
    }
}
