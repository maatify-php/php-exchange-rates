<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Script;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real scripts/integration-suite.sh with a stand-in for PHPUnit and for
 * the search for leftover databases. Both write their name down and answer what
 * the test tells them, so the order of the steps and the exit code are visible.
 * A script that does not end in time is ended, and the failure shows what it wrote.
 */
final class IntegrationSuiteScriptTest extends TestCase
{
    private const LEFTOVER = 'exchange_rates_it_left';
    /** For one case. All cases together have to stay below the 300 seconds Composer gives a command. */
    private const SECONDS = 30.0;
    /** The most a script may write to one file. */
    private const KILOBYTES = 64;

    private string $vendor;

    protected function setUp(): void
    {
        $this->vendor = sys_get_temp_dir() . '/exchange-rates-script-' . bin2hex(random_bytes(6));
        mkdir($this->vendor . '/bin', 0o700, true);

        file_put_contents($this->vendor . '/bin/phpunit', <<<'PHP'
            #!/usr/bin/env php
            <?php
            $log = dirname(__DIR__) . '/steps';
            file_put_contents($log, "round\n", FILE_APPEND);
            exit((int) explode(',', getenv('FAKE_ROUNDS'))[substr_count(file_get_contents($log), 'round') - 1]);
            PHP);
        chmod($this->vendor . '/bin/phpunit', 0o700);

        file_put_contents($this->vendor . '/autoload.php', <<<'PHP'
            <?php
            namespace Maatify\ExchangeRates\Tests\Integration\Support;
            final class IntegrationDatabase
            {
                public static function leftovers(): array
                {
                    file_put_contents(__DIR__ . '/steps', "check\n", FILE_APPEND);
                    $answers = explode(',', getenv('FAKE_CHECKS'));

                    return array_filter([$answers[substr_count(file_get_contents(__DIR__ . '/steps'), 'check') - 1]]);
                }
            }
            PHP);
    }

    protected function tearDown(): void
    {
        foreach (['/bin/phpunit', '/autoload.php', '/steps', '/output', '/errors', '/other', '/alive'] as $file) {
            if (is_file($this->vendor . $file)) {
                unlink($this->vendor . $file);
            }
        }
        rmdir($this->vendor . '/bin');
        rmdir($this->vendor);
    }

    /** @return array<string, array{string, string, int, list<string>, bool}> */
    public static function runs(): array
    {
        $left = self::LEFTOVER;

        return [
            'everything passes'                    => ['0,0', ',,', 0, ['check', 'round', 'check', 'round', 'check'], false],
            'the first round fails'                => ['17', ',', 17, ['check', 'round', 'check'], false],
            'the second round fails'               => ['0,17', ',,', 17, ['check', 'round', 'check', 'round', 'check'], false],
            'a round fails and leaves a database'  => ['17', ',' . $left, 17, ['check', 'round', 'check'], true],
            'a round passes and leaves a database' => ['0', ',' . $left, 1, ['check', 'round', 'check'], true],
            'a database was there before'          => ['0', $left, 1, ['check'], true],
        ];
    }

    /**
     * @param string       $rounds exit code of each PHPUnit round
     * @param string       $checks leftover database found by each check, or nothing
     * @param list<string> $steps
     */
    #[DataProvider('runs')]
    public function testEveryRoundIsFollowedByTheCheckAndKeepsItsExitCode(
        string $rounds,
        string $checks,
        int $exitCode,
        array $steps,
        bool $named,
    ): void {
        [$actual, $errors, $wrote] = $this->runScript(
            dirname(__DIR__, 3) . '/scripts/integration-suite.sh',
            ['EXCHANGE_RATES_VENDOR_DIR' => $this->vendor, 'FAKE_ROUNDS' => $rounds, 'FAKE_CHECKS' => $checks],
            self::SECONDS,
        );

        self::assertFileExists($this->vendor . '/steps', 'The script ended before its first step. ' . $wrote);
        self::assertSame($steps, file($this->vendor . '/steps', FILE_IGNORE_NEW_LINES), $wrote);
        self::assertSame($exitCode, $actual, $wrote);
        self::assertSame($named ? 'Test databases left behind: ' . self::LEFTOVER . PHP_EOL : '', $errors, $wrote);
    }

    public function testAScriptThatDoesNotEndIsEndedAndShown(): void
    {
        try {
            $this->runScript($this->scriptThatStartsAnother('wait'), [], 5.0);
        } catch (AssertionFailedError $failure) {
            self::assertSame(
                "The script did not end within 5.0 seconds. Output \"no server yet\n\", errors \"still waiting\n\".",
                $failure->getMessage(),
            );
            $this->assertNothingIsLeftRunning();

            return;
        }

        self::fail('The script was not reported.');
    }

    public function testWhatAScriptLeavesRunningIsEndedWithIt(): void
    {
        [$exitCode] = $this->runScript($this->scriptThatStartsAnother('until [ -s "$ALIVE" ]; do sleep 0.01; done; exit 3'), [], self::SECONDS);

        self::assertSame(3, $exitCode);
        $this->assertNothingIsLeftRunning();
    }

    public function testAScriptThatNeverStopsWritingIsEnded(): void
    {
        file_put_contents($this->vendor . '/other', 'yes');
        [$exitCode] = $this->runScript($this->vendor . '/other', [], 5.0);

        self::assertNotSame(0, $exitCode);
        self::assertLessThanOrEqual(self::KILOBYTES * 1024, filesize($this->vendor . '/output'));
    }

    /** A script that ignores a request to end, starts a process that keeps adding to the file "alive", then does $next. */
    private function scriptThatStartsAnother(string $next): string
    {
        file_put_contents($this->vendor . '/other', <<<BASH
            trap '' HUP INT TERM
            ALIVE="\$(dirname "\$0")/alive"
            echo 'no server yet'
            echo 'still waiting' >&2
            while echo >> "\$ALIVE"; do sleep 0.02; done &
            {$next}
            BASH);

        return $this->vendor . '/other';
    }

    private function assertNothingIsLeftRunning(): void
    {
        $before = (string) file_get_contents($this->vendor . '/alive');
        usleep(300_000);

        self::assertNotSame('', $before);
        self::assertSame($before, file_get_contents($this->vendor . '/alive'), 'What the script started is still running.');
    }

    /**
     * @param array<string, string> $environment
     *
     * @return array{int, string, string} the exit code, the errors, and all that was written, for a failure message
     */
    private function runScript(string $script, array $environment, float $seconds): array
    {
        // "set -m" gives the script a process group of its own. This bash ends that whole group after the script,
        // when the time is over, and on Ctrl-C. The file limit ends a script that never stops writing.
        $process = proc_open(
            ['bash', '-c', <<<'BASH'
                trap 'kill -9 -- "-$!"' EXIT
                trap 'exit 1' HUP INT TERM
                set -m
                ulimit -f "$4"
                bash "$1" > "$2" 2> "$3" &
                wait "$!"
                BASH, 'bash', $script, $this->vendor . '/output', $this->vendor . '/errors', (string) self::KILOBYTES],
            [['null'], ['null'], ['null']],
            $pipes,
            null,
            $environment + getenv(),
        );
        self::assertIsResource($process);

        $deadline = microtime(true) + $seconds;
        do {
            $late = microtime(true) >= $deadline; // before the look: a script that has ended by then is not late
            usleep(5_000);
            $status = proc_get_status($process);
        } while ($status['running'] && ! $late);
        if ($status['running']) {
            proc_terminate($process);
        }
        proc_close($process);

        $errors = $this->written('/errors');
        $wrote  = sprintf('Output "%s", errors "%s".', $this->written('/output'), $errors);
        if ($status['running']) {
            self::fail(sprintf('The script did not end within %.1f seconds. %s', $seconds, $wrote));
        }

        return [$status['exitcode'], $errors, $wrote];
    }

    private function written(string $file): string
    {
        return (string) file_get_contents($this->vendor . $file, length: self::KILOBYTES * 1024);
    }
}
