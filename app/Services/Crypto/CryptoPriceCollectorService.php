<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CryptoPriceCollectorService
{
    public function __construct(
        private CoinGeckoPriceClient $prices,
        private CryptoPriceSampleStore $samples,
        private CryptoSendWindow $window
    ) {
    }

    /**
     * @return array{status: string, message: string}
     */
    public function run(): array
    {
        if ($this->window->shouldSkipWeekend()) {
            $this->samples->pruneOlderThanMinutes();

            $message = 'Hari Sabtu/Minggu. Pengambilan sampel harga dilewati.';
            Log::info($message);

            return [
                'status' => 'skipped_weekend',
                'message' => $message,
            ];
        }

        try {
            $latest = $this->prices->fetchLatest();
        } catch (Throwable $exception) {
            Log::error('Pengambilan sampel harga CoinGecko gagal.', [
                'error' => $exception->getMessage(),
            ]);

            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }

        $this->samples->append($latest);

        $message = 'Sampel harga BTC, HYPE, dan ASTER disimpan. Data lama sudah dibersihkan.';
        Log::info($message);

        return [
            'status' => 'collected',
            'message' => $message,
        ];
    }
}
