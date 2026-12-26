<?php

namespace Tests\Unit;

use App\Services\Crypto\CryptoPriceSampleStore;
use Carbon\Carbon;
use Tests\TestCase;

class CryptoPriceSampleStoreTest extends TestCase
{
    private string $path;

    private CryptoPriceSampleStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'UTC'));
        $this->path = storage_path('app/testing_crypto_sample_store_'.uniqid('', true).'.json');
        $this->store = new CryptoPriceSampleStore($this->path, ['BTC', 'HYPE', 'ASTER'], 40);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if (is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    public function test_append_prunes_samples_older_than_forty_minutes(): void
    {
        $this->store->append($this->snapshot(100, 2, 0.5, '2026-12-25T09:10:00+00:00'));
        $this->store->append($this->snapshot(110, 2.1, 0.51, '2026-12-25T09:30:00+00:00'));
        $this->store->append($this->snapshot(120, 2.2, 0.52, '2026-12-25T10:00:00+00:00'));

        $samples = $this->store->read();

        $this->assertCount(2, $samples);
        $this->assertEquals(110.0, $samples[0]['BTC']);
        $this->assertEquals(120.0, $samples[1]['BTC']);
    }

    public function test_keep_only_latest_removes_old_window_data(): void
    {
        $this->store->append($this->snapshot(100, 2, 0.5, '2026-12-25T09:40:00+00:00'));
        $this->store->append($this->snapshot(105, 2.1, 0.55, '2026-12-25T10:00:00+00:00'));
        $this->store->keepOnlyLatest();

        $samples = $this->store->read();

        $this->assertCount(1, $samples);
        $this->assertEquals(105.0, $samples[0]['BTC']);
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
