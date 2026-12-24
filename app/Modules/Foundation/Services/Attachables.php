<?php

namespace App\Modules\Foundation\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The record types other modules can point at by alias: they may own files, and their change history shows beside
 * their sheet. A module registers its own (alias, model, who may view, who may manage), so Foundation never has to
 * know another module's classes.
 */
final class Attachables
{
    /** @var array<string, array{model: class-string<Model>, view: string, manage: string}> */
    private array $types = [];

    /** @param  class-string<Model>  $model */
    public function register(string $alias, string $model, string $view, string $manage): void
    {
        $this->types[$alias] = ['model' => $model, 'view' => $view, 'manage' => $manage];
        Relation::morphMap([$alias => $model]);
    }

    public function has(string $alias): bool
    {
        return isset($this->types[$alias]);
    }

    /** @return list<string> */
    public function aliases(): array
    {
        return array_keys($this->types);
    }

    public function find(string $alias, int $id): ?Model
    {
        return isset($this->types[$alias]) ? $this->types[$alias]['model']::query()->find($id) : null;
    }

    /** @return class-string<Model>|null */
    public function model(string $alias): ?string
    {
        return $this->types[$alias]['model'] ?? null;
    }

    public function viewPermission(string $alias): ?string
    {
        return $this->types[$alias]['view'] ?? null;
    }

    public function managePermission(string $alias): ?string
    {
        return $this->types[$alias]['manage'] ?? null;
    }
}
