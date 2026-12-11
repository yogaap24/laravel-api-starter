<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Kindharika\ApiStarter\Exceptions\InvalidDatatableColumnException;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Decides whether a column name taken from the query string may reach the query builder.
 *
 * Invariant: no model method is invoked by name until its declared return type proves it is a
 * relation. Eloquent forwards any other name ("truncate", "delete") to the model or its query.
 */
final class DatatableColumnGuard
{
    private const IDENTIFIER = '/\A[A-Za-z_][A-Za-z0-9_]*\z/';

    private const COLUMN = '/\A([A-Za-z_][A-Za-z0-9_]*)(?:->[A-Za-z_][A-Za-z0-9_]*)*\z/';

    public function __construct(private readonly Model $model) {}

    /**
     * Approve a search / filter name: "column", "column->key" or "relation.nested.column".
     *
     * @throws InvalidDatatableColumnException
     */
    public function searchable(string $name): DatatableColumn
    {
        if (! str_contains($name, '.')) {
            $this->assertColumn($this->model, $name, $name);

            return new DatatableColumn(null, $name);
        }

        $relation = Str::camel(Str::beforeLast($name, '.'));
        $column = Str::afterLast($name, '.');
        $this->assertColumn($this->relatedModel($relation, $name), $column, $name);

        return new DatatableColumn($relation, $column);
    }

    /**
     * Approve a sort / date name: "column", "column->key" or either one prefixed with the model's own table.
     *
     * @throws InvalidDatatableColumnException
     */
    public function sortable(string $name): string
    {
        $ownTable = $this->model->getTable() . '.';
        $this->assertColumn($this->model, str_starts_with($name, $ownTable) ? substr($name, strlen($ownTable)) : $name, $name);

        return $name;
    }

    /**
     * Hidden columns are compared case-insensitively because SQL column names are.
     *
     * @throws InvalidDatatableColumnException
     */
    private function assertColumn(Model $model, string $column, string $requested): void
    {
        $matched = preg_match(self::COLUMN, $column, $parts) === 1;

        if (! $matched || in_array(strtolower($parts[1]), array_map('strtolower', $model->getHidden()), true)) {
            throw InvalidDatatableColumnException::forColumn($requested);
        }
    }

    /**
     * @throws InvalidDatatableColumnException
     */
    private function relatedModel(string $path, string $requested): Model
    {
        $model = $this->model;

        foreach (explode('.', $path) as $segment) {
            if (! $this->isRelation($model, $segment)) {
                throw InvalidDatatableColumnException::forColumn($requested);
            }

            $relation = Relation::noConstraints(static fn () => $model->{$segment}());

            // A MorphTo has no single related model, so its hidden columns cannot be checked.
            if (! $relation instanceof Relation || $relation instanceof MorphTo) {
                throw InvalidDatatableColumnException::forColumn($requested);
            }

            $model = $relation->getRelated();
        }

        return $model;
    }

    /**
     * Untyped relation methods are refused: running one is the only way to learn what it does.
     */
    private function isRelation(Model $model, string $name): bool
    {
        if (preg_match(self::IDENTIFIER, $name) !== 1) {
            return false;
        }

        if (! method_exists($model, $name)) {
            return $model->relationResolver($model::class, $name) !== null;
        }

        $method = new ReflectionMethod($model, $name);
        $type = $method->getReturnType();

        return $method->isPublic()
            && ! $method->isStatic()
            && $method->getNumberOfRequiredParameters() === 0
            && $type instanceof ReflectionNamedType
            && is_a($type->getName(), Relation::class, true);
    }
}
