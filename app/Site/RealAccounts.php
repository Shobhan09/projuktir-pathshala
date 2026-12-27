<?php

namespace App\Site;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/* Students and teachers need an email address, of any domain, and a mobile number that can be real. The website checks it
   (server/src/utils/checkForm.js has the same rules), but the dashboard and the API of its apps have doors of
   their own to sign up: here they get the same rules. */
class RealAccounts
{
    private const SIGN_UP = ['register', 'become-instructor', 'api/auth/register', 'api/instructor/auth/register'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('post') && config('website.url') !== '' && $request->is(self::SIGN_UP)) {
            self::check(self::isRealEmail($request->input('email')), 'email', 'Enter a real email address.');
            self::check(! $request->filled('phone') || self::isRealPhone($request->input('phone')), 'phone', 'Enter a real mobile number.');
        }

        return $next($request);
    }

    /* name@gmail.com, info@company.com ... At gmail.com only an address that Gmail can have */
    public static function isRealEmail(mixed $email): bool
    {
        if (! is_string($email) || strlen(trim($email)) > 100) {
            return false;
        }
        if (preg_match('/@gmail\.com$/iD', trim($email))) {
            return self::isGmail($email);
        }

        return preg_match("/^[a-z0-9_%+'-]+(\.[a-z0-9_%+'-]+)*@([a-z0-9]+(-+[a-z0-9]+)*\.)+[a-z][a-z0-9-]*[a-z0-9]$/iD", trim($email)) === 1;
    }

    /* 6 to 30 letters and digits, with single dots between them */
    public static function isGmail(mixed $email): bool
    {
        return is_string($email) && preg_match('/^[a-z0-9](\.?[a-z0-9]){5,29}@gmail\.com$/iD', trim($email)) === 1;
    }

    /* A mobile number of Bangladesh, but not 01711111111 or 01712345678 */
    public static function isRealPhone(mixed $phone): bool
    {
        if (! is_string($phone) || ! preg_match('/^(\+?88)?(01[3-9]\d{8})$/D', str_replace([' ', '-'], '', $phone), $parts)) {
            return false;
        }
        $end = substr($parts[2], -8);

        return ! preg_match('/(\d)\1{6}/', $parts[2]) && ! str_contains('0123456789', $end) && ! str_contains('9876543210', $end);
    }

    private static function check(bool $isGood, string $field, string $message): void
    {
        if (! $isGood) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
