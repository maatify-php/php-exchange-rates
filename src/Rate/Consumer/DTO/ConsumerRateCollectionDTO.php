<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Consumer\DTO;

/** @implements \IteratorAggregate<int, ConsumerRateDTO> */
final readonly class ConsumerRateCollectionDTO implements \IteratorAggregate, \JsonSerializable
{
    /** @var list<ConsumerRateDTO> */
    private array $items;

    /** @param list<ConsumerRateDTO> $items */
    public function __construct(array $items)
    {
        $this->items = $items;
    }

    /** @return \ArrayIterator<int, ConsumerRateDTO> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    /**
     * @return list<ConsumerRateDTO>
     */
    public function jsonSerialize(): array
    {
        return $this->items;
    }
}
