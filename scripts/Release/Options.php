<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

/**
 * The command line of the verification scripts: plain arguments and options of the form --name=value.
 */
final class Options
{
    private function __construct() {}

    /** @return list<string> the arguments of the running script, without its name */
    public static function arguments(): array
    {
        $argv = $_SERVER['argv'] ?? [];

        return is_array($argv) ? array_values(array_filter(array_slice($argv, 1), 'is_string')) : [];
    }

    /**
     * @param list<string> $arguments
     * @param list<string> $known     the names of the options the script takes
     *
     * @return array{list<string>, array<string, string>} the plain arguments and the options by name
     *
     * @throws VerificationRefused for an option that is not known or has no value
     */
    public static function parse(array $arguments, array $known): array
    {
        $plain   = [];
        $options = [];
        foreach ($arguments as $argument) {
            if (! str_starts_with($argument, '--')) {
                $plain[] = $argument;
                continue;
            }
            [$name, $value] = explode('=', substr($argument, 2), 2) + [1 => null];
            if (! in_array($name, $known, true) || $value === null || $value === '') {
                throw new VerificationRefused("Unknown option or missing value: --{$name}");
            }
            $options[$name] = $value;
        }

        return [$plain, $options];
    }

    /** A path of the command line, read from the directory the script was called in. */
    public static function path(string $path): string
    {
        return str_starts_with($path, '/') ? $path : getcwd() . '/' . $path;
    }
}
