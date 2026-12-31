<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Repository;

use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderQueryRepository;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateQueryRepository;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\PdoRateHistoryQueryRepository;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** On a connection that does not throw, a failed count is still an error and never a total of zero. */
final class UnreadableCountTest extends TestCase
{
    /** @return array<string, array{\Closure(PDO): mixed}> */
    public static function lists(): array
    {
        return [
            'providers'         => [static fn(PDO $pdo) => (new PdoProviderQueryRepository($pdo))->list(1, 10, null, [])],
            'rates'             => [static fn(PDO $pdo) => (new PdoRateQueryRepository($pdo))->list(1, 10, null, [])],
            'history'           => [static fn(PDO $pdo) => (new PdoRateHistoryQueryRepository($pdo))->list(1, 10, null, [])],
            'history of a rate' => [static fn(PDO $pdo) => (new PdoRateHistoryQueryRepository($pdo))->listByRateId(1, 1, 10)],
            'history of a pair' => [static fn(PDO $pdo) => (new PdoRateHistoryQueryRepository($pdo))->listByPair('USD', 'EGP', 1, 10, null)],
        ];
    }

    /** @param \Closure(PDO): mixed $list */
    #[DataProvider('lists')]
    public function testAFailedCountIsReported(\Closure $list): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $this->expectException(PaginationExecutionException::class);

        $list($pdo);
    }
}
