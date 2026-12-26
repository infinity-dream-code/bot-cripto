<?php

namespace App\Console\Commands;

use App\Services\Crypto\CryptoPriceCollectorService;
use Illuminate\Console\Command;
use Throwable;

class CollectCryptoPricesCommand extends Command
{
    protected $signature = 'crypto:collect-prices';

    protected $description = 'Simpan sampel harga BTC, HYPE, ASTER untuk hitung tertinggi/terendah 40 menit';

    public function handle(CryptoPriceCollectorService $service): int
    {
        try {
            $result = $service->run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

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
