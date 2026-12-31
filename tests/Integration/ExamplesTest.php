<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Composer\Autoload\ClassLoader;
use Maatify\ExchangeRates\Tests\Integration\Support\IntegrationDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every example of `examples/` runs as written, on an empty database, and prints what its comments say. */
final class ExamplesTest extends TestCase
{
    private const EXAMPLES = __DIR__ . '/../../examples';

    /** @return array<string, array{string, list<string>}> */
    public static function examples(): array
    {
        return [
            'first rate'       => ['01-first-rate.php', ['48.7560000000', '492.44']],
            'manage rates'     => ['02-manage-rates.php', [
                'history_only',
                '49.0000000000',
                '46.0000000000',
                '47.0000000000',
                'ExchangeRates: the rate from USD to EGP of provider [ECB] is deleted. Bring it back with restoreRate() first.',
                '49.0000000000',
            ]],
            'own transaction'  => ['03-your-own-transaction.php', [
                'ExchangeRates: provider [NOPE] does not exist. Add it with ExchangeRatesManager::addProvider() first.',
                '48.7560000000',
            ]],
            'detailed services' => ['04-services-for-an-admin-screen.php', ['2', '48.0000000000', 'EGP 48.0000000000', 'SAR 3.7500000000', '48.0000000000', '47.0000000000']],
        ];
    }

    public function testEveryExampleIsRun(): void
    {
        $files = glob(self::EXAMPLES . '/[0-9]*.php');
        self::assertIsArray($files);

        self::assertEqualsCanonicalizing(array_column(self::examples(), 0), array_map(basename(...), $files));
    }

    /** @param list<string> $lines */
    #[DataProvider('examples')]
    public function testAnExampleRuns(string $file, array $lines): void
    {
        $database = IntegrationDatabase::create();
        try {
            [$status, $output] = $this->execute(self::EXAMPLES . '/' . $file, $database);
        } finally {
            $database->drop();
        }

        self::assertSame(0, $status, $output);
        self::assertSame(implode("\n", $lines) . "\n", $output);
    }

    /** @return array{int, string} the exit code and what was printed, the errors of PHP included */
    private function execute(string $file, IntegrationDatabase $database): array
    {
        $loader = (new \ReflectionClass(ClassLoader::class))->getFileName();
        self::assertNotFalse($loader);

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stdout', $file],
            [1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
            null,
            [
                'EXCHANGE_RATES_AUTOLOAD' => dirname($loader, 2) . '/autoload.php',
                'EXCHANGE_RATES_DSN'      => $database->dsn(),
                'EXCHANGE_RATES_USER'     => (string) getenv('EXCHANGE_RATES_INTEGRATION_DB_USER'),
                'EXCHANGE_RATES_PASSWORD' => (string) getenv('EXCHANGE_RATES_INTEGRATION_DB_PASSWORD'),
            ] + getenv(),
        );
        self::assertIsResource($process);
        /** @var array<int, resource> $pipes */
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [proc_close($process), $output];
    }
}
