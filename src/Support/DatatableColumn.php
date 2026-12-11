<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Search / filter target already approved by DatatableColumnGuard.
 */
final readonly class DatatableColumn
{
    public function __construct(
        public ?string $relation,
        public string $column,
    ) {}

    /**
     * Related columns are qualified: inside an EXISTS subquery an unqualified name the related table
     * lacks resolves to the outer table, which would expose columns hidden on the outer model.
     *
     * @param  Builder  $query
     * @param  Closure(Builder, string): Builder  $constraint
     */
    public function constrain(Builder $query, Closure $constraint): void
    {
        if ($this->relation === null) {
            $constraint($query, $this->column);

            return;
        }

        $query->whereHas(
            $this->relation,
            fn (Builder $related): Builder => $constraint($related, $related->qualifyColumn($this->column)),
        );
    }
}
