<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Support;

/**
 * Two rules every file of `src/` keeps:
 *
 * - the current time comes from the injected ClockInterface, never from PHP or the database;
 * - an exception the package creates is one of its own.
 *
 * It reads the usual ways to break them. A class name or a word such as 'now' that is
 * held in a variable is not seen. The functions of PHP's clock are refused altogether,
 * also when they are given a time.
 */
final class SourceRules
{
    /** Functions that read the system clock, or do so when an argument is left out. */
    private const array CLOCK_FUNCTIONS = [
        'time', 'microtime', 'hrtime', 'gettimeofday', 'getdate', 'localtime', 'date', 'gmdate', 'idate',
        'mktime', 'gmmktime', 'strtotime', 'date_create', 'date_create_immutable',
    ];

    private const string CLOCK_SQL = '/\b(?:NOW|SYSDATE|CURDATE|CURTIME|LOCALTIME|LOCALTIMESTAMP|UNIX_TIMESTAMP|UTC_DATE|UTC_TIME|UTC_TIMESTAMP)\s*\(|\bCURRENT_(?:DATE|TIME|TIMESTAMP)\b/i';

    private const string PACKAGE_EXCEPTIONS = 'Maatify\ExchangeRates\Exception\\';

    private function __construct() {}

    /** @return list<string> one line per violation, empty for a file that keeps both rules */
    public static function violations(string $code): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            static fn(\PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));

        $violations = [];
        foreach ($tokens as $i => $token) {
            $next = $tokens[$i + 1] ?? null;

            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && preg_match(self::CLOCK_SQL, $token->text) === 1) {
                $violations[] = "line {$token->line}: SQL reads the clock of the database";
            }

            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                && $next?->text === '('
                && ! ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])
                && in_array(strtolower(ltrim($token->text, '\\')), self::CLOCK_FUNCTIONS, true)
            ) {
                $violations[] = "line {$token->line}: {$token->text}() reads the clock of PHP";
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])
                && $next?->is(T_DOUBLE_COLON) === true
                && ($tokens[$i + 2] ?? null)?->is(T_STRING) === true
                && ($tokens[$i + 3] ?? null)?->text === '('
            ) {
                $class = self::resolve($token->text, $code);
                // createFromFormat() fills every part the format leaves out from the clock.
                if (is_a($class, \DateTimeInterface::class, true) && strtolower($tokens[$i + 2]->text) === 'createfromformat') {
                    $violations[] = "line {$token->line}: {$token->text}::createFromFormat() reads the clock of PHP";
                }
                if (is_a($class, \Throwable::class, true) && ! str_starts_with($class, self::PACKAGE_EXCEPTIONS)) {
                    $violations[] = "line {$token->line}: {$token->text}::{$tokens[$i + 2]->text}() is not an exception of the package";
                }
            }

            if (! $token->is(T_NEW) || $next === null || ! $next->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $class = self::resolve($next->text, $code);
            // A variable is a value the caller already has. No argument, or a fixed text such as 'now', asks for the time.
            $argument = ($tokens[$i + 2] ?? null)?->text === '(' ? ($tokens[$i + 3] ?? null) : null;
            if (is_a($class, \DateTimeInterface::class, true) && ! $argument?->is(T_VARIABLE)) {
                $violations[] = "line {$token->line}: new {$next->text} reads the clock of PHP";
            }
            if (is_a($class, \Throwable::class, true) && ! str_starts_with($class, self::PACKAGE_EXCEPTIONS)) {
                $violations[] = "line {$token->line}: new {$next->text} is not an exception of the package";
            }
        }

        return $violations;
    }

    /** The full name of a class as the file means it: by its full name, an import, a grouped import, or the namespace. */
    private static function resolve(string $name, string $code): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        [$first, $rest] = [...explode('\\', $name, 2), ''];
        foreach (self::imports($code) as $alias => $class) {
            if ($alias === $first) {
                return $rest === '' ? $class : $class . '\\' . $rest;
            }
        }

        return preg_match('/^namespace\s+([\w\\\\]+)\s*;/m', $code, $namespace) === 1 ? $namespace[1] . '\\' . $name : $name;
    }

    /** @return array<string, string> alias => class */
    private static function imports(string $code): array
    {
        $imports = [];
        preg_match_all('/^use\s+(?!function\b|const\b)([\w\\\\]+?)(?:\\\\\{([^}]+)\}|(?:\s+as\s+(\w+))?)\s*;/m', $code, $uses, PREG_SET_ORDER);
        foreach ($uses as $use) {
            $members = ($use[2] ?? '') !== '' ? explode(',', $use[2]) : [''];
            foreach ($members as $member) {
                $parts = preg_split('/\s+as\s+/', trim($member));
                $class = ltrim($use[1], '\\') . ($member === '' ? '' : '\\' . ($parts[0] ?? ''));
                $alias = $member === '' ? ($use[3] ?? '') : ($parts[1] ?? '');
                $short = strrchr('\\' . $class, '\\');
                $imports[$alias !== '' ? $alias : substr((string) $short, 1)] = $class;
            }
        }

        return $imports;
    }
}
