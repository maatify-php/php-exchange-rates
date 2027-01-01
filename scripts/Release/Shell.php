<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

/**
 * Runs the programs of a release verification (Git, Composer, tar) and handles its temporary directories.
 */
final class Shell
{
    private function __construct() {}

    /**
     * @param list<string>               $command
     * @param array<string, string>|null $environment the whole environment of the program, or null for that of PHP
     *
     * @return array{int, string, string} the exit code, the standard output and the error output
     */
    public static function run(array $command, string $directory, ?array $environment = null): array
    {
        $output = self::temporaryDirectory();
        try {
            $process = proc_open(
                $command,
                [['null'], ['file', $output . '/out', 'w'], ['file', $output . '/err', 'w']],
                $pipes,
                $directory,
                $environment,
            );
            if ($process === false) {
                throw new \RuntimeException('Could not start ' . $command[0]);
            }
            $status = proc_close($process);

            return [$status, (string) file_get_contents($output . '/out'), (string) file_get_contents($output . '/err')];
        } finally {
            self::remove($output);
        }
    }

    /**
     * @param list<string>               $command
     * @param array<string, string>|null $environment
     *
     * @return string the standard output
     *
     * @throws \RuntimeException when the program fails
     */
    public static function output(array $command, string $directory, ?array $environment = null): string
    {
        [$status, $output, $errors] = self::run($command, $directory, $environment);
        if ($status !== 0) {
            throw new \RuntimeException(sprintf('%s failed with %d: %s', implode(' ', $command), $status, trim($errors . $output)));
        }

        return $output;
    }

    /**
     * The environment of this process without the settings of Composer and Git, which could change what is
     * resolved or read, and with $settings added. COMPOSER_AUTH is kept, as it only holds credentials. Git reads
     * no configuration and no attributes of the user or the system: an attribute could leave a file out of an
     * archive or change its bytes.
     *
     * @param array<string, string> $settings
     *
     * @return array<string, string>
     */
    public static function environment(array $settings = []): array
    {
        $inherited = array_filter(
            getenv(),
            static fn(string $name): bool => $name === 'COMPOSER_AUTH' || (! str_starts_with($name, 'COMPOSER') && ! str_starts_with($name, 'GIT_')),
            ARRAY_FILTER_USE_KEY,
        );

        return $settings + [
            'COMPOSER_NO_INTERACTION' => '1',
            'GIT_CONFIG_GLOBAL'       => '/dev/null',
            'GIT_CONFIG_NOSYSTEM'     => '1',
            'GIT_ATTR_NOSYSTEM'       => '1',
            // Without this, Git reads the attributes file below XDG_CONFIG_HOME or ~/.config.
            'GIT_CONFIG_COUNT'        => '1',
            'GIT_CONFIG_KEY_0'        => 'core.attributesFile',
            'GIT_CONFIG_VALUE_0'      => '/dev/null',
            'GIT_NO_REPLACE_OBJECTS'  => '1',
        ] + $inherited;
    }

    /**
     * @param string|null $phar the Composer to run, or null for the one that runs this script, or else the one
     *                          on the PATH
     *
     * @return list<string> the command that runs Composer
     */
    public static function composer(?string $phar = null): array
    {
        $phar ??= getenv('COMPOSER_BINARY') ?: null;

        return $phar === null ? ['composer'] : [PHP_BINARY, $phar];
    }

    /** @throws VerificationRefused when $directory holds something, so that evidence of two runs could mix */
    public static function requireEmpty(string $directory): void
    {
        if (file_exists($directory) && (! is_dir($directory) || count((array) scandir($directory)) > 2)) {
            throw new VerificationRefused("The output directory {$directory} has to be new or empty.");
        }
    }

    public static function makeDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0o700, true)) {
            throw new \RuntimeException("Could not create {$directory}");
        }
    }

    public static function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/exchange-rates-verify-' . bin2hex(random_bytes(8));
        self::makeDirectory($directory);

        return $directory;
    }

    /** Removes a file or a directory with all it holds. A link is removed, not followed. */
    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
                self::remove($path . '/' . $entry);
            }
            rmdir($path);
        }
    }

    /** @return list<string> every file and link below $directory, as paths from it, sorted */
    public static function files(string $directory): array
    {
        $files = [];
        $tree  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($tree as $file) {
            if ($file instanceof \SplFileInfo) {
                $files[] = substr($file->getPathname(), strlen($directory) + 1);
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }
}
