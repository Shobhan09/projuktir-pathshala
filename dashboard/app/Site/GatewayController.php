<?php

namespace App\Site;

use App\Http\Controllers\Admin\PaymentGatewayController;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/* "Save" in Settings > Payment Gateways. EPS has a form of its own (AddEpsForm.php), the others the one of EduEx */
class GatewayController extends PaymentGatewayController
{
    public function update(Request $request, string $identifier): RedirectResponse
    {
        return $identifier === 'eps' ? $this->updateEps($request) : parent::update($request, $identifier);
    }

    private function updateEps(Request $request): RedirectResponse
    {
        $modes = array_keys(EpsSettings::MODES);
        $form = $request->validate([
            'is_enabled' => 'nullable|boolean',
            'mode' => ['required', Rule::in($modes)],
            'eps' => 'array:'.implode(',', $modes),
            'eps.*' => 'array:'.implode(',', array_keys(EpsSettings::FIELDS)),
            'eps.*.*' => 'nullable|string|max:500',
            'testers' => 'nullable|string|max:2000',
            'check' => ['nullable', Rule::in($modes)],
        ]);
        $testers = preg_split('/[\s,;]+/', mb_strtolower($form['testers'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($testers as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['testers' => "\"$email\" is not an email address."]);
            }
        }

        $before = EpsSettings::get();
        $accounts = $before['accounts'];
        foreach ($modes as $mode) {
            foreach (EpsSettings::FIELDS as $name => [, $isSecret]) {
                $value = trim($form['eps'][$mode][$name] ?? '');
                // The page never shows a saved secret. An empty field keeps it
                if ($value !== '' || ! $isSecret) {
                    $accounts[$mode][$name] = $value;
                }
            }
        }
        $isOn = (bool) ($form['is_enabled'] ?? false);
        if ($isOn && ! EpsSettings::isComplete($accounts[$form['mode']])) {
            throw ValidationException::withMessages(['mode' => 'Please fill in all five fields of '.EpsSettings::MODES[$form['mode']].' first.']);
        }

        EpsSettings::save($isOn, $form['mode'], array_values(array_unique($testers)), $accounts);
        if ([$before['isOn'], $before['mode']] !== [$isOn, $form['mode']]) {
            Log::info('EPS is '.($isOn ? $form['mode'] : 'off').' now, changed by the admin '.$request->user()->id);
        }
        isset($form['check'])
            ? $this->check($form['check'])
            : ToastMagic::success($isOn ? 'Saved. The website uses EPS '.EpsSettings::MODES[$form['mode']].' now.' : 'Saved. EPS is off on the website.');

        return redirect()->route('admin.settings.gateways.index')->withFragment('eps-form');
    }

    /* Signs in at EPS. No payment is made */
    private function check(string $mode): void
    {
        $name = EpsSettings::MODES[$mode];
        if (! EpsSettings::isComplete(EpsSettings::get()['accounts'][$mode])) {
            ToastMagic::error("Saved. $name still has empty fields.");

            return;
        }
        try {
            app(EpsPayments::class)->use($mode)->getToken();
            ToastMagic::success("Saved. EPS accepts the username, password and hash key of $name.");
        } catch (Throwable $error) {
            Log::warning("EPS did not accept the $mode account: ".$error->getMessage());
            ToastMagic::error("Saved, but EPS did not accept $name. Please check the username, password and hash key.");
        }
    }
}
