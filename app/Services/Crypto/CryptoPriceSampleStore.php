<?php

namespace App\Services\Crypto;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CryptoPriceSampleStore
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
        array $coins,
        private int $retainMinutes
    ) {
        $this->coins = array_values($coins);
    }

    /**
     * @param  array<string, array{price: float|int|string, timestamp: string}>  $snapshot
     */
    public function append(array $snapshot): void
    {
        $samples = $this->read();
        $samples[] = $this->normalizeSample($snapshot);
        $this->write($this->prune($samples, now()->subMinutes($this->retainMinutes)));
    }

    /**
     * @return list<array{timestamp: string, BTC: float, HYPE: float, ASTER: float}>
     */
    public function since(Carbon $from): array
    {
        return array_values(array_filter(
            $this->read(),
            static fn (array $sample): bool => Carbon::parse($sample['timestamp'])->gte($from)
        ));
    }

    public function pruneOlderThanMinutes(?int $minutes = null): void
    {
        $minutes ??= $this->retainMinutes;
        $this->write($this->prune($this->read(), now()->subMinutes($minutes)));
    }

    public function keepOnlyLatest(): void
    {
        $samples = $this->read();

        if ($samples === []) {
            $this->write([]);

            return;
        }

        $this->write([end($samples)]);
    }

    /**
     * @param  array<string, array{price: float, timestamp: string}>  $previous
     * @param  array<string, array{price: float, timestamp: string}>  $latest
     * @return array<string, array{high: float, low: float}>
     */
    public function highLow(array $previous, array $latest): array
    {
        $from = null;

        foreach ($previous as $entry) {
            $timestamp = Carbon::parse($entry['timestamp']);
            $from = $from === null || $timestamp->lt($from) ? $timestamp : $from;
        }

        $from ??= now()->subMinutes($this->retainMinutes);
        $samples = $this->since($from);
        $result = [];

        foreach ($this->coins as $symbol) {
            $prices = [
                (float) $previous[$symbol]['price'],
                (float) $latest[$symbol]['price'],
            ];

            foreach ($samples as $sample) {
                if (isset($sample[$symbol])) {
                    $prices[] = (float) $sample[$symbol];
                }
            }

            $result[$symbol] = [
                'high' => max($prices),
                'low' => min($prices),
            ];
        }

        return $result;
    }

    /**
     * @return list<array{timestamp: string, BTC: float, HYPE: float, ASTER: float}>
     */
    public function read(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $handle = @fopen($this->path, 'rb');

        if ($handle === false) {
            return [];
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                return [];
            }

            $raw = stream_get_contents($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        if ($raw === false || trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            Log::warning('File sampel harga JSON tidak valid.');

            return [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $samples = [];

        foreach ($decoded as $row) {
            if (! is_array($row) || ! isset($row['timestamp'])) {
                continue;
            }

            try {
                $sample = ['timestamp' => Carbon::parse((string) $row['timestamp'])->toIso8601String()];
            } catch (Throwable) {
                continue;
            }

            $valid = true;

            foreach ($this->coins as $symbol) {
                if (! isset($row[$symbol]) || ! is_numeric($row[$symbol]) || (float) $row[$symbol] <= 0) {
                    $valid = false;
                    break;
                }

                $sample[$symbol] = (float) $row[$symbol];
            }

            if ($valid) {
                $samples[] = $sample;
            }
        }

        return $samples;
    }

    /**
     * @param  list<array<string, float|string>>  $samples
     */
    private function write(array $samples): void
    {
        $json = json_encode(array_values($samples), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('Gagal menyusun JSON sampel harga.');
        }

        $directory = dirname($this->path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori sampel harga tidak dapat dibuat.');
        }

        $handle = fopen($this->path, 'c+b');

        if ($handle === false) {
            throw new RuntimeException('File sampel harga tidak dapat dibuka untuk ditulis.');
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('File sampel harga tidak dapat dikunci untuk ditulis.');
            }

            if (! ftruncate($handle, 0) || rewind($handle) === false) {
                throw new RuntimeException('File sampel harga tidak dapat dikosongkan.');
            }

            $written = fwrite($handle, $json.PHP_EOL);

            if ($written === false || $written < strlen($json)) {
                throw new RuntimeException('Gagal menulis sampel harga ke file JSON.');
            }

            fflush($handle);
        } catch (Throwable $exception) {
            flock($handle, LOCK_UN);
            fclose($handle);

            throw $exception;
        }

        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * @param  list<array<string, float|string>>  $samples
     * @return list<array<string, float|string>>
     */
    private function prune(array $samples, Carbon $from): array
    {
        return array_values(array_filter(
            $samples,
            static fn (array $sample): bool => Carbon::parse((string) $sample['timestamp'])->gte($from)
        ));
    }

    /**
     * @param  array<string, array{price: float|int|string, timestamp: string}>  $snapshot
     * @return array{timestamp: string, BTC: float, HYPE: float, ASTER: float}
     */
    private function normalizeSample(array $snapshot): array
    {
        $timestamp = null;
        $sample = [];

        foreach ($this->coins as $symbol) {
            if (! isset($snapshot[$symbol]['price'], $snapshot[$symbol]['timestamp'])) {
                throw new RuntimeException("Sampel {$symbol} tidak lengkap.");
            }

            $sample[$symbol] = (float) $snapshot[$symbol]['price'];
            $timestamp ??= (string) $snapshot[$symbol]['timestamp'];
        }

        $sample['timestamp'] = Carbon::parse((string) $timestamp)->toIso8601String();

        return $sample;
    }
}
