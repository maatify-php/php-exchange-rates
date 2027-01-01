<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Service;

use DateTimeImmutable;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderCommandRepository;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderCommandService;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateCommandRepository;
use Maatify\ExchangeRates\Rate\Management\Service\RateCommandService;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\RateHistoryWriter;
use Maatify\ExchangeRates\Repository\Pdo\Identities;
use Maatify\ExchangeRates\Repository\Pdo\WriteTransactionInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/**
 * The writes both writing facades offer, by codes and pairs instead of ids, inside the transaction that is open.
 * Each one is its own savepoint. The work is done by the command services; this class finds the rows they need and
 * turns their answers into ones that name the code and the pair.
 *
 * @internal
 */
final readonly class CodeWriteService
{
    private ProviderCommandService $providers;
    private RateCommandService $rates;
    private Identities $identities;

    public function __construct(PDO $pdo, private ClockInterface $clock, private WriteTransactionInterface $transaction)
    {
        $this->providers  = new ProviderCommandService(new PdoProviderCommandRepository($pdo, $clock, $transaction));
        $this->rates      = new RateCommandService(
            new PdoRateCommandRepository($pdo, new RateHistoryWriter($pdo, $clock), $clock, $transaction),
            $clock,
        );
        $this->identities = new Identities($pdo);
    }

    /** The command is built first, so bad input is refused before any lock is taken. */
    public function addProvider(CreateProviderCommand $command): void
    {
        $this->transaction->assertCanWrite();

        $this->transaction->run(function () use ($command): void {
            try {
                $this->providers->create($command);
            } catch (ExchangeRatesCodeAlreadyExistsException $e) {
                if ($this->identities->lockProvider($command->code)['isDeleted'] ?? false) {
                    throw ExchangeRatesCodeAlreadyExistsException::ofDeletedProvider($command->code, $e);
                }
                throw $e;
            }
        });
    }

    public function setProviderActive(string $code, bool $isActive): void
    {
        $this->transaction->assertCanWrite();
        $code = InputRules::providerCode($code);

        $this->transaction->run(function () use ($code, $isActive): void {
            $this->providers->updateStatus($this->usableProvider($code)['id'], $isActive);
        });
    }

    public function deleteProvider(string $code): void
    {
        $this->transaction->assertCanWrite();
        $code = InputRules::providerCode($code);

        $this->transaction->run(function () use ($code): void {
            $provider = $this->provider($code);
            if (! $provider['isDeleted']) {
                $this->providers->softDelete($provider['id']);
            }
        });
    }

    /** @param string $code as InputRules::providerCode() gives it */
    public function restoreProvider(string $code): void
    {
        $this->transaction->assertCanWrite();

        // The lock on the order before the row, as every write that changes the order takes them.
        $this->transaction->holdOrder(fn() => $this->transaction->run(function () use ($code): void {
            $this->providers->restore($this->provider($code)['id']);
        }));
    }

    public function setRate(string $code, string $from, string $to, string $rate, ?DateTimeImmutable $recordedAt): RateUpdateResultEnum
    {
        $this->transaction->assertCanWrite();
        [$code, $from, $to] = self::names($code, $from, $to);
        if ($from === $to) {
            throw ExchangeRatesInvalidArgumentException::sameCurrencyPair();
        }
        InputRules::rate($rate);
        $moment = $recordedAt?->setTimezone($this->clock->getTimezone())->format('Y-m-d H:i:s');

        return $this->transaction->run(function () use ($code, $from, $to, $rate, $moment): RateUpdateResultEnum {
            $provider = $this->usableProvider($code);
            $rateId   = $this->identities->rateId($provider['id'], $from, $to, latest: false);
            $refusal  = null;
            if ($rateId === null && $provider['isActive']) {
                try {
                    $this->rates->create(new CreateRateCommand($provider['id'], $from, $to, $rate, $moment));

                    return RateUpdateResultEnum::CurrentChanged;
                } catch (ExchangeRatesCodeAlreadyExistsException $e) {
                    $refusal = $e;
                }
            }
            // A plain read does not see a rate added after the transaction first read, so it is read again with a lock
            // before the pair is taken to be new: a disabled provider keeps saving the values of the rates it has.
            $rateId ??= $this->identities->rateId($provider['id'], $from, $to, latest: true)
                ?? throw $refusal ?? ExchangeRatesConflictException::providerCodeIsDisabled($code);

            try {
                return $this->rates->updateRate(new UpdateRateCommand($rateId, $rate, $moment, confirmsUnchanged: true));
            } catch (ExchangeRatesNotFoundException) {
                // The row is there, so it is deleted.
                throw ExchangeRatesConflictException::rateOfCodeIsDeleted($code, $from, $to);
            }
        });
    }

    public function setRateActive(string $code, string $from, string $to, bool $isActive): void
    {
        $this->changeRate($code, $from, $to, function (int $rateId, string $code, string $from, string $to) use ($isActive): void {
            try {
                $this->rates->updateStatus($rateId, $isActive);
            } catch (ExchangeRatesNotFoundException) {
                throw ExchangeRatesConflictException::rateOfCodeIsDeleted($code, $from, $to);
            }
        });
    }

    public function deleteRate(string $code, string $from, string $to): void
    {
        $this->changeRate($code, $from, $to, function (int $rateId): void {
            try {
                $this->rates->softDelete($rateId);
            } catch (ExchangeRatesNotFoundException) {
                // Deleted already, which is what was asked.
            }
        });
    }

    public function restoreRate(string $code, string $from, string $to): void
    {
        $this->changeRate($code, $from, $to, function (int $rateId, string $code, string $from, string $to, bool $providerIsDeleted): void {
            if ($providerIsDeleted) {
                throw ExchangeRatesConflictException::providerCodeIsDeleted($code);
            }
            $this->rates->restore($rateId);
        });
    }

    /**
     * Locks the provider, finds its rate and gives both to the change.
     *
     * @param callable(int, string, string, string, bool): void $change the rate id, the names as stored and whether
     *                                                                  the provider is deleted
     */
    private function changeRate(string $code, string $from, string $to, callable $change): void
    {
        $this->transaction->assertCanWrite();
        [$code, $from, $to] = self::names($code, $from, $to);

        $this->transaction->run(function () use ($code, $from, $to, $change): void {
            $provider = $this->provider($code);
            $rateId   = $this->identities->rateId($provider['id'], $from, $to, latest: true)
                ?? throw ExchangeRatesNotFoundException::rateOfProvider($code, $from, $to);

            $change($rateId, $code, $from, $to, $provider['isDeleted']);
        });
    }

    /** @return array{id: int, isDeleted: bool, isActive: bool} */
    private function provider(string $code): array
    {
        return $this->identities->lockProvider($code) ?? throw ExchangeRatesNotFoundException::providerByCode($code);
    }

    /** @return array{id: int, isDeleted: bool, isActive: bool} a provider that is not deleted */
    private function usableProvider(string $code): array
    {
        $provider = $this->provider($code);
        if ($provider['isDeleted']) {
            throw ExchangeRatesConflictException::providerCodeIsDeleted($code);
        }

        return $provider;
    }

    /** @return array{string, string, string} the codes as they are stored */
    private static function names(string $code, string $from, string $to): array
    {
        return [
            InputRules::providerCode($code),
            InputRules::currency('base_currency_code', $from),
            InputRules::currency('target_currency_code', $to),
        ];
    }
}
