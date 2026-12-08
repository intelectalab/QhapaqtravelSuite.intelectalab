<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

final readonly class TrashEntry
{
    public function __construct(
        public string $table,
        public string $module,
        public array $labelColumns,
        public string $permission,
        public array $uniqueColumns = [],
        public array $parents = [],
        public ?string $detailHref = null,
        public bool $versioned = false,
    ) {}

    public function labelSql(string $alias = 't'): string
    {
        $parts = array_map(fn (string $column): string => str_contains($column, '(') ? $column : "{$alias}.{$column}", $this->labelColumns);

        return 'concat_ws(\' · \', '.implode(', ', $parts).')';
    }

    public function keySql(string $alias = 't'): string
    {
        $first = $this->labelColumns[0];

        return str_contains($first, '(') ? $first : "{$alias}.{$first}";
    }
}
