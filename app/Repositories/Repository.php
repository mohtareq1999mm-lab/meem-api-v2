<?php

namespace App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Thin Eloquent repository (ADR 0024).
 *
 * Replaces prettus/l5-repository with the smallest call surface the legacy
 * accounts code actually uses. with() returns a plain Eloquent Builder, so
 * the legacy controller flow ($repository->with([...])->where(...)->paginate(...)
 * ->withQueryString()) stays native Laravel, line for line.
 */
abstract class Repository
{
    /**
     * The fully qualified model class this repository serves.
     */
    abstract public function model(): string;

    protected function newQuery(): Builder
    {
        return $this->model()::query();
    }

    public function with($relations): Builder
    {
        return $this->newQuery()->with($relations);
    }

    /**
     * Legacy prettus where() followed by get()/find(): a plain Eloquent where on a fresh query.
     */
    public function where($column, $operator = null, $value = null): Builder
    {
        return $this->newQuery()->where(...func_get_args());
    }

    public function find($id, $columns = ['*'])
    {
        return $this->newQuery()->find($id, $columns);
    }

    public function findOrFail($id, $columns = ['*'])
    {
        return $this->newQuery()->findOrFail($id, $columns);
    }

    public function create(array $attributes): Model
    {
        return $this->newQuery()->create($attributes);
    }

    /**
     * Legacy quirk ported as-is: the legacy BaseRepository shadows $columns
     * with ['*'], so the parameter is ignored and all columns are selected.
     */
    public function findOneByField($field, $value = null, $columns = ['*'])
    {
        return $this->newQuery()->where($field, $value)->first();
    }

    public function findOneWhere(array $where, $columns = ['*'])
    {
        return $this->newQuery()->where($where)->first($columns);
    }
}
