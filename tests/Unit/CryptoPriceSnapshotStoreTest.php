<?php

namespace Tests\Unit;

use App\Services\Crypto\CryptoPriceSnapshotStore;
use Tests\TestCase;

class CryptoPriceSnapshotStoreTest extends TestCase
{
    private string $path;

    private CryptoPriceSnapshotStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('app/testing_crypto_prices_'.uniqid('', true).'.json');
        $this->store = new CryptoPriceSnapshotStore($this->path, ['BTC', 'HYPE', 'ASTER']);
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    public function test_missing_file_returns_null(): void
    {
        $this->assertNull($this->store->read());
    }

    public function test_invalid_json_returns_null(): void
    {
        file_put_contents($this->path, '{invalid');

        $this->assertNull($this->store->read());
    }

    public function test_incomplete_snapshot_returns_null(): void
    {
        file_put_contents($this->path, json_encode([
            'BTC' => ['price' => 100, 'timestamp' => now()->toIso8601String()],
        ]));

        $this->assertNull($this->store->read());
    }

    public function test_write_keeps_only_latest_snapshot_per_coin(): void
    {
        $first = $this->snapshot(100, 2, 0.5, '2026-12-26T10:00:00+00:00');
        $second = $this->snapshot(110, 2.2, 0.4, '2026-12-26T10:35:00+00:00');

        $this->store->write($first);
        $this->store->write($second);

        $stored = json_decode((string) file_get_contents($this->path), true);

        $this->assertSame(['BTC', 'HYPE', 'ASTER'], array_keys($stored));
        $this->assertEquals(110.0, $stored['BTC']['price']);
        $this->assertEquals(2.2, $stored['HYPE']['price']);
        $this->assertEquals(0.4, $stored['ASTER']['price']);
        $this->assertSame('2026-12-26T10:35:00+00:00', $stored['BTC']['timestamp']);
        $this->assertArrayNotHasKey('history', $stored);
        $this->assertEquals($second, $this->store->read());
    }

    /**
     * @return array<string, array{price: float, timestamp: string}>
     */
    private function snapshot(float $btc, float $hype, float $aster, string $timestamp): array
    {
        return [
            'BTC' => ['price' => $btc, 'timestamp' => $timestamp],
            'HYPE' => ['price' => $hype, 'timestamp' => $timestamp],
            'ASTER' => ['price' => $aster, 'timestamp' => $timestamp],
        ];
    }
}
