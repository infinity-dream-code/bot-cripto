<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendCryptoPriceReportCommandTest extends TestCase
{
    private string $path;

    private string $samplesPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('app/testing_crypto_report_'.uniqid('', true).'.json');
        $this->samplesPath = storage_path('app/testing_crypto_samples_'.uniqid('', true).'.json');

        config([
            'crypto.snapshot_path' => $this->path,
            'crypto.samples_path' => $this->samplesPath,
            'crypto.timezone' => 'Asia/Jakarta',
            'crypto.interval_minutes' => 40,
            'crypto.weekend_send_exceptions' => ['2026-12-26', '2026-12-27'],
            'crypto.whatsapp.driver' => 'http',
            'crypto.whatsapp.recipients' => ['628111111111', '628222222222'],
            'crypto.whatsapp.api_url' => 'https://whatsapp.test/send',
            'crypto.whatsapp.api_token' => 'test-token',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if (is_file($this->path)) {
            unlink($this->path);
        }

        if (is_file($this->samplesPath)) {
            unlink($this->samplesPath);
        }

        parent::tearDown();
    }

    public function test_first_run_creates_snapshot_without_sending_whatsapp(): void
    {
        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(100, 2, 0.5), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Snapshot awal')
            ->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertFileExists($this->path);

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(100.0, $stored['BTC']['price']);
        $this->assertEquals(2.0, $stored['HYPE']['price']);
        $this->assertEquals(0.5, $stored['ASTER']['price']);
    }

    public function test_invalid_snapshot_is_treated_as_initial_run(): void
    {
        file_put_contents($this->path, 'rusak');

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(101, 2.1, 0.51), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Snapshot awal')
            ->assertSuccessful();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'whatsapp.test'));

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(101.0, $stored['BTC']['price']);
    }

    public function test_successful_whatsapp_overwrites_snapshot(): void
    {
        $this->writeSnapshot(100, 2, 0.5, '2026-12-26T10:00:00+00:00');

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(110, 1.8, 0.55), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Snapshot JSON diperbarui')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'whatsapp.test')
                && str_contains((string) $request['message'], '+10.00%')
                && str_contains((string) $request['message'], '40 menit')
                && str_contains((string) $request['message'], 'Tertinggi 40 menit: 110.00 USD')
                && str_contains((string) $request['message'], 'Terendah 40 menit: 100.00 USD')
                && (string) $request['countryCode'] === '0';
        });

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(110.0, $stored['BTC']['price']);
        $this->assertEquals(1.8, $stored['HYPE']['price']);
        $this->assertEquals(0.55, $stored['ASTER']['price']);
        $this->assertCount(3, $stored);

        $samples = json_decode((string) file_get_contents($this->samplesPath), true);
        $this->assertCount(1, $samples);
    }

    public function test_failed_whatsapp_does_not_overwrite_snapshot(): void
    {
        $this->writeSnapshot(100, 2, 0.5, '2026-12-26T10:00:00+00:00');

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(120, 3, 0.9), 200),
            'whatsapp.test/*' => Http::sequence()
                ->push(['status' => true], 200)
                ->push(['status' => false], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Snapshot sebelumnya tidak ditimpa')
            ->assertFailed();

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(100.0, $stored['BTC']['price']);
        $this->assertEquals(2.0, $stored['HYPE']['price']);
        $this->assertEquals(0.5, $stored['ASTER']['price']);
        $this->assertSame('2026-12-26T10:00:00+00:00', $stored['BTC']['timestamp']);
        $this->assertFileExists($this->samplesPath);
        $this->assertGreaterThan(0, count(json_decode((string) file_get_contents($this->samplesPath), true)));
    }

    public function test_report_uses_sample_high_and_low_then_deletes_old_samples(): void
    {
        $this->writeSnapshot(100, 2, 0.5, '2026-12-25T09:20:00+07:00');
        file_put_contents($this->samplesPath, json_encode([
            ['timestamp' => '2026-12-25T09:20:00+07:00', 'BTC' => 100, 'HYPE' => 2, 'ASTER' => 0.5],
            ['timestamp' => '2026-12-25T09:30:00+07:00', 'BTC' => 130, 'HYPE' => 2.4, 'ASTER' => 0.61],
            ['timestamp' => '2026-12-25T09:40:00+07:00', 'BTC' => 90, 'HYPE' => 1.7, 'ASTER' => 0.42],
        ], JSON_PRETTY_PRINT));

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(110, 1.8, 0.55), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Snapshot JSON diperbarui')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'whatsapp.test')) {
                return false;
            }

            $message = (string) $request['message'];

            return str_contains($message, 'Tertinggi 40 menit: 130.00 USD')
                && str_contains($message, 'Terendah 40 menit: 90.00 USD');
        });

        $samples = json_decode((string) file_get_contents($this->samplesPath), true);
        $this->assertCount(1, $samples);
        $this->assertEquals(110.0, $samples[0]['BTC']);
    }

    public function test_this_weekend_still_sends_whatsapp(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 10:00:00', 'Asia/Jakarta'));
        $this->writeSnapshot(100, 2, 0.5, '2026-12-25T10:00:00+07:00');

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(110, 1.8, 0.55), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Snapshot JSON diperbarui')
            ->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'whatsapp.test'));

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(110.0, $stored['BTC']['price']);
    }

    public function test_next_saturday_does_not_send_whatsapp_or_overwrite_snapshot(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-02 10:00:00', 'Asia/Jakarta'));
        $this->writeSnapshot(100, 2, 0.5, '2027-01-01T10:00:00+07:00');

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(130, 3, 0.8), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Hari Sabtu/Minggu')
            ->assertSuccessful();

        Http::assertNothingSent();

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(100.0, $stored['BTC']['price']);
        $this->assertSame('2027-01-01T10:00:00+07:00', $stored['BTC']['timestamp']);
    }

    public function test_next_sunday_does_not_send_whatsapp_or_overwrite_snapshot(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-03 10:00:00', 'Asia/Jakarta'));
        $this->writeSnapshot(100, 2, 0.5, '2027-01-01T10:00:00+07:00');

        Http::fake([
            'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(130, 3, 0.8), 200),
            'whatsapp.test/*' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('crypto:send-price-report')
            ->expectsOutputToContain('Hari Sabtu/Minggu')
            ->assertSuccessful();

        Http::assertNothingSent();

        $stored = json_decode((string) file_get_contents($this->path), true);
        $this->assertEquals(100.0, $stored['BTC']['price']);
    }

    /**
     * @return array<string, array<string, float|int>>
     */
    private function coinGeckoPayload(float $btc, float $hype, float $aster): array
    {
        $updatedAt = now()->timestamp;

        return [
            'bitcoin' => ['usd' => $btc, 'last_updated_at' => $updatedAt],
            'hyperliquid' => ['usd' => $hype, 'last_updated_at' => $updatedAt],
            'aster-2' => ['usd' => $aster, 'last_updated_at' => $updatedAt],
        ];
    }

    private function writeSnapshot(float $btc, float $hype, float $aster, string $timestamp): void
    {
        file_put_contents($this->path, json_encode([
            'BTC' => ['price' => $btc, 'timestamp' => $timestamp],
            'HYPE' => ['price' => $hype, 'timestamp' => $timestamp],
            'ASTER' => ['price' => $aster, 'timestamp' => $timestamp],
        ], JSON_PRETTY_PRINT));
    }
}
