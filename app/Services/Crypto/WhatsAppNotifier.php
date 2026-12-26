<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppNotifier
{
    /**
     * @param  list<string>  $recipients
     */
    public function __construct(
        private string $driver,
        private array $recipients,
        private ?string $apiUrl,
        private ?string $apiToken,
        private int $timeout
    ) {
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return $this->recipients;
    }

    public function sendToAll(string $message): bool
    {
        if ($this->recipients === []) {
            Log::error('Tidak ada nomor penerima WhatsApp yang dikonfigurasi.');

            return false;
        }

        $allSucceeded = true;

        foreach ($this->recipients as $recipient) {
            if (! $this->send($recipient, $message)) {
                $allSucceeded = false;
            }
        }

        return $allSucceeded;
    }

    private function send(string $recipient, string $message): bool
    {
        if ($this->driver === 'log') {
            Log::info('WhatsApp laporan harga (driver log).', [
                'recipient' => $recipient,
                'message' => $message,
            ]);

            return true;
        }

        if ($this->driver !== 'http') {
            Log::error('Driver WhatsApp tidak dikenali.', ['driver' => $this->driver]);

            return false;
        }

        if (! $this->apiUrl || ! $this->apiToken) {
            Log::error('Konfigurasi API WhatsApp belum lengkap.');

            return false;
        }

        $response = Http::timeout($this->timeout)
            ->withHeaders([
                'Authorization' => $this->apiToken,
            ])
            ->asForm()
            ->post($this->apiUrl, [
                'target' => $recipient,
                'message' => $message,
                'countryCode' => '0',
            ]);

        if (! $response->successful()) {
            Log::error('Pengiriman WhatsApp gagal.', [
                'recipient' => $recipient,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        }

        $payload = $response->json();

        if (is_array($payload) && array_key_exists('status', $payload) && $payload['status'] === false) {
            Log::error('API WhatsApp menolak pengiriman.', [
                'recipient' => $recipient,
                'body' => $payload,
            ]);

            return false;
        }

        Log::info('WhatsApp terkirim.', [
            'recipient' => $recipient,
            'fonnte_target' => is_array($payload) ? ($payload['target'] ?? null) : null,
            'detail' => is_array($payload) ? ($payload['detail'] ?? null) : null,
        ]);

        return true;
    }
}
