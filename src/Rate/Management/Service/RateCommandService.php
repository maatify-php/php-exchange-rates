<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Service;

use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Repository\RateCommandRepositoryInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;

final class RateCommandService
{
    public function __construct(
        private readonly RateCommandRepositoryInterface $commandRepo,
        private readonly ClockInterface                 $clock,
    ) {}

    public function create(CreateRateCommand $command): int
    {
        $this->refuseAMomentToCome($command->recordedAt);

        return $this->commandRepo->create($command);
    }

    /** A value with a moment older than the latest one of the rate is only added to its history. */
    public function updateRate(UpdateRateCommand $command): RateUpdateResultEnum
    {
        $this->refuseAMomentToCome($command->recordedAt);

        return $this->commandRepo->updateRate($command) ?? throw ExchangeRatesNotFoundException::withId($command->id);
    }

    public function updateStatus(int $id, bool $isActive): void
    {
        if (! $this->commandRepo->updateStatus($id, $isActive)) {
            throw ExchangeRatesNotFoundException::withId($id);
        }
    }

    public function updateDisplayOrder(int $id, int $displayOrder): void
    {
        $this->commandRepo->updateDisplayOrder($id, $displayOrder);
    }

    public function softDelete(int $id): void
    {
        if (! $this->commandRepo->softDelete($id)) {
            throw ExchangeRatesNotFoundException::withId($id);
        }
    }

    /**
     * A deleted rate comes back inactive and last. One that is not deleted stays as it is. A rate of a deleted
     * provider is refused either way.
     */
    public function restore(int $id): void
    {
        if (! $this->commandRepo->restore($id)) {
            throw ExchangeRatesNotFoundException::withId($id);
        }
    }

    /** A value recorded in the future would stay the latest one until that moment. */
    private function refuseAMomentToCome(?string $recordedAt): void
    {
        if ($recordedAt !== null && $recordedAt > $this->clock->now()->format('Y-m-d H:i:s')) {
            throw ExchangeRatesInvalidArgumentException::momentInTheFuture('recorded_at', $recordedAt);
        }
    }
}
