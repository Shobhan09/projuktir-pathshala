<?php

namespace App\Site;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/* Our form for EPS in Settings > Payment Gateways, in the place of the one of EduEx: both accounts, and the switch
   between them. The finished page is changed, as in AddMenuItem.php */
class AddEpsForm
{
    private const FORM = '~<form action="[^"]*/settings/gateways/eps".*?</form>~s';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->route()?->getName() !== 'admin.settings.gateways.index' || ! AddMenuItem::isPage($response)) {
            return $response;
        }

        $view = $response->original ?? null;
        $form = view('site.eps-form', ['settings' => EpsSettings::get()])->render();
        $html = preg_replace_callback(self::FORM, fn () => $form, $response->getContent(), 1, $count);
        if ($count !== 1) {
            Log::warning('The form of EPS has no place on the page any more: app/Site/AddEpsForm.php');
        }
        $response->setContent($html ?? $response->getContent());
        $response->original = $view;

        return $response;
    }
}
