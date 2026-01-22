<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'description',
        'database_type',
        'settings',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    /**
     * Get the user that owns the project.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the tables for the project.
     */
    public function tables(): HasMany
    {
        return $this->hasMany(SchemaTable::class);
    }

    /**
     * Get the relationships for the project.
     */
    public function relationships(): HasMany
    {
        return $this->hasMany(SchemaRelationship::class);
    }

    /**
     * Get the complete schema with all tables, columns, and relationships.
     */
    public function getFullSchema(): array
    {
        $this->load(['tables.columns', 'tables.indexes', 'relationships']);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'database_type' => $this->database_type,
            'tables' => $this->tables->map(function ($table) {
                return [
                    'id' => $table->id,
                    'name' => $table->name,
                    'comment' => $table->comment,
                    'position' => $table->position,
                    'color' => $table->color,
                    'columns' => $table->columns->map(function ($column) {
                        return [
                            'id' => $column->id,
                            'name' => $column->name,
                            'type' => $column->type,
                            'length' => $column->length,
                            'nullable' => $column->nullable,
                            'default_value' => $column->default_value,
                            'is_primary_key' => $column->is_primary_key,
                            'is_unique' => $column->is_unique,
                            'is_auto_increment' => $column->is_auto_increment,
                            'is_unsigned' => $column->is_unsigned,
                            'comment' => $column->comment,
                            'order' => $column->order,
                        ];
                    })->toArray(),
                    'indexes' => $table->indexes->map(function ($index) {
                        return [
                            'id' => $index->id,
                            'name' => $index->name,
                            'type' => $index->type,
                            'columns' => $index->columns,
                        ];
                    })->toArray(),
                ];
            })->toArray(),
            'relationships' => $this->relationships->map(function ($rel) {
                return [
                    'id' => $rel->id,
                    'from_table_id' => $rel->from_table_id,
                    'to_table_id' => $rel->to_table_id,
                    'from_column_id' => $rel->from_column_id,
                    'to_column_id' => $rel->to_column_id,
                    'type' => $rel->type,
                    'name' => $rel->name,
                    'on_delete' => $rel->on_delete,
                    'on_update' => $rel->on_update,
                ];
            })->toArray(),
        ];
    }
}
