<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Source;

use Maatify\ExchangeRates\Exception\ExchangeRatesExceptionInterface;
use Maatify\ExchangeRates\Tests\Support\SourceRules;
use Maatify\Exceptions\Exception\MaatifyException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SourceRulesTest extends TestCase
{
    private const string SOURCE = __DIR__ . '/../../../src';

    public function testTheSourceReadsNoOtherClockAndCreatesNoForeignException(): void
    {
        $violations = [];
        $files      = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $code = file_get_contents($file->getPathname());
            self::assertIsString($code);
            foreach (SourceRules::violations($code) as $violation) {
                $violations[] = $file->getFilename() . ', ' . $violation;
            }
            $files++;
        }

        self::assertGreaterThan(30, $files);
        self::assertSame([], $violations);
    }

    public function testEveryExceptionOfThePackageIsAMaatifyExceptionWithThePackageMarker(): void
    {
        $files = glob(self::SOURCE . '/Exception/*Exception.php');
        self::assertIsArray($files);
        self::assertCount(7, $files);

        foreach ($files as $file) {
            $class = 'Maatify\ExchangeRates\Exception\\' . basename($file, '.php');
            self::assertTrue(is_subclass_of($class, MaatifyException::class), $class);
            self::assertTrue(is_subclass_of($class, ExchangeRatesExceptionInterface::class), $class);
        }
    }

    /** Package Building Standard §4: the suffix of a name says what the type is, and the file is named after it. */
    public function testEveryTypeIsNamedAfterItsKindAndItsFile(): void
    {
        $wrong = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $code = file_get_contents($file->getPathname());
            self::assertIsString($code);
            if (preg_match('/^(?:(?:final|abstract|readonly) )*(class|interface|enum|trait) (\w+)/m', $code, $declared) !== 1) {
                $wrong[] = $file->getFilename() . ' declares no type';
                continue;
            }
            [, $kind, $name] = $declared;
            $suffix = match (true) {
                $kind === 'interface'                      => 'Interface',
                $kind === 'enum'                           => 'Enum',
                basename($file->getPath()) === 'DTO'       => 'DTO',
                basename($file->getPath()) === 'Exception' => 'Exception',
                default                               => '',
            };
            if (! str_ends_with($name, $suffix) || $file->getBasename('.php') !== $name) {
                $wrong[] = $kind . ' ' . $name;
            }
        }

        self::assertSame([], $wrong);
    }

    /** @return array<string, array{string}> */
    public static function forbidden(): array
    {
        return [
            'time()'                          => ['$x = time();'],
            'a function by its full name'     => ['$x = \microtime(true);'],
            'date() of now'                   => ['$x = date("Y");'],
            'a moment without a value'        => ['$x = new \DateTimeImmutable();'],
            'a moment without parentheses'    => ['$x = new \DateTimeImmutable;'],
            'a relative moment'               => ['$x = new \DateTime("now");'],
            'the clock of the database'       => ['$x = "UPDATE t SET deleted_at = NOW()";'],
            'the same in a longer text'       => ['$x = "SELECT {$y} WHERE a < CURRENT_TIMESTAMP";'],
            'a general exception'             => ['throw new \RuntimeException("x");'],
            'a general exception kept first'  => ['$e = new \InvalidArgumentException("x"); throw $e;'],
            'an imported general exception'   => ["use LogicException;\nthrow new LogicException('x');"],
            'a renamed general exception'     => ["use LogicException as Broken;\nthrow new Broken('x');"],
            'a format with missing parts'     => ['$x = \DateTimeImmutable::createFromFormat("Y", $y);'],
            'a grouped import'                => ["use Some\\{Other, Thing};\nuse PHPUnit\\Framework\\{TestCase, Exception as Broken};\nthrow new Broken('x');"],
            'made by a static method'         => ['throw \Maatify\Exceptions\Exception\MaatifyException::somehow();'],
            'an exception of another package' => ['throw new \Maatify\Exceptions\Exception\Conflict\GenericConflictMaatifyException("x");'],
        ];
    }

    #[DataProvider('forbidden')]
    public function testTheRulesNoticeAViolation(string $code): void
    {
        self::assertCount(1, SourceRules::violations("<?php\nnamespace Maatify\\ExchangeRates;\n" . $code));
    }

    /** @return array<string, array{string}> */
    public static function allowed(): array
    {
        return [
            'the injected clock'           => ['$x = $this->clock->now()->format("Y-m-d H:i:s");'],
            'a method called time'         => ['$x = $row->time(); $y = Row::date();'],
            'a stored moment'              => ['$x = new \DateTimeImmutable($stored, $zone);'],
            'a column named like a clock'  => ['$x = "SELECT `recorded_at`, `now` FROM `t`";'],
            'the clock in a comment'       => ['// set by NOW() and time()'],
            'an exception of the package'  => ["use Maatify\\ExchangeRates\\Exception\\ExchangeRatesNotFoundException;\nthrow new ExchangeRatesNotFoundException('x');"],
            'its named constructor'        => ["use Maatify\\ExchangeRates\\Exception\\ExchangeRatesNotFoundException;\nthrow ExchangeRatesNotFoundException::withId(1);"],
            'the name of a class'          => ['$x = \PDOException::class; $y = \DateTimeInterface::ATOM;'],
            'the same exception again'     => ['throw $e;'],
        ];
    }

    #[DataProvider('allowed')]
    public function testTheRulesAcceptOrdinaryCode(string $code): void
    {
        self::assertSame([], SourceRules::violations("<?php\nnamespace Maatify\\ExchangeRates;\n" . $code));
    }
}
