<?php

namespace App\Site;

use App\Models\PaymentGatewaySetting;
use App\Services\PaymentGatewayService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/* EPS has two accounts: "sandbox" for tests, without real money, and "live". Both are kept, so the admin changes
   between them with one click in Settings > Payment Gateways. The checkout of the website asks for them here
   (server/src/utils/epsSettings.js).

   They are in the row "eps" of EduEx. Its column "credentials" has { mode, testers, secret }, and "secret" is both
   accounts, encrypted with the APP_KEY: a copy of the database does not give them away. */
class EpsSettings
{
    public const MODES = ['sandbox' => 'Sandbox (test)', 'live' => 'Live (real money)'];

    /* name => [title, is it a secret] */
    public const FIELDS = [
        'merchant_id' => ['Merchant ID', false],
        'store_id' => ['Store ID', false],
        'username' => ['Username', false],
        'password' => ['Password', true],
        'hash_key' => ['Hash Key', true],
    ];

    /** @return array{isOn: bool, mode: string, testers: string[], accounts: array<string, array<string, string>>} */
    public static function get(): array
    {
        $row = PaymentGatewaySetting::where('identifier', 'eps')->first();
        $saved = $row?->credentials ?? [];
        $mode = strtolower((string) ($saved['mode'] ?? '')) === 'live' ? 'live' : 'sandbox';

        return [
            'isOn' => (bool) $row?->is_enabled,
            'mode' => $mode,
            'testers' => $saved['testers'] ?? [],
            // Saved with the form of EduEx: only one account, the one of the mode
            'accounts' => (isset($saved['secret']) ? self::open($saved['secret']) : [$mode => array_intersect_key($saved, self::FIELDS)])
                + ['sandbox' => [], 'live' => []],
        ];
    }

    /** @param array<string, array<string, string>> $accounts */
    public static function save(bool $isOn, string $mode, array $testers, array $accounts): void
    {
        $row = PaymentGatewaySetting::firstOrNew(['identifier' => 'eps'], ['name' => 'EPS (Easy Payment System)', 'type' => 'online']);
        $row->is_enabled = $isOn;
        $row->credentials = array_intersect_key($row->credentials ?? [], ['exchange_rate' => 1])
            + ['mode' => $mode, 'testers' => $testers, 'secret' => Crypt::encryptString(json_encode($accounts))];
        $row->save();
        app(PaymentGatewayService::class)->refreshCache();
    }

    public static function isComplete(array $account): bool
    {
        foreach (self::FIELDS as $name => $field) {
            if (($account[$name] ?? '') === '') {
                return false;
            }
        }

        return true;
    }

    /* For the API of the website */
    public static function forWebsite(): array
    {
        $settings = self::get();
        $settings['accounts'] = array_map(fn (array $account) => self::isComplete($account) ? [
            'merchantId' => $account['merchant_id'],
            'storeId' => $account['store_id'],
            'username' => $account['username'],
            'password' => $account['password'],
            'hashKey' => $account['hash_key'],
        ] : null, $settings['accounts']);

        return $settings;
    }

    private static function open(string $secret): array
    {
        try {
            return json_decode(Crypt::decryptString($secret), true) ?: [];
        } catch (DecryptException) {
            Log::error('The accounts of EPS can not be read: they were saved with another APP_KEY. Please type them again');

            return [];
        }
    }
}
