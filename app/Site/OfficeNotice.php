<?php

namespace App\Site;

use Illuminate\Support\Facades\Mail;
use Throwable;

/* The office (WEBSITE_OFFICE_EMAIL) hears about everybody who signs up or in, on the website and in the dashboard */
class OfficeNotice
{
    private const KINDS = [
        'welcome' => ['office-signed-up', 'student'],
        'welcome-teacher' => ['office-signed-up', 'teacher'],
        'signed-in-student' => ['office-signed-in', 'student'],
        'signed-in-teacher' => ['office-signed-in', 'teacher'],
        'signed-in-admin' => ['office-signed-in', 'admin'],
    ];

    /* $kind and $details are the ones of the email to the person: SiteMail.php */
    public static function send(string $kind, array $details): void
    {
        $office = config('website.office_email');
        if ($office === '' || ! isset(self::KINDS[$kind])) {
            return;
        }
        [$notice, $role] = self::KINDS[$kind];
        $details = [
            'language' => 'en',
            'link' => config('website.url').'/ppi-admin',
            'visit' => ['name' => $details['name'], 'role' => ucfirst($role)] + ($details['visit'] ?? []),
        ] + $details;

        try {
            Mail::to($office)->send(new SiteMail($notice, $details));
        } catch (Throwable $error) {
            report($error);
        }
    }
}
