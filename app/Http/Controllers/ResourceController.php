<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\HttpKernel\Exception\HttpException;

abstract class ResourceController extends Controller
{
    protected int $process = 0;

    protected bool $skipAuthorization = false;

    protected function skipAuthorization(): void
    {
        $this->skipAuthorization = true;
    }

    protected function can(string $ability): void
    {
        if (empty($this->process)) {
            return;
        }

        if ($this->skipAuthorization) {
            return;
        }

        $this->authorize($ability, [$this->process]);
    }

    protected function newCollection($resources): JsonResource
    {
        return JsonResource::collection($resources);
    }

    protected function newResource($resource): JsonResource
    {
        return JsonResource::make($resource);
    }

    protected function columns(Request $request, Builder $query): void
    {
        $columns = $request->query('only');

        if (empty($columns)) {
            return;
        }

        $columns = explode(',', $request->query('only'));
        $columns[] = $query->getModel()->getKeyName();

        $this->includeColumns($columns, $query);
    }

    protected function include(Request $request, Builder $query): void
    {
        $include = $request->query('include');
        $include = explode('|', $include);
        $include = array_filter($include);
        $include = array_unique($include);

        foreach ($include as $string) {
            [$relation, $columns] = explode(':', $string . ':');

            if (!$this->isRelationPath($query->getModel(), $relation)) {
                throw new HttpException(422, 'Relacionamento inválido.');
            }

            $query->with([
                $relation => function ($query) use ($columns) {
                    if ($columns) {
                        $columns = explode(',', $columns);
                        $columns[] = $query instanceof BelongsTo ? $query->getOwnerKeyName() : $query->getForeignKeyName();

                        $this->includeColumns($columns, $query);
                    }
                },
            ]);
        }
    }

    protected function order(Request $request, Builder $query): void
    {
        $order = $request->query('order');
        if (empty($order)) {
            return;
        }

        $columns = array_filter(explode('|', $order));

        $columns = array_map(static function ($columns) {
            return array_filter(explode(',', $columns));
        }, $columns);

        foreach ($columns as $column) {
            $name = $column[0] ?? '';
            $direction = strtolower($column[1] ?? 'asc');

            if (!$this->isColumnName($name) || !in_array($direction, ['asc', 'desc'], true)) {
                throw new HttpException(422, 'Ordenação inválida.');
            }

            $query->orderBy($name, $direction);
        }
    }

    protected function includeColumns(array $columns, $query): void
    {
        $columns = array_unique($columns);
        $columns = array_filter($columns);
        $columns = array_map('trim', $columns);

        foreach ($columns as $column) {
            if (!$this->isColumnName($column)) {
                throw new HttpException(422, 'Coluna inválida.');
            }
        }

        $query->select($columns);
    }

    /**
     * Só identificadores simples. "->" (caminho JSON) e aspas são montados no
     * SQL sem escape pelo grammar do PostgreSQL.
     */
    private function isColumnName(string $column): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column) === 1;
    }

    /**
     * O Eloquent executa $model->{$nome}() para montar o eager load, então
     * o nome precisa ser de um método que devolve Relation (senão
     * include=truncate, por exemplo, esvazia a tabela).
     */
    private function isRelationPath(Model $model, string $path): bool
    {
        if ($path === '') {
            return false;
        }

        foreach (explode('.', $path) as $name) {
            if (!$this->isRelationMethod($model, $name)) {
                return false;
            }

            $model = $model->newInstance()->{$name}()->getRelated();
        }

        return true;
    }

    private function isRelationMethod(Model $model, string $name): bool
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1 || !method_exists($model, $name)) {
            return false;
        }

        $method = new ReflectionMethod($model, $name);

        if (!$method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
            return false;
        }

        $type = $method->getReturnType();

        return $type instanceof ReflectionNamedType
            && !$type->isBuiltin()
            && is_a($type->getName(), Relation::class, true);
    }

    protected function filter(Builder $builder, Request $request): void
    {
        if (method_exists($builder, 'filter')) {
            $builder->filter($request->except('only', 'include', 'order', 'page'));
        }
    }

    public function all(Model $model, Request $request): JsonResource
    {
        $this->can('view');

        $query = $model->newQuery();

        $this->columns($request, $query);
        $this->include($request, $query);
        $this->order($request, $query);

        $page = $request->query('page', 1);
        $show = $request->query('show', $query->getModel()->getPerPage());

        $this->filter($query, $request);

        return $this->newCollection(
            $query->paginate($show, page: $page)
        );
    }

    public function post(Model $model, Request $request): JsonResource
    {
        $this->can('modify');

        $model->fill($request->all());

        $this->validation($model, $this->createRules($model, $request));

        $model->saveOrFail();

        return $this->newResource($model);
    }

    public function get(Model|int $model, Request $request, ?string $class = null): JsonResource
    {
        $this->can('view');

        if ($model instanceof Model) {
            $id = $model->id;
            $query = $model->newQuery();
        } else {
            $id = $model;
            $query = (new $class)->newQuery();
        }

        $this->columns($request, $query);
        $this->include($request, $query);
        $model = $query->findOrFail($id);

        return $this->newResource($model);
    }

    public function put(Model $model, Request $request): JsonResource
    {
        return $this->patch($model, $request);
    }

    public function patch(Model $model, Request $request): JsonResource
    {
        $this->can('modify');

        $model->fill($request->all());

        $this->validation($model, $this->updateRules($model, $request));

        $model->saveOrFail();

        return $this->newResource($model);
    }

    public function delete(Model $model, Request $request): JsonResource
    {
        $this->can('remove');

        $this->validation($model, $this->deleteRules($model, $request));

        $model->delete();

        return $this->newResource($model);
    }

    protected function validation(Model $model, array $rules)
    {
        $validator = Validator::make(
            Arr::wrap($model),
            [$rules]
        );

        $validator->validate();
    }

    protected function rules(Model $model, Request $request): array
    {
        return [];
    }

    protected function updateRules(Model $model, Request $request)
    {
        return $this->rules($model, $request);
    }

    protected function createRules(Model $model, Request $request)
    {
        return $this->rules($model, $request);
    }

    protected function deleteRules(Model $model, Request $request)
    {
        return $this->rules($model, $request);
    }
}
