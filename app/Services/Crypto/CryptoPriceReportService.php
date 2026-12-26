<?php

namespace App\Services\Crypto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CryptoPriceReportService
{
    public function __construct(
        private CryptoPriceSnapshotStore $store,
        private CryptoPriceSampleStore $samples,
        private CoinGeckoPriceClient $prices,
        private WhatsAppNotifier $whatsApp,
        private CryptoSendWindow $window,
        private string $vsCurrency,
        private int $intervalMinutes,
        private string $timezone
    ) {
    }

    /**
     * @return array{status: string, message: string}
     */
    public function run(): array
    {
        $previous = $this->store->read();

        if ($this->window->shouldSkipWeekend() && $previous !== null) {
            $this->samples->pruneOlderThanMinutes();

            $message = 'Hari Sabtu/Minggu. Laporan WhatsApp tidak dikirim.';
            Log::info($message);

            return [
                'status' => 'skipped_weekend',
                'message' => $message,
            ];
        }

        try {
            $latest = $this->prices->fetchLatest();
        } catch (Throwable $exception) {
            Log::error('Pengambilan harga CoinGecko gagal.', [
                'error' => $exception->getMessage(),
            ]);

            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }

        $this->samples->append($latest);

        if ($previous === null) {
            $this->store->write($latest);
            $this->samples->keepOnlyLatest();

            $message = 'Snapshot awal harga BTC, HYPE, dan ASTER disimpan. Laporan perubahan '.$this->intervalMinutes.' menit tidak dikirim.';
            Log::info($message, ['snapshot' => $latest]);

            return [
                'status' => 'initialized',
                'message' => $message,
            ];
        }

        $ranges = $this->samples->highLow($previous, $latest);
        $report = $this->buildReport($previous, $latest, $ranges);
        $sent = $this->whatsApp->sendToAll($report);

        if (! $sent) {
            $message = 'Pengiriman WhatsApp gagal ke salah satu nomor. Snapshot sebelumnya tidak ditimpa.';
            Log::warning($message);

            return [
                'status' => 'send_failed',
                'message' => $message,
            ];
        }

        $this->store->write($latest);
        $this->samples->keepOnlyLatest();

        $message = 'Laporan harga terkirim ke seluruh penerima. Snapshot JSON diperbarui.';
        Log::info($message, ['snapshot' => $latest]);

        return [
            'status' => 'updated',
            'message' => $message,
        ];
    }

    /**
     * @param  array<string, array{price: float, timestamp: string}>  $previous
     * @param  array<string, array{price: float, timestamp: string}>  $latest
     * @param  array<string, array{high: float, low: float}>  $ranges
     */
    private function buildReport(array $previous, array $latest, array $ranges): string
    {
        $currency = strtoupper($this->vsCurrency);
        $lines = [
            'Laporan Harga Crypto ('.$this->intervalMinutes.' menit)',
            'Waktu: '.now()->timezone($this->timezone)->format('Y-m-d H:i:s'),
            '',
        ];

        foreach ($latest as $symbol => $current) {
            $oldPrice = $previous[$symbol]['price'];
            $newPrice = $current['price'];
            $change = (($newPrice - $oldPrice) / $oldPrice) * 100;
            $sign = $change > 0 ? '+' : '';

            $lines[] = $symbol;
            $lines[] = 'Harga sekarang: '.$this->formatPrice($newPrice).' '.$currency;
            $lines[] = 'Harga sebelumnya: '.$this->formatPrice($oldPrice).' '.$currency;
            $lines[] = 'Tertinggi '.$this->intervalMinutes.' menit: '.$this->formatPrice($ranges[$symbol]['high']).' '.$currency;
            $lines[] = 'Terendah '.$this->intervalMinutes.' menit: '.$this->formatPrice($ranges[$symbol]['low']).' '.$currency;
            $lines[] = 'Perubahan: '.$sign.number_format($change, 2, '.', '').'%';
            $lines[] = 'Snapshot sebelumnya: '.$this->formatTimestamp($previous[$symbol]['timestamp']);
            $lines[] = '';
        }

        return rtrim(implode(PHP_EOL, $lines));
    }

    private function formatPrice(float $price): string
    {
        $decimals = $price >= 1 ? 2 : 6;

        return number_format($price, $decimals, '.', ',');
    }

    private function formatTimestamp(string $timestamp): string
    {
        return Carbon::parse($timestamp)
            ->timezone($this->timezone)
            ->format('Y-m-d H:i:s');
    }
}
