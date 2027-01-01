<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

/**
 * Marker interface for all exceptions of the package.
 *
 * Every exception of the package implements this interface, so callers
 * can catch the whole family with a single catch block:
 *
 *   } catch (ExchangeRatesExceptionInterface $e) { ... }
 */
interface ExchangeRatesExceptionInterface extends \Throwable {}
