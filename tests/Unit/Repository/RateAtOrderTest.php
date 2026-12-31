<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Repository;

use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\PdoRateHistoryQueryRepository;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

/**
 * Of two values of one second, findRateAt() answers the one written last. MariaDB reads them in that order by
 * itself, so no test on it can tell whether the query asks for it. MySQL does not: with a plan that sorts the
 * rows it answers the first one written. The query has to say it.
 */
final class RateAtOrderTest extends TestCase
{
    public function testTheQueryBreaksATieOfOneSecondByTheOrderOfWriting(): void
    {
        $prepared = '';
        $pdo      = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(function (string $sql) use (&$prepared): PDOStatement {
            $prepared = $sql;
            $statement = $this->createStub(PDOStatement::class);
            $statement->method('fetch')->willReturn(false);

            return $statement;
        });

        (new PdoRateHistoryQueryRepository($pdo))->findRateAt('USD', 'EGP', '2026-03-10 12:00:00', null);

        self::assertStringContainsString('ORDER BY `recorded_at` DESC, `id` DESC', $prepared);
    }
}
