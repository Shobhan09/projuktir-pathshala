<?php

namespace App\Site;

use App\Models\User;

/* The emails to a person about something that happened: to a student about an order, to a teacher about the approval */
class PersonNotice
{
    private const LINKS = ['pending' => '/orders', 'confirmed' => '/dashboard?page=my-courses', 'cancelled' => '/contact'];

    private const LABELS = [
        'en' => ['Course', 'Order ID', 'Total', 'Payment', ['cash' => 'Cash at the campus', 'eps' => 'Online (EPS)', 'free' => 'Free course']],
        'bn' => ['কোর্স', 'অর্ডার আইডি', 'মোট', 'পেমেন্ট', ['cash' => 'ক্যাম্পাসে নগদ', 'eps' => 'অনলাইন (EPS)', 'free' => 'ফ্রি কোর্স']],
    ];

    /* $order: { number, name, email, total, method, courses: their names, language } */
    public static function order(string $status, array $order): void
    {
        $language = ($order['language'] ?? null) === 'bn' ? 'bn' : 'en';
        [$course, $number, $total, $payment, $methods] = self::LABELS[$language];

        OfficeNotice::mail($order['email'], "order-$status", [
            'name' => $order['name'],
            'email' => $order['email'],
            'language' => $language,
            'link' => config('website.url').self::LINKS[$status],
            'rows' => [
                $course => implode(', ', $order['courses']),
                $number => $order['number'],
                $total => '৳'.number_format($order['total']),
                $payment => $methods[$order['method']] ?? ucfirst($order['method']), // older orders: bkash, nagad, rocket
            ],
        ]);
    }

    /* After every change of a user */
    public static function approved(User $user): void
    {
        if ($user->role !== 'instructor' || ! $user->is_approved || ! $user->wasChanged('is_approved') || config('website.url') === '') {
            return;
        }
        OfficeNotice::mail($user->email, 'teacher-approved', [
            'name' => $user->name, 'email' => $user->email, 'language' => 'en', 'link' => config('website.url').'/dashboard',
        ]);
    }
}
