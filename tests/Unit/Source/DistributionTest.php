<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Source;

use Maatify\ExchangeRates\Scripts\Release\MarkdownDocument;
use Maatify\ExchangeRates\Scripts\Release\PackageContract;
use PHPUnit\Framework\TestCase;

/**
 * What a distribution archive of the package holds, as .gitattributes decides it. The rules are checked here; no
 * archive is built or opened. The release verification checks built archives against the same lists.
 */
final class DistributionTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    public function testTheArchiveLeavesOutTheGovernanceOfThePackage(): void
    {
        foreach (PackageContract::GOVERNANCE as $path) {
            self::assertFileExists(self::ROOT . '/' . $path);
            self::assertTrue(self::isLeftOut($path), "{$path} is shipped to applications");
        }
    }

    public function testTheArchiveKeepsWhatAnApplicationNeeds(): void
    {
        foreach ([...PackageContract::REQUIRED_FILES, ...PackageContract::REQUIRED_DIRECTORIES] as $path) {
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
            foreach ((new MarkdownDocument($text))->localLinks() as $link) {
                $target = MarkdownDocument::resolve(dirname($document), $link);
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
}
