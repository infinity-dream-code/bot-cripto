<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class CoinGeckoPriceClient
{
    /**
     * @param  array<string, string>  $coins
     */
    public function __construct(
        private string $url,
        private array $coins,
        private string $vsCurrency
    ) {
    }

    /**
     * @return array<string, array{price: float, timestamp: string}>
     */
    public function fetchLatest(): array
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'User-Agent' => 'bot-crypto/1.0',
            ])
            ->get($this->url, [
                'ids' => implode(',', array_values($this->coins)),
                'vs_currencies' => $this->vsCurrency,
                'include_last_updated_at' => 'true',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal mengambil harga dari CoinGecko. HTTP '.$response->status());
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('Respons CoinGecko tidak valid.');
        }

        $snapshot = [];
        $fallbackTimestamp = now()->toIso8601String();

        foreach ($this->coins as $symbol => $coinId) {
            $coin = $payload[$coinId] ?? null;
            $price = is_array($coin) ? ($coin[$this->vsCurrency] ?? null) : null;

            if (! is_numeric($price) || (float) $price <= 0) {
                throw new RuntimeException("Harga {$symbol} dari CoinGecko tidak tersedia.");
            }

            $updatedAt = is_array($coin) ? ($coin['last_updated_at'] ?? null) : null;
            $timestamp = is_numeric($updatedAt)
                ? now()->setTimestamp((int) $updatedAt)->toIso8601String()
                : $fallbackTimestamp;

            $snapshot[$symbol] = [
                'price' => (float) $price,
                'timestamp' => $timestamp,
            ];
        }

        return $snapshot;
    }
}
