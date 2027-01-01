<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

/**
 * A verification that could not start: wrong arguments, or a state of the repository or the output directory in
 * which its result would mean nothing.
 */
final class VerificationRefused extends \RuntimeException {}
