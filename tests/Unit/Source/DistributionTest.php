<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Source;

use PHPUnit\Framework\TestCase;

/**
 * What a distribution archive of the package holds, as .gitattributes decides it. It is read here, not built:
 * the release checks build and open the archives themselves.
 */
final class DistributionTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    /** What serves the development of the package only. */
    private const array GOVERNANCE = ['AGENTS.md', '.agents', '.claude', 'docs/php-engineering-standards', 'docs/decisions'];

    /** What an application that installs the package must find. */
    private const array REQUIRED = [
        'composer.json', 'LICENSE', 'README.md', 'CHANGELOG.md', 'SECURITY.md', 'llms.txt',
        'EXCHANGE_RATES_PACKAGE_REFERENCE.md', 'docs/guides/USAGE_GUIDE.md', 'examples', 'schema', 'src',
    ];

    public function testTheArchiveLeavesOutTheGovernanceOfThePackage(): void
    {
        foreach (self::GOVERNANCE as $path) {
            self::assertFileExists(self::ROOT . '/' . $path);
            self::assertTrue(self::isLeftOut($path), "{$path} is shipped to applications");
        }
    }

    public function testTheArchiveKeepsWhatAnApplicationNeeds(): void
    {
        foreach (self::REQUIRED as $path) {
            self::assertFileExists(self::ROOT . '/' . $path);
            self::assertFalse(self::isLeftOut($path), "{$path} is left out of the archive");
        }
    }

    public function testEveryLocalLinkOfAShippedDocumentStaysInTheArchive(): void
    {
        $broken    = [];
        $documents = 0;
        foreach (self::shippedDocuments() as $document) {
            $text = file_get_contents(self::ROOT . '/' . $document);
            self::assertIsString($text);
            foreach (self::localLinks($text) as $link) {
                $target = self::resolve(dirname($document), $link);
                if ($target === null || ! file_exists(self::ROOT . '/' . $target) || self::isLeftOut($target)) {
                    $broken[] = "{$document}: {$link}";
                }
            }
            $documents++;
        }

        self::assertSame([], $broken);
        self::assertGreaterThan(4, $documents);
    }

    /** Every export-ignore line names one path from the root, which is what this test can judge. */
    private static function isLeftOut(string $path): bool
    {
        $attributes = @file(self::ROOT . '/.gitattributes', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($attributes === false ? [] : $attributes as $line) {
            if (! str_contains($line, 'export-ignore')) {
                continue;
            }
            self::assertMatchesRegularExpression('~\A/[^*?\[\s]+ export-ignore\z~', $line);
            $left = substr(explode(' ', $line)[0], 1);
            if ($path === $left || str_starts_with($path, $left . '/')) {
                return true;
            }
        }

        return false;
    }

    /** @return iterable<string> the Markdown and text files that an archive holds, from the root */
    private static function shippedDocuments(): iterable
    {
        $tree = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator(self::ROOT, \FilesystemIterator::SKIP_DOTS),
            static fn(\SplFileInfo $file): bool => ! in_array($file->getFilename(), ['.git', 'vendor', '.phpunit.cache'], true),
        ));
        foreach ($tree as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $path = substr($file->getPathname(), strlen(self::ROOT) + 1);
            if (in_array($file->getExtension(), ['md', 'txt'], true) && ! self::isLeftOut($path)) {
                yield $path;
            }
        }
    }

    /** @return list<string> the targets of the Markdown and HTML links that name a file of the package */
    private static function localLinks(string $text): array
    {
        $prose = (string) preg_replace(['/^```.*?^```/ms', '/`[^`\n]*`/'], '', $text);
        preg_match_all('/\]\(\s*<?([^)\s>]+)|\b(?:href|src|srcset)="([^"]+)"|^\[[^\]]+\]:\s+(\S+)/m', $prose, $found, PREG_SET_ORDER);

        $links = [];
        foreach ($found as $match) {
            $target = (string) strtok($match[count($match) - 1], '#');
            if ($target !== '' && ! str_starts_with($match[count($match) - 1], '#') && preg_match('~\A[a-z][a-z0-9+.-]*:~i', $target) !== 1) {
                $links[] = $target;
            }
        }

        return $links;
    }

    /** The target from the root, or null when it leaves the package. */
    private static function resolve(string $directory, string $link): ?string
    {
        $parts = [];
        foreach (explode('/', ($directory === '.' ? '' : $directory . '/') . $link) as $part) {
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }
}
