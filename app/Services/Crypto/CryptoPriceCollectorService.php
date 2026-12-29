<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CryptoPriceCollectorService
{
    public function __construct(
        private CoinGeckoPriceClient $prices,
        private CryptoPriceSampleStore $samples
    ) {
    }

    /**
     * @return array{status: string, message: string}
     */
    public function run(): array
    {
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
