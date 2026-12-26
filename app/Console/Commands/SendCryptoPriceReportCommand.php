<?php

namespace App\Console\Commands;

use App\Services\Crypto\CryptoPriceReportService;
use Illuminate\Console\Command;
use Throwable;

class SendCryptoPriceReportCommand extends Command
{
    protected $signature = 'crypto:send-price-report';

    protected $description = 'Ambil harga BTC, HYPE, ASTER, kirim laporan WhatsApp, lalu perbarui snapshot JSON';

    public function handle(CryptoPriceReportService $service): int
    {
        try {
            $result = $service->run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($result['status'] === 'send_failed') {
            $this->error($result['message']);

            return self::FAILURE;
        }

        if ($result['status'] === 'skipped_weekend') {
            $this->comment($result['message']);

            return self::SUCCESS;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
