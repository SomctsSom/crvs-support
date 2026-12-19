<?php
declare(strict_types=1);

namespace App\Core;

final class Paginator
{
    public int $page;
    public int $perPage;
    public int $total;
    public int $pages;

    public function __construct(int $total, int $perPage = 25)
    {
        $this->total = $total;
        $this->perPage = $perPage;
        $this->pages = max(1, (int) ceil($total / $perPage));
        $p = (int) ($_GET['page'] ?? 1);
        $this->page = min(max(1, $p), $this->pages);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function sql(): string
    {
        return ' LIMIT ' . $this->perPage . ' OFFSET ' . $this->offset();
    }

    public function links(): string
    {
        if ($this->pages <= 1) {
            return '<p class="pager-info">' . $this->total . ' ' . ($this->total === 1 ? 'record' : 'records') . '</p>';
        }
        $q = $_GET;
        $html = '<nav class="pager" aria-label="Pages"><span class="pager-info">' . $this->total . ' records · page ' . $this->page . ' of ' . $this->pages . '</span>';
        if ($this->page > 1) {
            $q['page'] = $this->page - 1;
            $html .= '<a class="btn small" href="' . e(url(current_path()) . '?' . http_build_query($q)) . '">Previous</a>';
        }
        if ($this->page < $this->pages) {
            $q['page'] = $this->page + 1;
            $html .= '<a class="btn small" href="' . e(url(current_path()) . '?' . http_build_query($q)) . '">Next</a>';
        }
        return $html . '</nav>';
    }
}
