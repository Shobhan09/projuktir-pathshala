<?php

namespace App\Site;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/* Before the admin cancels or closes something (Closing.php) there is a code in the own email. It counts for that one
   thing only, for ten minutes, and once: somebody at the open computer of the admin can not close anything */
class ClosingCode
{
    public const MINUTES = 10;

    private const TRIES = 5;

    /* Seconds until a new one can be sent, and how many in an hour */
    private const WAIT = 60;

    private const MOST = 10;

    /* '' when it is sent, 'wait' when the last one is too new, 'mail' when the email did not go out */
    public static function send(User $admin, string $kind, int $id, string $title): string
    {
        [$soon, $hour] = ["closing-code-soon.$admin->id", "closing-code-hour.$admin->id"];
        if (RateLimiter::tooManyAttempts($soon, 1) || RateLimiter::tooManyAttempts($hour, self::MOST)) {
            return 'wait';
        }
        RateLimiter::hit($soon, self::WAIT);
        RateLimiter::hit($hour, 3600);
        $code = (string) random_int(100000, 999999);
        $language = AdminLanguage::current();
        try {
            Mail::to($admin->email)->send(new SiteMail('closing-code', [
                'name' => $admin->name, 'email' => $admin->email, 'language' => $language, 'minutes' => self::MINUTES,
                'link' => config('website.url')."/admin/website/closings/create/$kind/$id",
                'rows' => [
                    $language === 'bn' ? 'কোড' : 'Code' => $code,
                    AdminLanguage::pick(...Closing::ACTIONS[$kind]) => $title,
                ],
            ]));
        } catch (Throwable $error) {
            report($error);
            RateLimiter::clear($soon);

            return 'mail';
        }
        RateLimiter::clear(self::tries($admin));
        Cache::put(self::key($admin), ['for' => "$kind:$id", 'code' => Hash::make($code)], self::MINUTES * 60);

        return '';
    }

    public static function isSent(User $admin, string $kind, int $id): bool
    {
        return (Cache::get(self::key($admin))['for'] ?? null) === "$kind:$id";
    }

    public static function check(User $admin, string $kind, int $id, string $code): bool
    {
        $sent = Cache::get(self::key($admin));
        if (($sent['for'] ?? null) !== "$kind:$id" || RateLimiter::hit(self::tries($admin), self::MINUTES * 60) > self::TRIES) {
            Cache::forget(self::key($admin));

            return false;
        }
        if (! Hash::check($code, $sent['code'])) {
            return false;
        }
        Cache::forget(self::key($admin));
        session(['closing-code' => ['for' => "$kind:$id", 'until' => now()->addMinutes(self::MINUTES)->timestamp]]);

        return true;
    }

    /* The right code was typed in this browser */
    public static function isDone(string $kind, int $id): bool
    {
        $done = session('closing-code');

        return ($done['for'] ?? null) === "$kind:$id" && $done['until'] >= now()->timestamp;
    }

    public static function forget(): void
    {
        session()->forget('closing-code');
    }

    /* ms***@gmail.com */
    public static function hide(string $email): string
    {
        [$name, $domain] = explode('@', $email) + [1 => ''];

        return mb_substr($name, 0, 2).'***@'.$domain;
    }

    private static function key(User $admin): string
    {
        return "closing-code.$admin->id";
    }

    private static function tries(User $admin): string
    {
        return "closing-code-tries.$admin->id";
    }
}
