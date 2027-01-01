<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Support;

/**
 * A small Git repository that stands for the package at one release target, and a Composer channel that serves it.
 * The release and published verification tests share it. Everything lives in one temporary directory.
 */
final class ReleaseFixture
{
    public const string PACKAGE = 'maatify/php-exchange-rates';

    /** The source repository the manifest of the fixture names, and its channel with it. */
    public const string SOURCE = 'https://github.com/example/fixture';

    public readonly string $root;
    public readonly string $repository;

    public function __construct(public readonly string $target = '1.0.0-rc.1')
    {
        $this->root       = sys_get_temp_dir() . '/exchange-rates-release-' . bin2hex(random_bytes(6));
        $this->repository = $this->root . '/package';
        mkdir($this->repository, 0o700, true);

        foreach (self::files($target) as $path => $content) {
            $this->write($path, $content);
        }
        $this->git('init', '--quiet', '--initial-branch=main');
    }

    /** @return array<string, string> a tree that passes the mechanical checks for $target */
    private static function files(string $target): array
    {
        $manifest = [
            'name'        => self::PACKAGE,
            'description' => 'Fixture of the release verification.',
            'type'        => 'library',
            'license'     => 'proprietary',
            'support'     => ['source' => self::SOURCE],
            'autoload'    => ['psr-4' => ['Maatify\ExchangeRates\\' => 'src/']],
            'require'     => ['php' => '^8.4'],
        ];

        return [
            'composer.json'                       => json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            'README.md'                           => "# Exchange Rates {$target}\n\nAfter publication, install with `composer require " . self::PACKAGE . ":{$target}`.\n\nSee [the guide](docs/guides/USAGE_GUIDE.md).\n",
            'CHANGELOG.md'                        => "# Changelog\n\n## [{$target}]\n\n- A change of the release.\n",
            'SECURITY.md'                         => "Status: {$target} is a release target. Stable support starts after publication.\n",
            'CONTRIBUTING.md'                     => "# Contributing\n",
            'CODE_OF_CONDUCT.md'                  => "# Code of Conduct\n",
            'LICENSE'                             => "Proprietary.\n",
            'llms.txt'                            => "# Package\n\n- [Readme](README.md)\n",
            'EXCHANGE_RATES_PACKAGE_REFERENCE.md' => "# Reference\n",
            'docs/guides/USAGE_GUIDE.md'          => "# Usage\n",
            'src/Rate.php'                        => "<?php\n",
            'schema/01_rates.sql'                 => "CREATE TABLE rates (id INT);\n",
            'examples/01-first.php'               => "<?php\n",
            'tests/RateTest.php'                  => "<?php\n",
            'AGENTS.md'                           => "# Instructions\n",
            '.agents/skills/one/SKILL.md'         => "# Skill\n",
            'docs/decisions/DECISIONS_INDEX.md'   => "# Decisions\n",
            '.gitattributes'                      => "/AGENTS.md export-ignore\n/.agents export-ignore\n/docs/decisions export-ignore\n",
            '.gitignore'                          => "/vendor/\n",
        ];
    }

    /** A new fixture with the same repository, history and files. */
    public function copy(): self
    {
        $copy = new self($this->target);
        self::removeTree($copy->root);
        self::copyTree($this->root, $copy->root);

        return $copy;
    }

    private static function copyTree(string $from, string $to): void
    {
        if (is_dir($from)) {
            mkdir($to, 0o700);
            foreach (array_diff((array) scandir($from), ['.', '..']) as $entry) {
                self::copyTree($from . '/' . $entry, $to . '/' . $entry);
            }
        } else {
            copy($from, $to);
        }
    }

    public function path(string $path): string
    {
        return $this->repository . '/' . $path;
    }

    public function write(string $path, string $content): void
    {
        $file = $this->path($path);
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0o700, true);
        }
        file_put_contents($file, $content);
    }

    public function append(string $path, string $content): void
    {
        $this->write($path, (string) file_get_contents($this->path($path)) . $content);
    }

    public function replace(string $path, string $search, string $replacement): void
    {
        $this->write($path, str_replace($search, $replacement, (string) file_get_contents($this->path($path))));
    }

    public function delete(string $path): void
    {
        unlink($this->path($path));
    }

    /** @return string the SHA of a commit of everything in the repository */
    public function commit(): string
    {
        $this->git('add', '--all', '--force');
        $this->git('commit', '--quiet', '--allow-empty', '--message=state');

        return $this->head();
    }

    public function head(): string
    {
        return trim($this->git('rev-parse', 'HEAD'));
    }

    public function git(string ...$arguments): string
    {
        [$status, $output] = $this->run(
            ['git', '-c', 'core.attributesFile=/dev/null', '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', ...array_values($arguments)],
            ['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_ATTR_NOSYSTEM' => '1'],
        );
        if ($status !== 0) {
            throw new \RuntimeException('git failed: ' . $output);
        }

        return $output;
    }

    /**
     * A Composer repository in the directory "channel" that serves one version of the package: a dist archive of
     * $archived and the source repository of the manifest. $change alters the entry the channel publishes.
     *
     * @param (\Closure(array<string, mixed>): array<string, mixed>)|null $change
     *
     * @return string the URL of the channel
     */
    public function channel(string $sha, ?string $archived = null, ?\Closure $change = null): string
    {
        $channel = $this->root . '/channel';
        if (! is_dir($channel)) {
            mkdir($channel, 0o700);
        }
        $this->git('archive', '--format=zip', '--output=' . $channel . '/package.zip', $archived ?? $sha);

        $entry = [
            'name'    => self::PACKAGE,
            'version' => 'v' . $this->target,
            'dist'    => ['type' => 'zip', 'url' => 'file://' . $channel . '/package.zip', 'reference' => $sha],
            'source'  => ['type' => 'git', 'url' => self::SOURCE, 'reference' => $sha],
            'require' => ['php' => '^8.4'],
        ];
        if ($change !== null) {
            $entry = $change($entry);
        }
        file_put_contents(
            $channel . '/packages.json',
            json_encode(['packages' => [self::PACKAGE => ['v' . $this->target => $entry]]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );

        return 'file://' . $channel;
    }

    /**
     * Runs a script of the package the way its users run it.
     *
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     *
     * @return array{int, string} the exit code and all that was written
     */
    public function script(string $script, array $arguments, array $environment = []): array
    {
        return $this->run([PHP_BINARY, dirname(__DIR__, 2) . '/scripts/' . $script, ...$arguments], $environment);
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     *
     * @return array{int, string}
     */
    private function run(array $command, array $environment): array
    {
        $output = $this->root . '/output.log';
        file_put_contents($output, '');
        // The GIT_DIR and its like of a Git hook would point the fixture at the repository the tests run from.
        $inherited = array_filter(getenv(), static fn(string $name): bool => ! str_starts_with($name, 'GIT_'), ARRAY_FILTER_USE_KEY);
        $process   = proc_open($command, [['null'], ['file', $output, 'a'], ['file', $output, 'a']], $pipes, $this->repository, $environment + $inherited);
        if ($process === false) {
            throw new \RuntimeException('Could not start ' . $command[0]);
        }
        $status = proc_close($process);

        return [$status, (string) file_get_contents($output)];
    }

    public function remove(): void
    {
        self::removeTree($this->root);
    }

    private static function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeTree($path . '/' . $entry);
            }
        }
        rmdir($path);
    }
}
