<?php

$recipients = array_values(array_filter(array_map(
    static function (string $recipient): string {
        return preg_replace('/\D+/', '', $recipient) ?? '';
    },
    explode(',', (string) env('WHATSAPP_RECIPIENTS', ''))
)));

return [
    'snapshot_path' => storage_path('app/crypto_prices.json'),

    'samples_path' => storage_path('app/crypto_price_samples.json'),

    'sample_interval_minutes' => 5,

    'vs_currency' => env('CRYPTO_VS_CURRENCY', 'usd'),

    'interval_minutes' => 40,

    'timezone' => env('CRYPTO_TIMEZONE', 'Asia/Jakarta'),

    'weekend_send_exceptions' => [
        '2026-12-26',
        '2026-12-27',
    ],

    'coins' => [
        'BTC' => 'bitcoin',
        'HYPE' => 'hyperliquid',
        'ASTER' => 'aster-2',
    ],

    'coingecko_url' => env('COINGECKO_API_URL', 'https://api.coingecko.com/api/v3/simple/price'),

    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'log'),
        'recipients' => $recipients,
        'api_url' => env('WHATSAPP_API_URL', 'https://api.fonnte.com/send'),
        'api_token' => env('WHATSAPP_API_TOKEN'),
        'timeout' => 20,
    ],
];
