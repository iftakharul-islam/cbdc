<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemaRelationship extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'schema_relationships';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'project_id',
        'from_table_id',
        'to_table_id',
        'from_column_id',
        'to_column_id',
        'type',
        'name',
        'on_delete',
        'on_update',
    ];

    /**
     * Get the project that owns the relationship.
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the source table.
     */
    public function fromTable(): BelongsTo
    {
        return $this->belongsTo(SchemaTable::class, 'from_table_id');
    }

    /**
     * Get the target table.
     */
    public function toTable(): BelongsTo
    {
        return $this->belongsTo(SchemaTable::class, 'to_table_id');
    }

    /**
     * Get the source column.
     */
    public function fromColumn(): BelongsTo
    {
        return $this->belongsTo(SchemaColumn::class, 'from_column_id');
    }

    /**
     * Get the target column.
     */
    public function toColumn(): BelongsTo
    {
        return $this->belongsTo(SchemaColumn::class, 'to_column_id');
    }

    /**
     * Get a human-readable description of the relationship.
     */
    public function getDescriptionAttribute(): string
    {
        $this->load(['fromTable', 'toTable', 'fromColumn', 'toColumn']);
        
        return sprintf(
            '%s.%s → %s.%s (%s)',
            $this->fromTable->name ?? 'unknown',
            $this->fromColumn->name ?? 'unknown',
            $this->toTable->name ?? 'unknown',
            $this->toColumn->name ?? 'unknown',
            $this->type
        );
    }
}
