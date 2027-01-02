<?php

namespace App\Site;

use App\Models\Course;
use App\Models\User;

/* The emails to a person about something that happened: to a student about an order, to a teacher about the application */
class PersonNotice
{
    private const LINKS = ['pending' => '/orders', 'confirmed' => '/dashboard?page=my-courses', 'cancelled' => '/contact'];

    private const LABELS = [
        'en' => ['Course', 'Order ID', 'Total', 'Payment', ['cash' => 'Cash at the campus', 'eps' => 'Online (EPS)', 'bkash' => 'bKash', 'free' => 'Free course'], 'Batch', 'Roll number'],
        'bn' => ['কোর্স', 'অর্ডার আইডি', 'মোট', 'পেমেন্ট', ['cash' => 'ক্যাম্পাসে নগদ', 'eps' => 'অনলাইন (EPS)', 'bkash' => 'বিকাশ', 'free' => 'ফ্রি কোর্স'], 'ব্যাচ', 'রোল নম্বর'],
    ];

    /* $order: { number, name, email, total, method, courses: their names, language, places: [{ courseId, batch }] }
       $student  after the payment, for the roll number and the batches the student is in now */
    public static function order(string $status, array $order, ?User $student = null): void
    {
        $language = ($order['language'] ?? null) === 'bn' ? 'bn' : 'en';
        [$course, $number, $total, $payment, $methods, $batch, $roll] = self::LABELS[$language];

        OfficeNotice::mail($order['email'], "order-$status", [
            'name' => $order['name'],
            'email' => $order['email'],
            'language' => $language,
            'link' => config('website.url').self::LINKS[$status],
            'rows' => array_filter([
                $course => implode(', ', $order['courses']),
                $number => $order['number'],
                $total => '৳'.number_format($order['total']),
                $payment => $methods[$order['method']] ?? ucfirst($order['method']), // older orders: nagad, rocket
                $batch => $status === 'cancelled' ? '' : self::batches($order['places'] ?? [], $student, $language),
                $roll => $student ? Roll::of($student->id) : '',
            ]),
        ]);
    }

    /* The same for an order as the API of the website gives it */
    public static function orderChanged(array $order, ?User $student): void
    {
        self::order($order['status'], [
            'courses' => array_column($order['items'], 'title'),
            'method' => $order['payment']['method'] ?? 'free',
            'places' => $order['items'],
        ] + $order, $order['status'] === 'confirmed' ? $student : null);
    }

    /* "WEB-05 (16 January 2027)": the ones of the order, after the payment the ones the student is in */
    private static function batches(array $places, ?User $student, string $language): string
    {
        $batches = $student
            ? Batch::ofStudent($student->id)->whereIn('course_id', array_column($places, 'courseId'))
            : Batch::whereIn('name', array_filter(array_column($places, 'batch')))->get();

        return $batches->map(fn ($batch) => $batch->name.($batch->starts_on ? ' ('.Batch::dateText($batch->starts_on)[$language].')' : ''))->implode(', ');
    }

    /* $answer: approved or rejected */
    public static function admission(string $answer, Admission $admission, User $teacher): void
    {
        OfficeNotice::mail($teacher->email, "teacher-batch-$answer", [
            'name' => $teacher->name, 'email' => $teacher->email, 'language' => 'en', 'link' => config('website.url').'/instructor/batches',
            'rows' => ['Reason' => (string) $admission->reason] + $admission->describe(),
        ]);
    }

    /* A batch or a course was cancelled: Closing.php. $choice: move, wait or end */
    public static function cancelled(User $student, Course $course, ?Batch $batch, string $choice, ?Batch $target): void
    {
        $start = $target?->starts_on ? ' ('.Batch::dateText($target->starts_on)['bn'].')' : '';
        OfficeNotice::mail($student->email, $batch ? 'order-batch-cancelled' : 'order-course-cancelled', [
            'name' => $student->name, 'email' => $student->email, 'language' => 'bn',
            'link' => config('website.url').($choice === 'end' ? '/contact' : '/dashboard?page=my-courses'),
            'rows' => array_filter([
                'কোর্স' => $course->title,
                'বাতিল ব্যাচ' => $batch?->name,
                'এখন কী হবে' => [
                    'move' => "আপনার নতুন ব্যাচ {$target?->name}$start", 'wait' => 'আপনার কোর্স থাকছে। নতুন ব্যাচ ঠিক হলে জানাব।',
                    'end' => 'আপনার ভর্তি বাতিল হয়েছে। টাকার বিষয়ে আমাদের সাথে কথা বলুন।',
                ][$choice],
            ]),
        ]);
    }

    /* $rows: BatchUpdates.php */
    public static function batchUpdates(User $teacher, array $rows): void
    {
        OfficeNotice::mail($teacher->email, 'teacher-batch-updates', [
            'name' => $teacher->name, 'email' => $teacher->email, 'language' => 'en', 'link' => config('website.url').'/instructor/batches', 'rows' => $rows,
        ]);
    }

    /* After every change of a user */
    public static function reviewed(User $user): void
    {
        if ($user->role !== 'instructor' || config('website.url') === '') {
            return;
        }
        $kind = match (true) {
            $user->is_approved && $user->wasChanged('is_approved') => 'teacher-approved',
            ! $user->is_approved && $user->rejection_reason !== null && $user->wasChanged('rejection_reason') => 'teacher-rejected',
            default => null,
        };
        if ($kind) {
            OfficeNotice::mail($user->email, $kind, [
                'name' => $user->name, 'email' => $user->email, 'language' => 'en', 'link' => config('website.url').'/dashboard',
                'rows' => $kind === 'teacher-rejected' ? ['Reason' => $user->rejection_reason] : [],
            ]);
        }
    }
}
