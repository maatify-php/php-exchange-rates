<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Support;

use Composer\Autoload\ClassLoader;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Support\FixedClock;
use PDO;
use RuntimeException;

/**
 * A second PHP process that writes with the real services on a connection of its own, so two
 * writes of one test really run at the same time.
 *
 * A write is `[service, method, ...arguments]`, for example `['rates', 'softDelete', 7]`. The service `manager` is
 * ExchangeRatesManager.
 */
final class WriterProcess
{
    /** Long enough for a slow machine. A process that needs longer is stuck. */
    public const int PATIENCE_SECONDS = 30;

    /**
     * @param resource                       $process
     * @param array{0: resource, 1: resource} $pipes
     */
    private function __construct(private $process, private readonly array $pipes, public readonly int $connectionId) {}

    public static function start(string $database, string $isolation, string $now): self
    {
        $loader = (new \ReflectionClass(ClassLoader::class))->getFileName();
        if ($loader === false) {
            throw new RuntimeException('The Composer autoloader was not found.');
        }

        $pipes   = [];
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/writer.php', dirname($loader, 2) . '/autoload.php', $database, $isolation, $now],
            [['pipe', 'r'], ['pipe', 'w'], STDERR],
            $pipes,
        );
        /** @var array<int, resource> $pipes */
        if ($process === false || ! isset($pipes[0], $pipes[1])) {
            throw new RuntimeException('The second process did not start.');
        }

        return new self($process, [$pipes[0], $pipes[1]], (int) self::readLine($pipes[1]));
    }

    /** @param list<non-empty-list<string|int|bool|null>> $writes */
    public function begin(array $writes): void
    {
        fwrite($this->pipes[0], json_encode($writes, JSON_THROW_ON_ERROR) . "\n");
    }

    public function hasAnswered(): bool
    {
        $read = [$this->pipes[1]];
        $none = null;

        return stream_select($read, $none, $none, 0) === 1;
    }

    /** @return list<string> 'done' for each write, or the short name of its exception and the message */
    public function answers(): array
    {
        $answers = json_decode(self::readLine($this->pipes[1]), true, 4, JSON_THROW_ON_ERROR);
        if (! is_array($answers)) {
            throw new RuntimeException('The second process gave no answers.');
        }

        return array_values(array_filter($answers, is_string(...)));
    }

    public function stop(): void
    {
        fclose($this->pipes[0]);
        fclose($this->pipes[1]);
        proc_terminate($this->process);
        proc_close($this->process);
    }

    /** What the second process does: it says who it is, then runs every list of writes it is given. */
    public static function serve(string $database, string $isolation, string $now): void
    {
        $pdo = IntegrationDatabase::existing($database)->connect();
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $isolation);
        $services = new CommandServices($pdo, new FixedClock($now));

        $connection = $pdo->query('SELECT CONNECTION_ID()');
        $id         = $connection === false ? null : $connection->fetchColumn();
        echo is_scalar($id) ? $id : '', "\n";

        while (($line = fgets(STDIN)) !== false) {
            /** @var list<non-empty-list<string|int|bool|null>> $writes */
            $writes = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
            echo json_encode(array_map(static fn(array $write): string => self::answerOf($services, $write), $writes), JSON_THROW_ON_ERROR), "\n";
        }
    }

    /** @param non-empty-list<string|int|bool|null> $write */
    public static function answerOf(CommandServices $services, array $write): string
    {
        try {
            self::perform($services, $write);

            return 'done';
        } catch (\Throwable $e) {
            return (new \ReflectionClass($e))->getShortName() . ': ' . $e->getMessage();
        }
    }

    /** @param non-empty-list<string|int|bool|null> $write */
    public static function perform(CommandServices $services, array $write): void
    {
        [$service, $method] = [$write[0], $write[1] ?? ''];
        $arguments          = array_slice($write, 2);
        $command            = [
            'providers.create' => CreateProviderCommand::class,
            'providers.update' => UpdateProviderCommand::class,
            'rates.create'     => CreateRateCommand::class,
            'rates.updateRate' => UpdateRateCommand::class,
        ][$service . '.' . $method] ?? null;

        $target = [match ($service) {
            'manager'   => $services->manager(),
            'providers' => $services->providers(),
            default     => $services->rates(),
        }, $method];
        if (! is_callable($target)) {
            throw new RuntimeException('There is no write ' . $service . '.' . $method . '.');
        }
        $target(...($command === null ? $arguments : [(new \ReflectionClass($command))->newInstanceArgs($arguments)]));
    }

    /** @param resource $pipe */
    private static function readLine($pipe): string
    {
        $read = [$pipe];
        $none = null;
        $line = stream_select($read, $none, $none, self::PATIENCE_SECONDS) === 1 ? fgets($pipe) : false;
        if ($line === false) {
            throw new RuntimeException('The second process stopped, or did not answer in time.');
        }

        return rtrim($line, "\n");
    }
}
