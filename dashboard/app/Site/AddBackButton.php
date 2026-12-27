<?php

namespace App\Site;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Puts "Back" before the title of every page of the admin area. Like "Edit website" in the menu (AddMenuItem.php)
   it is added to the finished page, so the files of the dashboard stay as they are. Where it goes:
   public/assets/site/back.js */
class AddBackButton
{
    private const PLACE = '~<div class="section-header">~';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // The dashboard is the first page: there is nothing behind it
        $hasButton = $request->is('admin/*') && ! $request->is('admin/dashboard')
            && $request->user()?->role === 'admin' && AddMenuItem::isPage($response);
        if (! $hasButton) {
            return $response;
        }

        $view = $response->original ?? null;
        $button = view('site.back')->render();
        $response->setContent(preg_replace_callback(self::PLACE, fn ($place) => $place[0].$button, $response->getContent(), 1));
        $response->original = $view; // the tests and other code read the view from here

        return $response;
    }
}
