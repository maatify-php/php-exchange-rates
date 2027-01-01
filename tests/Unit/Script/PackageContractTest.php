<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Script;

use Maatify\ExchangeRates\Scripts\Release\PackageContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a distribution of the package must not hold (Composer Package Standard §26).
 */
final class PackageContractTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function prohibited(): iterable
    {
        $paths = [
            'AGENTS.md', 'src/CLAUDE.md', 'GEMINI.md', '.github/copilot-instructions.md', '.cursor/rules/a.mdc',
            '.cursorrules', '.windsurfrules', '.agents/skills/a/SKILL.md', '.claude/settings.json',
            'docs/decisions/DECISIONS_INDEX.md', 'docs/php-engineering-standards/STANDARDS_MANIFEST.md', 'composer.lock', 'vendor/autoload.php', 'auth.json', '.env',
            'examples/.env.local', 'id_rsa', 'id_ecdsa', 'server.pem', 'server.key', 'cert.p12', 'cert.pfx', '.netrc',
            '.idea/workspace.xml', '.vscode/settings.json', '.fleet/settings.json', 'package.iml', '.DS_Store',
            'Thumbs.db', '.phpunit.result.cache', '.phpunit.cache/test-results', '.php-cs-fixer.cache', 'src/Rate.php.orig',
            'src/.Rate.php.swp',
        ];
        foreach ($paths as $path) {
            yield $path => [$path];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function allowed(): iterable
    {
        $paths = [
            'src/Rate.php', 'README.md', '.env.example', '.gitattributes', '.github/workflows/ci.yml', 'llms.txt',
            'docs/guides/USAGE_GUIDE.md', 'tests/Unit/KeyTest.php', 'src/Key.php', 'examples/env.php',
        ];
        foreach ($paths as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('prohibited')]
    public function testAProhibitedFileIsNamed(string $path): void
    {
        self::assertTrue(PackageContract::isProhibited($path));
    }

    #[DataProvider('allowed')]
    public function testAFileOfThePackageIsNotProhibited(string $path): void
    {
        self::assertFalse(PackageContract::isProhibited($path));
    }
}
