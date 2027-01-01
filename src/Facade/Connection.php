<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Facade;

use DateTimeZone;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\SharedCommon\Infrastructure\SystemClock;
use PDO;

/**
 * What a facade asks of the connection before it builds its parts, and the clock it uses when none is given.
 * Each repository asks for more, in {@see \Maatify\ExchangeRates\Repository\Pdo\UsableConnection}.
 *
 * @internal
 */
final class Connection
{
    private function __construct() {}

    /** @throws ExchangeRatesInvalidArgumentException */
    public static function check(PDO $pdo): void
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver !== 'mysql') {
            throw ExchangeRatesInvalidArgumentException::connectionNotMySql(is_string($driver) ? $driver : '');
        }
        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw ExchangeRatesInvalidArgumentException::connectionNotThrowing();
        }
    }

    /** UTC, so a script and a site in different zones save the same time, and no hour comes twice. */
    public static function clock(?ClockInterface $clock): ClockInterface
    {
        return $clock ?? new SystemClock(new DateTimeZone('UTC'));
    }
}
