<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Script;

use Maatify\ExchangeRates\Scripts\Release\MarkdownDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the release verification reads in a Markdown document. Nothing here touches a disk, so that a file system
 * that ignores letter case gives the same answers.
 */
final class MarkdownDocumentTest extends TestCase
{
    public function testALinkIsLookedUpByNameSoThatLetterCaseCounts(): void
    {
        $document = new MarkdownDocument(
            '[a](docs/guides/USAGE_GUIDE.md) [b](docs/guides/) [c](../README.md) [d](docs/guides/usage_guide.md) [e](../../x.md)',
        );

        self::assertSame(
            ['docs/guides/usage_guide.md', '../../x.md'],
            $document->brokenLinks('docs/NOTES.md', ['README.md', 'docs/guides/USAGE_GUIDE.md', 'docs/docs/guides/USAGE_GUIDE.md']),
        );
    }

    public function testAFenceOfAQuoteClosesInsideTheQuote(): void
    {
        $text = (new MarkdownDocument("> ```\n> CODE\n> ```\n> QUOTED"))->text();

        self::assertStringNotContainsString('CODE', $text);
        self::assertStringContainsString('QUOTED', $text);
    }

    /** @return array<string, array{string}> */
    public static function fences(): array
    {
        return [
            'at the margin'              => ["```\nCODE\n```"],
            'with tildes'                => ["~~~text\nCODE\n~~~"],
            'in a list item'             => ["- item\n\n    ```bash\n    CODE\n    ```"],
            'beside a list marker'       => ["1. ```bash\n   CODE\n   ```"],
            'in a quote'                 => ["> ```\n> CODE\n> ```"],
            'in a quote that ends first' => ["> ```\n> CODE\n"],
            'holding a shorter fence'    => ["````\n```\nCODE\n````"],
        ];
    }

    #[DataProvider('fences')]
    public function testFencedCodeIsNotTextHoweverItStands(string $fence): void
    {
        $text = (new MarkdownDocument("before\n\n{$fence}\n\nafter"))->text();

        self::assertStringNotContainsString('CODE', $text);
        self::assertStringContainsString('before', $text);
        self::assertStringContainsString('after', $text);
    }
}
