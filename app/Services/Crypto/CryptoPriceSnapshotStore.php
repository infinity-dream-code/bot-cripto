<?php

namespace App\Services\Crypto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CryptoPriceSnapshotStore
{
    /**
     * @var list<string>
     */
    private array $coins;

    /**
     * @param  list<string>  $coins
     */
    public function __construct(
        private string $path,
        array $coins
    ) {
        $this->coins = array_values($coins);
    }

    /**
     * @return array<string, array{price: float, timestamp: string}>|null
     */
    public function read(): ?array
    {
        if (! is_file($this->path)) {
            return null;
        }

        $handle = @fopen($this->path, 'rb');

        if ($handle === false) {
            Log::warning('Snapshot harga tidak dapat dibuka.', ['path' => $this->path]);

            return null;
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                Log::warning('Snapshot harga tidak dapat dikunci untuk dibaca.', ['path' => $this->path]);

                return null;
            }

            $raw = stream_get_contents($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        if ($raw === false) {
            return null;
        }

        return $this->parse($raw);
    }

    /**
     * @param  array<string, array{price: float|int|string, timestamp: string}>  $snapshot
     */
    public function write(array $snapshot): void
    {
        $payload = $this->normalize($snapshot);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('Gagal menyusun JSON snapshot harga.');
        }

        $directory = dirname($this->path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori snapshot harga tidak dapat dibuat.');
        }

        $temporaryPath = $this->path.'.'.getmypid().'.tmp';

        if (file_put_contents($temporaryPath, $json.PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menulis file sementara snapshot harga.');
        }

        $handle = fopen($this->path, 'c+b');

        if ($handle === false) {
            @unlink($temporaryPath);

            throw new RuntimeException('File snapshot harga tidak dapat dibuka untuk ditulis.');
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('File snapshot harga tidak dapat dikunci untuk ditulis.');
            }

            if (! ftruncate($handle, 0) || rewind($handle) === false) {
                throw new RuntimeException('File snapshot harga tidak dapat dikosongkan.');
            }

            $written = fwrite($handle, $json.PHP_EOL);

            if ($written === false || $written < strlen($json)) {
                throw new RuntimeException('Gagal menulis snapshot harga ke file JSON.');
            }

            fflush($handle);
        } catch (Throwable $exception) {
            flock($handle, LOCK_UN);
            fclose($handle);
            @unlink($temporaryPath);

            throw $exception;
        }

        flock($handle, LOCK_UN);
        fclose($handle);
        @unlink($temporaryPath);
    }

    /**
     * @return array<string, array{price: float, timestamp: string}>|null
     */
    private function parse(string $raw): ?array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            Log::warning('Snapshot harga JSON tidak valid.');

            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        $snapshot = [];

        foreach ($this->coins as $symbol) {
            $entry = $decoded[$symbol] ?? null;

            if (! is_array($entry) || ! isset($entry['price'], $entry['timestamp'])) {
                return null;
            }

            if (! is_numeric($entry['price']) || (float) $entry['price'] <= 0) {
                return null;
            }

            if (! is_string($entry['timestamp']) || trim($entry['timestamp']) === '') {
                return null;
            }

            try {
                Carbon::parse($entry['timestamp']);
            } catch (Throwable) {
                return null;
            }

            $snapshot[$symbol] = [
                'price' => (float) $entry['price'],
                'timestamp' => $entry['timestamp'],
            ];
        }

        return $snapshot;
    }

    /**
     * @param  array<string, array{price: float|int|string, timestamp: string}>  $snapshot
     * @return array<string, array{price: float, timestamp: string}>
     */
    private function normalize(array $snapshot): array
    {
        $normalized = [];

        foreach ($this->coins as $symbol) {
            if (! isset($snapshot[$symbol]['price'], $snapshot[$symbol]['timestamp'])) {
                throw new RuntimeException("Snapshot {$symbol} tidak lengkap.");
            }

            $normalized[$symbol] = [
                'price' => (float) $snapshot[$symbol]['price'],
                'timestamp' => (string) $snapshot[$symbol]['timestamp'],
            ];
        }

        return $normalized;
    }
}
