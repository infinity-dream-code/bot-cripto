<?php

namespace App\Providers;

use App\Services\Crypto\CoinGeckoPriceClient;
use App\Services\Crypto\CryptoPriceCollectorService;
use App\Services\Crypto\CryptoPriceReportService;
use App\Services\Crypto\CryptoPriceSampleStore;
use App\Services\Crypto\CryptoPriceSnapshotStore;
use App\Services\Crypto\CryptoSendWindow;
use App\Services\Crypto\WhatsAppNotifier;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CryptoPriceSnapshotStore::class, function () {
            return new CryptoPriceSnapshotStore(
                (string) config('crypto.snapshot_path'),
                array_keys(config('crypto.coins'))
            );
        });

        $this->app->bind(CryptoPriceSampleStore::class, function () {
            return new CryptoPriceSampleStore(
                (string) config('crypto.samples_path'),
                array_keys(config('crypto.coins')),
                (int) config('crypto.interval_minutes')
            );
        });

        $this->app->bind(CryptoSendWindow::class, function () {
            return new CryptoSendWindow(
                (string) config('crypto.timezone'),
                config('crypto.weekend_send_exceptions', [])
            );
        });

        $this->app->bind(CoinGeckoPriceClient::class, function () {
            return new CoinGeckoPriceClient(
                (string) config('crypto.coingecko_url'),
                config('crypto.coins'),
                (string) config('crypto.vs_currency')
            );
        });

        $this->app->bind(WhatsAppNotifier::class, function () {
            return new WhatsAppNotifier(
                (string) config('crypto.whatsapp.driver'),
                config('crypto.whatsapp.recipients'),
                config('crypto.whatsapp.api_url'),
                config('crypto.whatsapp.api_token'),
                (int) config('crypto.whatsapp.timeout')
            );
        });

        $this->app->bind(CryptoPriceCollectorService::class, function ($app) {
            return new CryptoPriceCollectorService(
                $app->make(CoinGeckoPriceClient::class),
                $app->make(CryptoPriceSampleStore::class),
                $app->make(CryptoSendWindow::class)
            );
        });

        $this->app->bind(CryptoPriceReportService::class, function ($app) {
            return new CryptoPriceReportService(
                $app->make(CryptoPriceSnapshotStore::class),
                $app->make(CryptoPriceSampleStore::class),
                $app->make(CoinGeckoPriceClient::class),
                $app->make(WhatsAppNotifier::class),
                $app->make(CryptoSendWindow::class),
                (string) config('crypto.vs_currency'),
                (int) config('crypto.interval_minutes'),
                (string) config('crypto.timezone')
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
