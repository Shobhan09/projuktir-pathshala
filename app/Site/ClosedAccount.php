<?php

namespace App\Site;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/* A student or teacher whose id the admin closed (Closing.php) is signed out at the next page, and the apps get 403.
   The website does the same: server/src/utils/session.js. The admin can still look at the dashboard with "Login as" */
class ClosedAccount
{
    public const MESSAGE = 'This account is closed. Please talk to our office.';

    public function handle(Request $request, Closure $next): Response
    {
        $isApi = $request->is('api/*');
        $user = $isApi ? $request->user('sanctum') : $request->user();
        $isAdmin = $request->hasSession() && $request->session()->has('impersonating_admin_id');
        if (! $user || $isAdmin || ! Closing::isClosedUser($user)) {
            return $next($request);
        }
        if (! $isApi) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $isApi || $request->expectsJson()
            ? response()->json(['success' => false, 'message' => self::MESSAGE], 403)
            : redirect()->away(config('website.url') === '' ? url('/login') : config('website.url').'/sign-in');
    }
}
