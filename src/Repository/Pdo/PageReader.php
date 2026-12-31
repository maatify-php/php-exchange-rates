<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use Maatify\PhpPersistence\Pagination\Repository\PdoPaginator;
use PDO;

/**
 * Reads one page of a list, in the form every list of the package answers with.
 *
 * @internal
 */
final readonly class PageReader
{
    public function __construct(private PDO $pdo, private PaginationConfig $config) {}

    /**
     * @template T of object
     * @param  callable(array<string, mixed>): T $mapper
     * @return array{data: list<T>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     */
    public function read(PdoPaginationQueryDescriptor $query, int $page, int $perPage, callable $mapper): array
    {
        $page   = max(1, $page);
        $result = (new PdoPaginator())->paginate($this->pdo, $query, new PageRequest($page, $perPage), $this->config, $mapper);

        return [
            // For a page after the last one the paginator gives the first page. The lists of the package give an empty one.
            'data'       => $result->page === $page ? $result->data : [],
            'pagination' => [
                'page'     => $page,
                'per_page' => $result->perPage,
                'total'    => $result->total,
                'filtered' => $result->filtered,
            ],
        ];
    }
}
