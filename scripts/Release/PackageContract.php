<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

/**
 * What a distribution of the package has to hold and must not hold. The release verification, the published
 * verification and the distribution test read the same lists.
 */
final class PackageContract
{
    public const string NAME = 'maatify/php-exchange-rates';

    /** An exact version the package releases: SemVer, with an alpha, beta or release candidate number. */
    public const string VERSION = '/\A(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-(?:alpha|beta|rc)\.(?:0|[1-9]\d*))?\z/';

    public const string SHA = '/\A[0-9a-f]{40}\z/';

    /** Files every distribution holds. */
    public const array REQUIRED_FILES = [
        'composer.json', 'LICENSE', 'README.md', 'CHANGELOG.md', 'SECURITY.md', 'CONTRIBUTING.md',
        'CODE_OF_CONDUCT.md', 'llms.txt', 'EXCHANGE_RATES_PACKAGE_REFERENCE.md', 'docs/guides/USAGE_GUIDE.md',
    ];

    /** Directories every distribution holds with every file the repository tracks in them. */
    public const array REQUIRED_DIRECTORIES = ['src', 'schema', 'examples'];

    /** Required as well when the repository tracks it (Public Contract Evolution Standard §8.1). */
    public const string DEPRECATIONS = 'DEPRECATIONS.md';

    /** The documents whose meaning the Lead reviews. */
    public const array RELEASE_DOCUMENTS = [
        'README.md', 'CHANGELOG.md', 'SECURITY.md', 'llms.txt', 'EXCHANGE_RATES_PACKAGE_REFERENCE.md',
        'docs/guides/USAGE_GUIDE.md', 'CONTRIBUTING.md', 'CODE_OF_CONDUCT.md', 'LICENSE', 'composer.json',
    ];

    /** The governance of the repository, which no distribution holds. */
    public const array GOVERNANCE = ['AGENTS.md', '.agents', '.claude', 'docs/php-engineering-standards', 'docs/decisions'];

    private function __construct() {}

    /**
     * Whether a distribution must not hold the file at $path: governance, dependencies, the lock file, local
     * settings of a machine or an editor, caches, or files that usually hold secrets.
     */
    public static function isProhibited(string $path): bool
    {
        foreach (self::GOVERNANCE as $governance) {
            if ($path === $governance || str_starts_with($path, $governance . '/')) {
                return true;
            }
        }

        $segments = explode('/', $path);
        $name     = $segments[count($segments) - 1];

        return array_intersect($segments, ['.agents', '.claude', '.git', '.idea', '.vscode', '.phpunit.cache', 'vendor', 'node_modules']) !== []
            || preg_match('/\A(?:AGENTS\.md|CLAUDE\.md|composer\.lock|auth\.json|\.DS_Store|\.php-cs-fixer\.cache|\.env(?:\.(?!example\z|dist\z).*)?|id_(?:rsa|ed25519)|.*\.(?:pem|key|p12))\z/', $name) === 1;
    }

    /**
     * @param list<string> $held    the files of a distribution
     * @param list<string> $tracked the files the repository tracks
     *
     * @return list<string> the required files, and required directories, the distribution does not hold
     */
    public static function missing(array $held, array $tracked): array
    {
        $required = self::REQUIRED_FILES;
        if (in_array(self::DEPRECATIONS, $tracked, true)) {
            $required[] = self::DEPRECATIONS;
        }
        foreach (self::REQUIRED_DIRECTORIES as $directory) {
            $files = array_filter($tracked, static fn(string $path): bool => str_starts_with($path, $directory . '/'));
            array_push($required, ...($files === [] ? [$directory . '/'] : array_values($files)));
        }

        return array_values(array_diff($required, $held));
    }
}
