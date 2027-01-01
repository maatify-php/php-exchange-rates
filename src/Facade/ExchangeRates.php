<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Facade;

use DateTimeImmutable;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Consumer\Service\ConsumerRateQueryService;
use Maatify\ExchangeRates\Repository\Pdo\Identities;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use RoundingMode;

/**
 * Reads rates and converts amounts (ER-DEC-007, ER-DEC-008). It writes nothing, and works inside a transaction
 * too.
 *
 * Only a rate that is enabled and not deleted, of a provider that is enabled and not deleted, is read. With no
 * provider given, the first of them in the order of the providers answers. A value from one currency to another
 * is not computed from the opposite pair.
 */
final readonly class ExchangeRates
{
    private function __construct(
        private ConsumerRateQueryService $current,
        private PdoConsumerRateQueryRepository $queries,
        private Identities $identities,
        private ClockInterface $clock,
    ) {}

    /**
     * @param PDO                 $pdo   a MySQL or MariaDB connection that throws its errors and keeps the column names and NULLs of PDO
     * @param ClockInterface|null $clock the time of your application, whose zone moments are read in; UTC when none is given
     *
     * @throws ExchangeRatesInvalidArgumentException for any other connection
     */
    public static function fromPdo(PDO $pdo, ?ClockInterface $clock = null): self
    {
        Connection::check($pdo);
        $queries = new PdoConsumerRateQueryRepository($pdo);

        return new self(new ConsumerRateQueryService($queries), $queries, new Identities($pdo), Connection::clock($clock));
    }

    /**
     * @return numeric-string|null the rate, or null when there is none to read
     *
     * @throws ExchangeRatesInvalidArgumentException
     * @throws ExchangeRatesNotFoundException        the provider does not exist
     */
    public function currentRate(string $from, string $to, ?string $provider = null): ?string
    {
        [$from, $to] = self::pair($from, $to);
        $providerId  = $this->providerId($provider);

        $rate = $this->current->currentRate($from, $to, $providerId);

        return is_numeric($rate) ? $rate : null;
    }

    /**
     * The rate at a moment: of the first provider that answers current reads and had a value by then, its latest one.
     *
     * @return numeric-string|null the rate, or null when no such provider had one
     *
     * @throws ExchangeRatesInvalidArgumentException
     * @throws ExchangeRatesNotFoundException        the provider does not exist
     */
    public function rateAt(string $from, string $to, DateTimeImmutable $at, ?string $provider = null): ?string
    {
        [$from, $to] = self::pair($from, $to);
        $moment      = $at->setTimezone($this->clock->getTimezone())->format('Y-m-d H:i:s');
        InputRules::moment('at', $moment);

        return $this->queries->findRateAt($from, $to, $moment, $this->providerId($provider));
    }

    /**
     * The amount in the other currency, rounded to $scale decimal places. The product is exact before it is rounded.
     *
     * @param string $amount digits, with decimal places if needed
     * @param int    $scale  decimal places of the result, 0 to ConsumerRateQueryService::MAX_SCALE
     *
     * @return string a decimal string
     *
     * @throws ExchangeRatesInvalidArgumentException
     * @throws ExchangeRatesNotFoundException        there is no rate, or the provider does not exist
     * @throws ExchangeRatesConflictException        a rate exists, but it or its provider is disabled
     */
    public function convert(
        string $amount,
        string $from,
        string $to,
        ?string $provider = null,
        int $scale = 2,
        RoundingMode $rounding = RoundingMode::HalfAwayFromZero,
    ): string {
        InputRules::amount($amount);
        if ($scale < 0 || $scale > ConsumerRateQueryService::MAX_SCALE) {
            throw ExchangeRatesInvalidArgumentException::invalidScale($scale, ConsumerRateQueryService::MAX_SCALE);
        }
        [$from, $to] = self::pair($from, $to);

        if ($from === $to) {
            return bcround($amount, $scale, $rounding);
        }

        // One read, so what the answer says about the rate was true at one moment.
        $found = $this->queries->findPairRate($from, $to, $this->providerId($provider))
            ?? throw ExchangeRatesNotFoundException::noRate($from, $to);
        if (! $found['isUsable']) {
            throw ExchangeRatesConflictException::rateIsDisabled($from, $to);
        }
        $rate = $found['rate'];

        $point    = strpos($amount, '.');
        $decimals = $point === false ? 0 : strlen($amount) - $point - 1;

        // A rate has 10 decimal places, so this scale holds the whole product.
        return bcround(bcmul($amount, $rate, $decimals + 10), $scale, $rounding);
    }

    /** @return array{string, string} */
    private static function pair(string $from, string $to): array
    {
        return [InputRules::currency('from', $from), InputRules::currency('to', $to)];
    }

    private function providerId(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }
        $code = InputRules::providerCode($code);

        return $this->identities->providerId($code) ?? throw ExchangeRatesNotFoundException::providerByCode($code);
    }
}
