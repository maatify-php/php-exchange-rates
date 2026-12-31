<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\SharedCommon\Contracts\ClockInterface;

/** A clock that stays on one moment until the test moves it. */
final class FixedClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(string $now)
    {
        $this->moveTo($now);
    }

    public function moveTo(string $now): void
    {
        $this->now = new DateTimeImmutable($now, $this->getTimezone());
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function getTimezone(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }
}
