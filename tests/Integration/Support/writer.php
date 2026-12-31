<?php

declare(strict_types=1);

// Started by WriterProcess: writer.php <autoloader> <database> <isolation level> <current time>

/** @var array{string, string, string, string, string} $argv */
require $argv[1];

Maatify\ExchangeRates\Tests\Integration\Support\WriterProcess::serve($argv[2], $argv[3], $argv[4]);
