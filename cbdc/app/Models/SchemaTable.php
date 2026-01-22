<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchemaTable extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'schema_tables';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'project_id',
        'name',
        'comment',
        'position',
        'color',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'array',
        ];
    }

    /**
     * Get the project that owns the table.
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the columns for the table.
     */
    public function columns(): HasMany
    {
        return $this->hasMany(SchemaColumn::class)->orderBy('order');
    }

    /**
     * Get the indexes for the table.
     */
    public function indexes(): HasMany
    {
        return $this->hasMany(SchemaIndex::class);
    }

    /**
     * Get the outgoing relationships from this table.
     */
    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(SchemaRelationship::class, 'from_table_id');
    }

    /**
     * Get the incoming relationships to this table.
     */
    public function incomingRelationships(): HasMany
    {
        return $this->hasMany(SchemaRelationship::class, 'to_table_id');
    }

    /**
     * Get the primary key column(s) for this table.
     */
    public function getPrimaryKeyColumns()
    {
        return $this->columns()->where('is_primary_key', true)->get();
    }
}
