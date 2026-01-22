<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchemaColumn extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'schema_columns';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'schema_table_id',
        'name',
        'type',
        'length',
        'nullable',
        'default_value',
        'is_primary_key',
        'is_unique',
        'is_auto_increment',
        'is_unsigned',
        'comment',
        'order',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nullable' => 'boolean',
            'is_primary_key' => 'boolean',
            'is_unique' => 'boolean',
            'is_auto_increment' => 'boolean',
            'is_unsigned' => 'boolean',
            'order' => 'integer',
        ];
    }

    /**
     * Get the table that owns the column.
     */
    public function schemaTable(): BelongsTo
    {
        return $this->belongsTo(SchemaTable::class);
    }

    /**
     * Get the relationships where this column is the foreign key.
     */
    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(SchemaRelationship::class, 'from_column_id');
    }

    /**
     * Get the relationships where this column is the referenced key.
     */
    public function incomingRelationships(): HasMany
    {
        return $this->hasMany(SchemaRelationship::class, 'to_column_id');
    }

    /**
     * Get the full type string (e.g., "varchar(255)", "decimal(10,2)")
     */
    public function getFullTypeAttribute(): string
    {
        $type = $this->type;
        
        if ($this->length) {
            $type .= "({$this->length})";
        }
        
        if ($this->is_unsigned) {
            $type .= ' UNSIGNED';
        }
        
        return $type;
    }
}
