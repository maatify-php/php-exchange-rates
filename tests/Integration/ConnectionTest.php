<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesInTransaction;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderCommandRepository;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderQueryRepository;
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateCommandRepository;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateQueryRepository;
use Maatify\ExchangeRates\Rate\Management\Service\RateCommandService;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\PdoRateHistoryQueryRepository;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\RateHistoryWriter;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The package reads its rows by column name, takes a NULL in them for "not deleted", and learns of a failed
 * statement from its exception.
 */
final class ConnectionTest extends MariaDbTestCase
{
    /** @return array<string, array{int, int|bool, string}> */
    public static function unusableConnections(): array
    {
        $rewrites = ExchangeRatesInvalidArgumentException::connectionRewritesRows()->getMessage();
        $quiet    = ExchangeRatesInvalidArgumentException::connectionNotThrowing()->getMessage();

        return [
            'column names in capitals'      => [PDO::ATTR_CASE, PDO::CASE_UPPER, $rewrites],
            'a NULL read as an empty text'  => [PDO::ATTR_ORACLE_NULLS, PDO::NULL_TO_STRING, $rewrites],
            'column names with their table' => [PDO::ATTR_FETCH_TABLE_NAMES, true, $rewrites],
            'errors kept silent'            => [PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT, $quiet],
            'errors only warned of'         => [PDO::ATTR_ERRMODE, PDO::ERRMODE_WARNING, $quiet],
        ];
    }

    #[DataProvider('unusableConnections')]
    public function testAConnectionThePackageCannotUseIsRefused(int $attribute, int|bool $value, string $refusal): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48');
        $pdo  = $this->newConnection([$attribute => $value]);

        $uses = [
            'a facade that writes'   => fn() => ExchangeRatesManager::fromPdo($pdo, $this->clock)->setRate('ECB', 'USD', 'EGP', '50'),
            'a service that writes'  => fn() => (new RateCommandService(new PdoRateCommandRepository($pdo, new RateHistoryWriter($pdo, $this->clock), $this->clock), $this->clock))
                ->updateRate(new UpdateRateCommand($rate, '51')),
            'the provider writes'    => fn() => new PdoProviderCommandRepository($pdo, $this->clock),
            'the facade that joins'  => fn() => ExchangeRatesInTransaction::fromPdo($pdo, $this->clock),
            'the facade that reads'  => fn() => ExchangeRates::fromPdo($pdo),
            'the provider reads'     => fn() => new PdoProviderQueryRepository($pdo),
            'the rate reads'         => fn() => new PdoRateQueryRepository($pdo),
            'the history reads'      => fn() => new PdoRateHistoryQueryRepository($pdo),
            'the reads of consumers' => fn() => new PdoConsumerRateQueryRepository($pdo),
        ];

        $refused = [];
        foreach ($uses as $name => $use) {
            try {
                $use();
            } catch (ExchangeRatesInvalidArgumentException $exception) {
                $refused[$name] = $exception->getMessage();
            } catch (\Throwable) {
                // Any other failure is not the refusal asked for.
            }
        }

        $history = $this->pdo->query('SELECT `base_currency_code`, `target_currency_code`, `rate` FROM `maa_er_rate_history`');
        self::assertNotFalse($history);
        self::assertSame([['USD', 'EGP', '48.0000000000']], $history->fetchAll(PDO::FETCH_NUM), 'Nothing is written.');
        self::assertSame(array_fill_keys(array_keys($uses), $refusal), $refused);
    }
}
