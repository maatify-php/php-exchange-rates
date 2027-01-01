<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Scripts\Release;

/**
 * A Markdown document as a reader sees it: HTML comments are gone, and it is known which lines are fenced code.
 * It reads the parts the package uses, ATX headings, fences, comments and links, and is no full parser.
 */
final class MarkdownDocument
{
    /** A fence may stand in a quote, and in a list item at any depth or beside its marker. */
    private const string OPENING = '/\A(?<quote>(?:[ \t]*>)*)[ \t]*(?:(?:[-*+]|\d{1,9}[.)])[ \t]+)?(?<fence>`{3,}(?=[^`]*\z)|~{3,})/';

    /** @var list<array{string, bool}> each line without its comments, and whether it is fenced code */
    private array $lines = [];

    public function __construct(string $text)
    {
        $fence   = null;
        $quoted  = false;
        $comment = false;
        // Not \R: without UTF-8 mode it takes the byte 0x85, which many characters hold, for a line break.
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if ($fence !== null && $quoted && preg_match('/\A[ \t]*>/', $line) !== 1) {
                $fence = null; // the quote has ended, and its fence with it
            }
            if ($fence !== null) {
                $this->lines[] = [$line, true];
                $prefix        = $quoted ? '(?:[ \t]*>)+[ \t]*' : '[ \t]*';
                if (preg_match('/\A' . $prefix . $fence[0] . '{' . strlen($fence) . ',}[ \t]*\z/', $line) === 1) {
                    $fence = null;
                }
                continue;
            }
            [$line, $comment] = self::withoutComments($line, $comment);
            if (preg_match(self::OPENING, $line, $opening) === 1) {
                $fence  = $opening['fence'];
                $quoted = $opening['quote'] !== '';
            }
            $this->lines[] = [$line, $fence !== null];
        }
    }

    /**
     * A code span is text, also when it holds the start of a comment.
     *
     * @return array{string, bool} the visible part of the line, and whether a comment is still open after it
     */
    private static function withoutComments(string $line, bool $comment): array
    {
        $visible = '';
        $offset  = 0;
        while ($offset < strlen($line)) {
            if ($comment) {
                $end = strpos($line, '-->', $offset);
                if ($end === false) {
                    break;
                }
                $offset  = $end + 3;
                $comment = false;
                continue;
            }
            if (preg_match('/\G(?:(`+)(?:(?!\1).)*\1|<!--|`+|[^`<]+|<)/s', $line, $part, 0, $offset) !== 1) {
                break;
            }
            $offset += strlen($part[0]);
            if ($part[0] === '<!--') {
                $comment = true;
            } else {
                $visible .= $part[0];
            }
        }

        return [$visible, $comment];
    }

    /** @return string every visible line, code included */
    public function visible(): string
    {
        return implode("\n", array_column($this->lines, 0));
    }

    /** @return string the visible lines outside code blocks: what the document says, without its examples */
    public function text(): string
    {
        return implode("\n", array_column(array_filter($this->lines, static fn(array $line): bool => ! $line[1]), 0));
    }

    /** @return list<string> the level-2 headings outside code, without trailing space */
    public function sections(): array
    {
        $sections = [];
        foreach ($this->lines as [$line, $code]) {
            if (! $code && preg_match('/\A {0,3}##(?:[ \t]|\z)/', $line) === 1) {
                $sections[] = rtrim($line);
            }
        }

        return $sections;
    }

    /** @return list<string> the targets of the Markdown and HTML links that name a file, without fragments */
    public function localLinks(): array
    {
        $prose = '';
        foreach ($this->lines as [$line, $code]) {
            $prose .= $code ? "\n" : preg_replace('/`[^`]*`/', '', $line) . "\n";
        }
        preg_match_all('/\]\(\s*<?([^)\s>]+)|\b(?:href|src|srcset)="([^"]+)"|^\[[^\]]+\]:\s+(\S+)/m', $prose, $found, PREG_SET_ORDER);

        $links = [];
        foreach ($found as $match) {
            $link   = $match[count($match) - 1];
            $target = (string) strtok($link, '#');
            if ($target !== '' && ! str_starts_with($link, '#') && preg_match('~\A[a-z][a-z0-9+.-]*:~i', $target) !== 1) {
                $links[] = $target;
            }
        }

        return $links;
    }

    /**
     * The links are looked up by name, not on a disk: a file system that ignores letter case would accept one that
     * is broken for a consumer.
     *
     * @param list<string> $files the files that are there, by their path from the root of the package
     *
     * @return list<string> the local links of this document, which is at $path, that lead to none of those files
     *                      and to no directory of one
     */
    public function brokenLinks(string $path, array $files): array
    {
        $present = ['' => true];
        foreach ($files as $file) {
            for ($name = $file; $name !== '.'; $name = dirname($name)) {
                $present[$name] = true;
            }
        }

        $broken = [];
        foreach ($this->localLinks() as $link) {
            $target = self::resolve(dirname($path), $link);
            if ($target === null || ! isset($present[$target])) {
                $broken[] = $link;
            }
        }

        return $broken;
    }

    /** @return string|null the target of $link from the root of the package, or null when it leaves the package */
    public static function resolve(string $directory, string $link): ?string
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
