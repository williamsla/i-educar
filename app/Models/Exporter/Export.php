<?php

namespace App\Models\Exporter;

use App\Exports\EloquentExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @property array<int, string> $fillable
 * @property Model $model
 * @property array<int, string>  $fields
 * @property array<int, array>  $filters
 */
class Export extends Model
{
    protected $table = 'export';

    protected $fillable = [
        'user_id',
        'model',
        'fields',
        'url',
        'hash',
        'filename',
        'filters',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'fields' => 'json',
        'filters' => 'json',
    ];

    /**
     * @return array<int, Model>
     */
    public function getAllowedExports()
    {
        return [
            1 => new Enrollment,
            2 => new Student,
            3 => new Teacher,
            4 => new SocialAssistance,
            5 => new Stage,
            6 => new Employee,
        ];
    }

    /**
     * @param int $code
     * @return mixed
     */
    public function getExportByCode($code)
    {
        return $this->getAllowedExports()[$code] ?? new Student;
    }

    /**
     * @return EloquentExporter
     */
    public function getExporter()
    {
        return new EloquentExporter($this);
    }

    /**
     * @return Model
     */
    public function newExportModel()
    {
        $model = $this->model;

        if (!$this->isAllowedModel($model)) {
            throw new InvalidArgumentException('Exportação inválida.');
        }

        return new $model;
    }

    public function isAllowedModel(mixed $model): bool
    {
        if (!is_string($model)) {
            return false;
        }

        foreach ($this->getAllowedExports() as $export) {
            if ($export::class === $model) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    public function allowedFields(string $model): array
    {
        if (!$this->isAllowedModel($model)) {
            return [];
        }

        return collect((new $model)->getExportedColumnsByGroup())
            ->flatMap(static fn ($columns) => array_keys($columns))
            ->values()
            ->all();
    }

    /**
     * @return Builder<Model>
     */
    public function newExportQueryBuilder()
    {
        return $this->newExportModel()->newQuery();
    }

    /**
     * @return Builder<Model>
     */
    public function getExportQuery()
    {
        $select = [];
        $relations = [];
        $allowedFields = $this->allowedFields((string) $this->model);

        foreach ($this->fields as $field) {
            if (!in_array($field, $allowedFields, true)) {
                continue;
            }

            if (!Str::contains($field, '.')) {
                $select[] = $field;

                continue;
            }

            [$relation, $column] = explode('.', $field);

            $relations[$relation][] = $column;
        }

        $query = $this->newExportQueryBuilder()->select($select);

        foreach ($relations as $relation => $columns) {
            $query->{$relation}($columns);
        }

        /** @var Builder<Model> $query */
        $this->applyFilters($query);

        return $query;
    }

    /**
     * @param Builder<Model> $query
     */
    /**
     * O SQL sai por toSql() e é executado sem bindings, por isso os valores
     * são convertidos para inteiro antes de entrar na string.
     */
    public function applyFilters(Builder $query): void
    {
        foreach ($this->filters ?? [] as $filter) {
            $column = $filter['column'] ?? '';
            $operator = $filter['operator'] ?? '';
            $values = $this->integerValues($filter['value'] ?? null);

            if (preg_match('/^[a-z_][a-z0-9_]*\.[a-z_][a-z0-9_]*$/', $column) !== 1) {
                throw new InvalidArgumentException('Filtro de exportação inválido.');
            }

            if ($values === []) {
                $query->whereRaw('1 = 0');

                continue;
            }

            switch ($operator) {
                case '=':
                    $query->whereRaw("{$column} = {$values[0]}");

                    break;
                case 'in':
                    $query->whereRaw("{$column} in (" . implode(', ', $values) . ')');

                    break;
                case '@>':
                    $query->where(function ($q) use ($column, $values) {
                        foreach ($values as $value) {
                            $q->orWhereRaw("{$column} @> ('{{$value}}')");
                        }
                    });

                    break;
                default:
                    throw new InvalidArgumentException('Filtro de exportação inválido.');
            }
        }
    }

    /**
     * @return array<int, int>
     */
    private function integerValues(mixed $value): array
    {
        if ($value instanceof Collection) {
            $value = $value->all();
        }

        $values = [];
        foreach ((array) $value as $item) {
            if (is_int($item) || (is_string($item) && preg_match('/^-?[0-9]+$/', $item) === 1)) {
                $values[] = (int) $item;
            }
        }

        return $values;
    }
}
