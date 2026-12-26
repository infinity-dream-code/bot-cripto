<?php

namespace App\Services\Crypto;

class CryptoSendWindow
{
    /**
     * @param  list<string>  $weekendSendExceptions
     */
    public function __construct(
        private string $timezone,
        private array $weekendSendExceptions
    ) {
    }

    public function shouldSkipWeekend(): bool
    {
        $now = now()->timezone($this->timezone);

        if (! $now->isWeekend()) {
            return false;
        }

        return ! in_array($now->toDateString(), $this->weekendSendExceptions, true);
    }
}
