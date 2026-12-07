<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side pagination. At 100k applications no list may load everything,
 * so every index page goes through this.
 */
final class Paginator
{
    public array $rows;
    public int $total;
    public int $page;
    public int $perPage;
    public int $pages;

    private function __construct(array $rows, int $total, int $page, int $perPage)
    {
        $this->rows    = $rows;
        $this->total   = $total;
        $this->page    = $page;
        $this->perPage = $perPage;
        $this->pages   = max(1, (int) ceil($total / max(1, $perPage)));
    }

    /**
     * @param string $countSql SELECT COUNT(*) ... with the same WHERE clause
     * @param string $rowsSql  SELECT ... without LIMIT
     */
    public static function make(string $countSql, string $rowsSql, array $params, int $page, ?int $perPage = null): self
    {
        $perPage = $perPage ?? (int) Config::get('pagination.per_page', 20);
        $total   = (int) Database::scalar($countSql, $params);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min(max(1, $page), $pages);
        $offset  = ($page - 1) * $perPage;
        // LIMIT/OFFSET are integers computed here, never user strings
        $rows = Database::select($rowsSql . sprintf(' LIMIT %d OFFSET %d', $perPage, $offset), $params);
        return new self($rows, $total, $page, $perPage);
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : (($this->page - 1) * $this->perPage) + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }
}
