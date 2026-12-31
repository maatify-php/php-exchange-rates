<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Support;

use Maatify\ExchangeRates\Facade\ExchangeRatesManager;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderCommandRepository;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderCommandService;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateCommandRepository;
use Maatify\ExchangeRates\Rate\Management\Service\RateCommandService;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\RateHistoryWriter;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Builds the writing side of the package on one connection, for the tests and for the processes they start. */
final readonly class CommandServices
{
    public function __construct(private PDO $pdo, private ClockInterface $clock) {}

    public function manager(): ExchangeRatesManager
    {
        return ExchangeRatesManager::fromPdo($this->pdo, $this->clock);
    }

    public function providers(): ProviderCommandService
    {
        return new ProviderCommandService($this->providerRepository());
    }

    public function rates(): RateCommandService
    {
        return new RateCommandService($this->rateRepository(), $this->clock);
    }

    public function providerRepository(): PdoProviderCommandRepository
    {
        return new PdoProviderCommandRepository($this->pdo, $this->clock);
    }

    public function rateRepository(): PdoRateCommandRepository
    {
        return new PdoRateCommandRepository($this->pdo, new RateHistoryWriter($this->pdo, $this->clock), $this->clock);
    }
}
