<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Command;

use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProviderCommandsTest extends TestCase
{
    public function testCreateTrimsAndUppercasesTheCodeAndKeepsTheRestAsGiven(): void
    {
        $command = new CreateProviderCommand(' European Central Bank ', "  ecb-daily\n", ' Daily feed ');

        self::assertSame('ECB-DAILY', $command->code);
        self::assertSame(' European Central Bank ', $command->name);
        self::assertSame(' Daily feed ', $command->description);
    }

    public function testCreateAcceptsTheLongestNameAndCodeCountedInCharacters(): void
    {
        $command = new CreateProviderCommand(str_repeat('ب', 100), ' ' . str_repeat('a', 50) . ' ', null);

        self::assertSame(100, mb_strlen($command->name));
        self::assertSame(str_repeat('A', 50), $command->code);
        self::assertNull($command->description);
        self::assertSame(str_repeat('ب', 50), (new CreateProviderCommand('ECB', str_repeat('ب', 50), null))->code);
    }

    /** @return array<string, array{string, string, string}> */
    public static function refusedCreations(): array
    {
        return [
            'empty name'         => ['', 'ECB', 'field [name] must not be empty'],
            'blank name'         => [" \t", 'ECB', 'field [name] must not be empty'],
            'name too long'      => [str_repeat('ب', 101), 'ECB', 'field [name] must not exceed 100 characters'],
            'empty code'         => ['ECB', '', 'field [code] must not be empty'],
            'blank code'         => ['ECB', '  ', 'field [code] must not be empty'],
            'code too long'      => ['ECB', str_repeat('A', 51), 'field [code] must not exceed 50 characters'],
            'name checked first' => ['', '', 'field [name] must not be empty'],
            'broken name'        => ["Bank \xFF", 'ECB', 'field [name] must be valid UTF-8 text'],
            'broken code'        => ['ECB', "A\xFF", 'field [code] must be valid UTF-8 text'],
        ];
    }

    #[DataProvider('refusedCreations')]
    public function testCreateRefuses(string $name, string $code, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new CreateProviderCommand($name, $code, null);
    }

    public function testUpdateKeepsItsValuesAsGiven(): void
    {
        $command = new UpdateProviderCommand(1, str_repeat('ب', 100), 'Notes');

        self::assertSame(1, $command->id);
        self::assertSame(str_repeat('ب', 100), $command->name);
        self::assertSame('Notes', $command->description);
    }

    /** @return array<string, array{int, string, string}> */
    public static function refusedUpdates(): array
    {
        return [
            'zero id'       => [0, 'ECB', 'field [id] must be a positive integer'],
            'negative id'   => [-1, 'ECB', 'field [id] must be a positive integer'],
            'empty name'    => [1, '', 'field [name] must not be empty'],
            'blank name'    => [1, '   ', 'field [name] must not be empty'],
            'name too long' => [1, str_repeat('a', 101), 'field [name] must not exceed 100 characters'],
            'broken name'   => [1, "Bank \xFF", 'field [name] must be valid UTF-8 text'],
        ];
    }

    #[DataProvider('refusedUpdates')]
    public function testUpdateRefuses(int $id, string $name, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new UpdateProviderCommand($id, $name, null);
    }

    /** The column holds 65535 bytes, and an Arabic letter takes two of them. */
    public function testTheLongestDescriptionIsCountedInBytes(): void
    {
        $longest = str_repeat('ب', 32767) . 'a';

        self::assertSame($longest, (new CreateProviderCommand('ECB', 'ECB', $longest))->description);
        self::assertSame($longest, (new UpdateProviderCommand(1, 'ECB', $longest))->description);
    }

    /** @return array<string, array{string, string}> */
    public static function refusedDescriptions(): array
    {
        return [
            'one byte too long' => [str_repeat('ب', 32768), 'field [description] must not exceed 65535 bytes'],
            'broken text'       => ["Feed \xFF", 'field [description] must be valid UTF-8 text'],
        ];
    }

    #[DataProvider('refusedDescriptions')]
    public function testCreateRefusesTheDescription(string $description, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new CreateProviderCommand('ECB', 'ECB', $description);
    }

    #[DataProvider('refusedDescriptions')]
    public function testUpdateRefusesTheDescription(string $description, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new UpdateProviderCommand(1, 'ECB', $description);
    }
}
