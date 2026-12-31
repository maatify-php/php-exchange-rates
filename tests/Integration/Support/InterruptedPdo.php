<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Support;

use PDO;
use PDOStatement;

/**
 * A real connection that runs an action just before it prepares one chosen
 * statement. It lets a test place the work of a second connection exactly
 * between two steps of the first, with no timing involved.
 */
final class InterruptedPdo extends PDO
{
    private string $pattern = '';
    private ?\Closure $action = null;
    private ?\Closure $beforeCommit = null;

    /** @var list<string> every statement prepared on this connection, in order */
    public array $prepared = [];

    /** @param \Closure(): mixed $action */
    public function runBefore(string $statement, \Closure $action): void
    {
        $this->pattern = '/' . preg_quote($statement, '/') . '/';
        $this->action  = $action;
    }

    /**
     * Before the statement that takes the first lock on a row: a locking read, or a write without one.
     *
     * @param \Closure(): mixed $action
     */
    public function runBeforeTheFirstRowLock(\Closure $action): void
    {
        $this->pattern = '/FOR UPDATE|^\s*(?:INSERT|UPDATE)\b/';
        $this->action  = $action;
    }

    /** @param \Closure(): mixed $action */
    public function runBeforeTheCommit(\Closure $action): void
    {
        $this->beforeCommit = $action;
    }

    public function exec(string $statement): int|false
    {
        if ($this->beforeCommit !== null && str_starts_with($statement, 'COMMIT')) {
            $action             = $this->beforeCommit;
            $this->beforeCommit = null;
            $action();
        }

        return parent::exec($statement);
    }

    public function commit(): bool
    {
        if ($this->beforeCommit !== null) {
            $action             = $this->beforeCommit;
            $this->beforeCommit = null;
            $action();
        }

        return parent::commit();
    }

    /** @param array<int, mixed> $options */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared[] = $query;
        if ($this->action !== null && preg_match($this->pattern, $query) === 1) {
            $action       = $this->action;
            $this->action = null;
            $action();
        }

        return parent::prepare($query, $options);
    }
}
