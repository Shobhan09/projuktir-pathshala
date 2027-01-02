<?php

namespace App\Site;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/* Who hears that something was cancelled or closed, or is open again (Closing.php):

   admins    everybody in the dashboard, and an email to the office and to the one who did it
   person    the student or teacher it is about, with the reason
   batch, course  the teacher with the reason, and the students with what happens now

   The emails go after the page is sent: many of them take long */
class ClosingNotice
{
    public static function closed(Closing $closing, Batch|Course|Enrollment|User $item, Collection $students, ?Batch $target): void
    {
        self::toAdmins($closing, true);
        if ($item instanceof User) {
            self::toPerson($item, 'closing-id', '/contact', self::isBangla($item) ? ['কারণ' => $closing->reason] : ['Reason' => $closing->reason]);
        } elseif ($item instanceof Enrollment) {
            $item->user->notify(new GeneralNotification("You are no longer in {$item->course->title}", "Reason: $closing->reason", 'course_update', null, route('student.my-courses')));
            self::toPerson($item->user, 'closing-enrolment', '/contact', ['কোর্স' => $item->course->title, 'কারণ' => $closing->reason]);
        } else {
            self::aboutCourse($closing, $item, $students, $target);
        }
    }

    /* $data: what came back, as it was before */
    public static function opened(Closing $closing, array $data): void
    {
        self::toAdmins($closing, false);
        if (in_array($closing->kind, ['student', 'teacher'], true)) {
            if ($user = User::find($closing->item_id)) {
                $user->notify(new GeneralNotification('Your account is open again', 'Everything is as it was before.', 'account_update', null, null));
                self::toPerson($user, 'closing-id-open', '/sign-in', []);
            }

            return;
        }
        $batch = $closing->kind === 'batch' ? Batch::find($closing->item_id) : null;
        $ended = Enrollment::with('user', 'course')->whereKey(array_column($data['ended'] ?? [], 0))->whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_COMPLETED])->get();
        $course = Course::with('instructor')->find(match ($closing->kind) {
            'course' => $closing->item_id,
            'batch' => $batch?->course_id,
            default => $ended->first()?->course_id,
        });
        if (! $course) {
            return;
        }
        $name = $batch?->name ?? $course->title;
        if ($closing->kind !== 'enrolment' && $teacher = $course->instructor) {
            $text = $batch ? "'$course->title'" : 'Students can find it again.';
            $teacher->notify(new GeneralNotification("$name is open again", $text, 'course_update', null, route($batch ? 'instructor.batches' : 'instructor.courses')));
            app()->terminating(fn () => PersonNotice::batchUpdates($teacher, ["$name is open again" => $text]));
        }
        $moved = $batch ? User::whereKey($data['users'] ?? [])->whereIn('id', fn ($query) => $query->from('site_batch_students')->where('batch_id', $batch->id)->select('user_id'))->get() : collect();
        foreach ($ended->pluck('user')->filter()->concat($moved)->unique('id') as $student) {
            $student->notify(new GeneralNotification("$name is open again", 'You are in it, as before.', 'course_update', null, route('student.my-courses')));
            self::toPerson($student, 'closing-course-open', '/dashboard?page=my-courses', ['কোর্স' => $course->title, 'ব্যাচ' => $batch?->name]);
        }
    }

    private static function toAdmins(Closing $closing, bool $isClosed): void
    {
        $who = Auth::user();
        $what = Closing::KINDS[$closing->kind][1];
        $rows = [$what => $closing->title, 'Reason' => $isClosed ? $closing->reason : null, $isClosed ? 'Closed by' : 'Opened by' => $who?->name,
            'Time' => now(config('website.timezone'))->format('j M Y, g:i A')];
        $notice = new GeneralNotification($isClosed ? "$what: cancelled or closed" : "$what: open again", $closing->title.($isClosed ? ". Reason: $closing->reason" : ''), 'admin_update', null,
            route('admin.website.closings', ['group' => Closing::groupOf($closing->kind)] + ($isClosed ? [] : ['show' => 'past'])));
        User::where('role', 'admin')->get()->each(fn (User $admin) => $admin->notify($notice));
        app()->terminating(fn () => OfficeNotice::closing($isClosed ? 'office-closing' : 'office-closing-open', $who, $rows));
    }

    private static function toPerson(User $user, string $kind, string $page, array $rows): void
    {
        app()->terminating(fn () => OfficeNotice::mail($user->email, $kind, [
            'name' => $user->name, 'email' => $user->email, 'language' => self::isBangla($user) ? 'bn' : 'en',
            'link' => config('website.url').$page, 'rows' => $rows,
        ]));
    }

    /* The dashboard of the teachers is in English, and so are their other emails */
    private static function isBangla(User $user): bool
    {
        return $user->role === 'student';
    }

    private static function aboutCourse(Closing $closing, Batch|Course $item, Collection $students, ?Batch $target): void
    {
        $choice = $closing->data['choice'];
        $batch = $item instanceof Batch ? $item : null;
        $course = $batch?->course ?? $item;
        $name = $batch?->name ?? $course->title;
        if ($teacher = $course->instructor) {
            $text = ($batch ? "'$course->title'. " : '')."Reason: $closing->reason";
            $teacher->notify(new GeneralNotification("$name is cancelled", $text, 'course_update', null, route($batch ? 'instructor.batches' : 'instructor.courses')));
            app()->terminating(fn () => PersonNotice::batchUpdates($teacher, ["$name is cancelled" => $text]));
        }
        if ($choice === 'keep') {
            return;
        }
        $now = [
            'move' => 'Your new batch is '.$target?->name.'.', 'wait' => 'You keep your course. We tell you your new batch soon.',
            'end' => 'Your enrolment is cancelled. Please talk to us about your money.',
        ][$choice];
        foreach ($students as $student) {
            $student->user->notify(new GeneralNotification("$name is cancelled", $now, 'course_update', null, route('student.my-courses')));
        }
        app()->terminating(function () use ($students, $course, $batch, $choice, $target) {
            foreach ($students as $student) {
                PersonNotice::cancelled($student->user, $course, $batch, $choice, $target);
            }
        });
    }
}
