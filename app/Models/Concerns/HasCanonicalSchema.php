<?php
namespace App\Models\Concerns;

use LogicException;
use Illuminate\Support\Str;

/** SQL migrations own storage; this trait supplies consistent Eloquent metadata. */
trait HasCanonicalSchema
{
    public function canonicalSchema(): array
    {
        return CanonicalSchema::table($this->getTable());
    }

    public function initializeHasCanonicalSchema(): void
    {
        $columns = $this->canonicalSchema()['columns'];
        $this->incrementing = false;
        $this->keyType = 'string';
        $this->timestamps = $this->timestamps && (isset($columns['created_at']) || isset($columns['updated_at']));
        foreach ($this->canonicalSchema()['constraints'] as $constraint) {
            if ($constraint['kind'] === 'p') $this->primaryKey = $constraint['columns'][0];
        }
        $casts = [];
        foreach ($columns as $name => $column) {
            $type = $column['type'];
            if ($type === 'boolean') $casts[$name] = 'boolean';
            elseif ($type === 'integer') $casts[$name] = 'integer';
            elseif ($type === 'jsonb') $casts[$name] = 'array';
            elseif ($type === 'date') $casts[$name] = 'date';
            elseif (str_starts_with($type, 'timestamp ')) $casts[$name] = 'datetime';
            elseif (preg_match('/^numeric\(\d+,(\d+)\)$/', $type, $match)) $casts[$name] = 'decimal:'.$match[1];
        }
        // SQL precision and storage types take precedence over stale hand-written casts.
        $this->casts = array_merge($this->casts, $casts);
        foreach (array_keys($this->casts) as $column) {
            if (!isset($columns[$column])) unset($this->casts[$column]);
        }
    }

    public static function bootHasCanonicalSchema(): void
    {
        $guardCompositeWrite = function ($model) {
            foreach ($model->canonicalSchema()['constraints'] as $constraint) {
                if ($constraint['kind'] === 'p' && count($constraint['columns']) > 1) {
                    throw new LogicException('Composite-key records must be changed through canonical SQL commands.');
                }
            }
        };
        static::saving($guardCompositeWrite);
        static::deleting($guardCompositeWrite);
        static::creating(function ($model) {
            $columns = $model->canonicalSchema()['columns'];
            $key = $model->getKeyName();
            if (($columns[$key]['type'] ?? null) === 'uuid' && !$model->getKey()) {
                $model->setAttribute($key, (string) Str::uuid());
            }
        });
    }

    public function getCreatedAtColumn()
    {
        return isset($this->canonicalSchema()['columns']['created_at']) ? 'created_at' : null;
    }

    public function getUpdatedAtColumn()
    {
        return isset($this->canonicalSchema()['columns']['updated_at']) ? 'updated_at' : null;
    }

    public function getAuthPasswordName()
    {
        return 'password_hash';
    }
}
