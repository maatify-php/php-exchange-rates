<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Exception;

use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesExceptionInterface;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNoTransactionException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesStorageException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\Exceptions\Exception\MaatifyException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExceptionsTest extends TestCase
{
    /** @return array<string, array{\Throwable, class-string<\Throwable>, string}> */
    public static function exceptions(): array
    {
        $notFound = ExchangeRatesNotFoundException::class;
        $exists   = ExchangeRatesCodeAlreadyExistsException::class;
        $conflict = ExchangeRatesConflictException::class;
        $invalid  = ExchangeRatesInvalidArgumentException::class;

        return [
            'missing id'          => [ExchangeRatesNotFoundException::withId(5), $notFound, 'ExchangeRates: record with id [5] not found.'],
            'missing code'        => [ExchangeRatesNotFoundException::withCode('ECB'), $notFound, 'ExchangeRates: record with code [ECB] not found.'],
            'missing pair'        => [ExchangeRatesNotFoundException::withPair('USD', 'EGP'), $notFound, 'ExchangeRates: no active rate found for pair [USD/EGP].'],
            'missing history'     => [ExchangeRatesNotFoundException::withRateId(9), $notFound, 'ExchangeRates: no history found for rate_id [9].'],
            'taken code'          => [ExchangeRatesCodeAlreadyExistsException::withCode('ECB'), $exists, 'ExchangeRates: provider code [ECB] already exists.'],
            'taken pair'          => [ExchangeRatesCodeAlreadyExistsException::withPair('USD', 'EGP', 3), $exists, 'ExchangeRates: a rate for pair [USD/EGP] already exists for provider_id [3].'],
            'deleted provider'    => [ExchangeRatesConflictException::providerIsDeleted(3), $conflict, 'ExchangeRates: provider_id [3] is soft-deleted and cannot be used for new rates.'],
            'inactive provider'   => [ExchangeRatesConflictException::providerIsInactive(3), $conflict, 'ExchangeRates: provider_id [3] is inactive. Activate it before creating rates.'],
            'unchanged rate'      => [ExchangeRatesConflictException::rateValueUnchanged(9), $conflict, 'ExchangeRates: rate_id [9] already has the submitted value. No change recorded.'],
            'empty field'         => [ExchangeRatesInvalidArgumentException::emptyField('name'), $invalid, 'ExchangeRates: field [name] must not be empty.'],
            'invalid id'          => [ExchangeRatesInvalidArgumentException::invalidId('id'), $invalid, 'ExchangeRates: field [id] must be a positive integer >= 1.'],
            'invalid decimal'     => [ExchangeRatesInvalidArgumentException::invalidDecimal('rate', 'x'), $invalid, 'ExchangeRates: invalid decimal for [rate]: [x]. Expected format: digits with up to 10 decimal places.'],
            'invalid amount'      => [ExchangeRatesInvalidArgumentException::invalidAmount('x'), $invalid, 'ExchangeRates: invalid decimal for [amount]: [x]. Expected format: digits, with decimal places if needed.'],
            'invalid currency'    => [ExchangeRatesInvalidArgumentException::invalidCurrencyCode('base_currency_code', 'x'), $invalid, 'ExchangeRates: [base_currency_code] must be a valid ISO 4217 code (3 uppercase A-Z letters). Got [x].'],
            'same currency'       => [ExchangeRatesInvalidArgumentException::sameCurrencyPair(), $invalid, 'ExchangeRates: base_currency_code and target_currency_code must be different.'],
            'rate not positive'   => [ExchangeRatesInvalidArgumentException::rateMustBePositive('0'), $invalid, 'ExchangeRates: rate must be greater than zero. Got [0].'],
            'invalid moment'      => [ExchangeRatesInvalidArgumentException::invalidDatetime('recorded_at', 'x'), $invalid, 'ExchangeRates: [recorded_at] must be a valid datetime string (Y-m-d H:i:s). Got [x].'],
            'field too long'      => [ExchangeRatesInvalidArgumentException::fieldTooLong('name', 100), $invalid, 'ExchangeRates: field [name] must not exceed 100 characters.'],
            'invalid scale'       => [ExchangeRatesInvalidArgumentException::invalidScale(-1, 1000), $invalid, 'ExchangeRates: [scale] must be between 0 and 1000. Got [-1].'],
            'broken text'         => [ExchangeRatesInvalidArgumentException::invalidText('name'), $invalid, 'ExchangeRates: field [name] must be valid UTF-8 text.'],
            'text too large'      => [ExchangeRatesInvalidArgumentException::fieldTooLarge('description', 65535), $invalid, 'ExchangeRates: field [description] must not exceed 65535 bytes.'],
            'rate too large'      => [ExchangeRatesInvalidArgumentException::rateTooLarge('100000000000000', '100000000000000'), $invalid, 'ExchangeRates: rate must be less than 100000000000000. Got [100000000000000].'],
            'busy order'          => [ExchangeRatesStorageException::orderIsBusy(), ExchangeRatesStorageException::class, 'ExchangeRates: the display order is being changed by another write. Try again.'],
            'open transaction'    => [ExchangeRatesTransactionException::alreadyOpen(), ExchangeRatesTransactionException::class, 'ExchangeRates: a transaction is already open on this connection. This write opens and commits its own, so commit or roll back first, or write through ExchangeRatesInTransaction.'],
            'no transaction'      => [ExchangeRatesNoTransactionException::noneIsOpen(), ExchangeRatesTransactionException::class, 'ExchangeRates: no transaction is open on this connection. Begin one, or write through ExchangeRatesManager.'],
            'missing provider'    => [ExchangeRatesNotFoundException::providerByCode('NOPE'), $notFound, 'ExchangeRates: provider [NOPE] does not exist. Add it with ExchangeRatesManager::addProvider() first.'],
            'missing rate of'     => [ExchangeRatesNotFoundException::rateOfProvider('ECB', 'USD', 'EGP'), $notFound, 'ExchangeRates: provider [ECB] has no rate from USD to EGP. Set one with setRate() first.'],
            'no rate'             => [ExchangeRatesNotFoundException::noRate('USD', 'EGP'), $notFound, 'ExchangeRates: there is no rate from USD to EGP.'],
            'disabled rate'       => [ExchangeRatesConflictException::rateIsDisabled('USD', 'EGP'), $conflict, 'ExchangeRates: a rate from USD to EGP exists, but it or its provider is disabled.'],
            'disabled provider'   => [ExchangeRatesConflictException::providerCodeIsDisabled('ECB'), $conflict, 'ExchangeRates: provider [ECB] is disabled. Enable it with enableProvider() before adding a new pair.'],
            'deleted code'        => [ExchangeRatesCodeAlreadyExistsException::ofDeletedProvider('ECB'), $exists, 'ExchangeRates: provider code [ECB] belongs to a deleted provider. Bring it back with restoreProvider().'],
            'provider is deleted' => [ExchangeRatesConflictException::providerCodeIsDeleted('ECB'), $conflict, 'ExchangeRates: provider [ECB] is deleted. Bring it back with restoreProvider() first.'],
            'rate is deleted'     => [ExchangeRatesConflictException::rateOfCodeIsDeleted('ECB', 'USD', 'EGP'), $conflict, 'ExchangeRates: the rate from USD to EGP of provider [ECB] is deleted. Bring it back with restoreRate() first.'],
            'silent connection'   => [ExchangeRatesInvalidArgumentException::connectionNotThrowing(), $invalid, 'ExchangeRates: the connection must throw its errors. Set PDO::ATTR_ERRMODE to PDO::ERRMODE_EXCEPTION.'],
            'rewriting connection' => [ExchangeRatesInvalidArgumentException::connectionRewritesRows(), $invalid, 'ExchangeRates: the connection changes the rows it reads. Leave PDO::ATTR_CASE, PDO::ATTR_ORACLE_NULLS and PDO::ATTR_FETCH_TABLE_NAMES at their defaults.'],
            'other driver'        => [ExchangeRatesInvalidArgumentException::connectionNotMySql('sqlite'), $invalid, 'ExchangeRates: the connection must be to MySQL or MariaDB through pdo_mysql, not [sqlite].'],
        ];
    }

    /** @param class-string<\Throwable> $class */
    #[DataProvider('exceptions')]
    public function testEveryExceptionIsCaughtByThePackageInterface(\Throwable $exception, string $class, string $message): void
    {
        self::assertInstanceOf($class, $exception);
        self::assertInstanceOf(ExchangeRatesExceptionInterface::class, $exception);
        self::assertInstanceOf(MaatifyException::class, $exception);
        self::assertSame($message, $exception->getMessage());
    }

    /** @return array<string, array{MaatifyException, int, string, string, bool, bool}> */
    public static function answers(): array
    {
        return [
            'invalid input' => [ExchangeRatesInvalidArgumentException::emptyField('name'), 400, 'INVALID_ARGUMENT', 'VALIDATION', true, false],
            'not found'     => [ExchangeRatesNotFoundException::withId(5), 404, 'RESOURCE_NOT_FOUND', 'NOT_FOUND', true, false],
            'duplicate'     => [ExchangeRatesCodeAlreadyExistsException::withCode('ECB'), 409, 'CONFLICT', 'CONFLICT', true, false],
            'conflict'      => [ExchangeRatesConflictException::providerIsInactive(3), 409, 'CONFLICT', 'CONFLICT', true, false],
            'storage'       => [ExchangeRatesStorageException::orderIsBusy(), 500, 'EXCHANGE_RATES_STORAGE_FAILURE', 'SYSTEM', false, true],
            'transaction'   => [ExchangeRatesTransactionException::alreadyOpen(), 500, 'EXCHANGE_RATES_TRANSACTION_ALREADY_OPEN', 'SYSTEM', false, false],
            'no transaction' => [ExchangeRatesNoTransactionException::noneIsOpen(), 500, 'EXCHANGE_RATES_TRANSACTION_NOT_OPEN', 'SYSTEM', false, false],
        ];
    }

    /** An application answers from the type alone. The two of the system do not show their details to the user. */
    #[DataProvider('answers')]
    public function testTheTypeCarriesTheAnswer(MaatifyException $exception, int $status, string $code, string $category, bool $safe, bool $retryable): void
    {
        self::assertSame($status, $exception->getHttpStatus());
        self::assertSame($code, $exception->getErrorCode()->getValue());
        self::assertSame($category, $exception->getCategory()->getValue());
        self::assertSame($safe, $exception->isSafe());
        self::assertSame($retryable, $exception->isRetryable());
    }

    /** A refused value is repeated in the message, which an application may send as JSON. */
    public function testARefusedValueIsShownShortAndAsValidText(): void
    {
        $messages = [
            ExchangeRatesInvalidArgumentException::invalidDecimal('rate', str_repeat('9', 70000))->getMessage(),
            ExchangeRatesInvalidArgumentException::invalidCurrencyCode('base_currency_code', "US\xFF")->getMessage(),
            ExchangeRatesInvalidArgumentException::rateTooLarge(str_repeat('9', 70000), '100000000000000')->getMessage(),
            ExchangeRatesInvalidArgumentException::rateMustBePositive(str_repeat('0', 70000))->getMessage(),
            ExchangeRatesInvalidArgumentException::invalidDatetime('recorded_at', "\xFF" . str_repeat('ب', 70000))->getMessage(),
            ExchangeRatesNotFoundException::withCode("\xFF" . str_repeat('A', 70000))->getMessage(),
            ExchangeRatesNotFoundException::withPair("\xFF", str_repeat('A', 70000))->getMessage(),
        ];

        foreach ($messages as $message) {
            self::assertTrue(mb_check_encoding($message, 'UTF-8'));
            self::assertLessThan(300, mb_strlen($message, 'UTF-8'));
        }
        self::assertStringContainsString('[' . str_repeat('9', 64) . '…]', $messages[0]);
        self::assertStringContainsString('[US?]', $messages[1]);
    }
}
