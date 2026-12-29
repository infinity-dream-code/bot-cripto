<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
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
                && str_contains((string) $request['message'], '2 jam')
                && str_contains((string) $request['message'], 'Tertinggi 2 jam: 110.00 USD')
                && str_contains((string) $request['message'], 'Terendah 2 jam: 100.00 USD')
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
        $this->writeSnapshot(100, 2, 0.5, '2026-12-25T08:00:00+07:00');
        file_put_contents($this->samplesPath, json_encode([
            ['timestamp' => '2026-12-25T08:00:00+07:00', 'BTC' => 100, 'HYPE' => 2, 'ASTER' => 0.5],
            ['timestamp' => '2026-12-25T08:10:00+07:00', 'BTC' => 130, 'HYPE' => 2.4, 'ASTER' => 0.61],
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

            return str_contains($message, 'Tertinggi 2 jam: 130.00 USD')
                && str_contains($message, 'Terendah 2 jam: 90.00 USD');
        });

        $samples = json_decode((string) file_get_contents($this->samplesPath), true);
        $this->assertCount(1, $samples);
        $this->assertEquals(110.0, $samples[0]['BTC']);
    }

    public function test_saturday_and_sunday_collect_samples_and_send_whatsapp(): void
    {
        foreach (['2027-01-02 10:00:00', '2027-01-03 10:00:00'] as $time) {
            Carbon::setTestNow(Carbon::parse($time, 'Asia/Jakarta'));
            $this->writeSnapshot(100, 2, 0.5, now()->subHours(2)->toIso8601String());

            Http::fake([
                'api.coingecko.com/*' => Http::response($this->coinGeckoPayload(110, 1.8, 0.55), 200),
                'whatsapp.test/*' => Http::response(['status' => true], 200),
            ]);

            $this->artisan('crypto:collect-prices')
                ->expectsOutputToContain('Sampel harga')
                ->assertSuccessful();

            $this->artisan('crypto:send-price-report')
                ->expectsOutputToContain('Snapshot JSON diperbarui')
                ->assertSuccessful();

            Http::assertSent(fn ($request) => str_contains($request->url(), 'whatsapp.test'));

            $stored = json_decode((string) file_get_contents($this->path), true);
            $this->assertEquals(110.0, $stored['BTC']['price']);
        }
    }

    public function test_report_is_scheduled_every_two_hours_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'crypto:send-price-report'));

        $this->assertCount(1, $events);

        $event = $events->first();

        foreach (['2027-01-01', '2027-01-02', '2027-01-03'] as $day) {
            foreach (range(0, 23) as $hour) {
                $slot = Carbon::parse($day, 'Asia/Jakarta')->setTime($hour, 0);

                Carbon::setTestNow($slot);
                $this->assertSame($hour % 2 === 0, $event->isDue($this->app));
                $this->assertTrue($event->filtersPass($this->app));

                Carbon::setTestNow($slot->copy()->addMinutes(40));
                $this->assertFalse($event->isDue($this->app));
            }
        }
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
