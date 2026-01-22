<?php

namespace App\Services;

use App\Models\Project;

class ExportService
{
    /**
     * Export project schema to SQL.
     */
    public function toSql(Project $project): string
    {
        $project->load(['tables.columns', 'relationships']);
        $databaseType = $project->database_type;

        $sql = "-- Database Schema Export\n";
        $sql .= "-- Project: {$project->name}\n";
        $sql .= "-- Database: {$databaseType}\n";
        $sql .= "-- Generated: " . now()->toDateTimeString() . "\n\n";

        // Generate CREATE TABLE statements
        foreach ($project->tables as $table) {
            $sql .= $this->generateCreateTable($table, $databaseType);
            $sql .= "\n\n";
        }

        // Generate ALTER TABLE statements for foreign keys
        $foreignKeys = [];
        foreach ($project->relationships as $relationship) {
            $foreignKeys[] = $this->generateForeignKey($relationship, $databaseType);
        }

        if (!empty($foreignKeys)) {
            $sql .= "-- Foreign Key Constraints\n";
            $sql .= implode("\n", $foreignKeys);
            $sql .= "\n";
        }

        return $sql;
    }

    /**
     * Generate CREATE TABLE statement.
     */
    private function generateCreateTable($table, string $databaseType): string
    {
        $columns = $table->columns->sortBy('order');
        $primaryKeys = [];
        $uniqueKeys = [];

        $sql = "CREATE TABLE ";
        $sql .= $this->quoteIdentifier($table->name, $databaseType);
        $sql .= " (\n";

        $columnDefs = [];
        foreach ($columns as $column) {
            $columnDefs[] = "    " . $this->generateColumnDefinition($column, $databaseType);
            
            if ($column->is_primary_key) {
                $primaryKeys[] = $column->name;
            }
            if ($column->is_unique && !$column->is_primary_key) {
                $uniqueKeys[] = $column->name;
            }
        }

        $sql .= implode(",\n", $columnDefs);

        // Add PRIMARY KEY constraint
        if (!empty($primaryKeys)) {
            $quotedPks = array_map(fn($pk) => $this->quoteIdentifier($pk, $databaseType), $primaryKeys);
            $sql .= ",\n    PRIMARY KEY (" . implode(", ", $quotedPks) . ")";
        }

        // Add UNIQUE constraints
        foreach ($uniqueKeys as $uk) {
            $sql .= ",\n    UNIQUE (" . $this->quoteIdentifier($uk, $databaseType) . ")";
        }

        $sql .= "\n)";

        // Add MySQL-specific options
        if ($databaseType === 'mysql') {
            $sql .= " ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        }

        $sql .= ";";

        // Add table comment
        if ($table->comment) {
            if ($databaseType === 'mysql') {
                $sql = rtrim($sql, ';');
                $sql .= " COMMENT='" . addslashes($table->comment) . "';";
            } elseif ($databaseType === 'postgresql') {
                $sql .= "\n\nCOMMENT ON TABLE " . $this->quoteIdentifier($table->name, $databaseType);
                $sql .= " IS '" . addslashes($table->comment) . "';";
            }
        }

        return $sql;
    }

    /**
     * Generate column definition.
     */
    private function generateColumnDefinition($column, string $databaseType): string
    {
        $def = $this->quoteIdentifier($column->name, $databaseType) . " ";

        // Column type
        $type = $this->mapColumnType($column->type, $databaseType);
        if ($column->length) {
            $type .= "({$column->length})";
        }
        $def .= $type;

        // Unsigned (MySQL only)
        if ($column->is_unsigned && $databaseType === 'mysql') {
            $def .= " UNSIGNED";
        }

        // Nullable
        if (!$column->nullable) {
            $def .= " NOT NULL";
        }

        // Auto increment
        if ($column->is_auto_increment) {
            if ($databaseType === 'mysql') {
                $def .= " AUTO_INCREMENT";
            } elseif ($databaseType === 'postgresql') {
                // PostgreSQL uses SERIAL type instead
                $def = str_replace($type, $this->getSerialType($column->type), $def);
            } elseif ($databaseType === 'sqlite') {
                // SQLite uses AUTOINCREMENT with INTEGER PRIMARY KEY
                $def .= " AUTOINCREMENT";
            }
        }

        // Default value
        if ($column->default_value !== null) {
            $default = $this->formatDefaultValue($column->default_value, $column->type, $databaseType);
            $def .= " DEFAULT {$default}";
        }

        return $def;
    }

    /**
     * Map column type to database-specific type.
     */
    private function mapColumnType(string $type, string $databaseType): string
    {
        $typeMap = [
            'mysql' => [
                'uuid' => 'CHAR(36)',
                'boolean' => 'TINYINT(1)',
            ],
            'postgresql' => [
                'tinyint' => 'SMALLINT',
                'mediumint' => 'INTEGER',
                'double' => 'DOUBLE PRECISION',
                'tinytext' => 'TEXT',
                'mediumtext' => 'TEXT',
                'longtext' => 'TEXT',
                'tinyblob' => 'BYTEA',
                'mediumblob' => 'BYTEA',
                'longblob' => 'BYTEA',
                'blob' => 'BYTEA',
                'datetime' => 'TIMESTAMP',
            ],
            'sqlite' => [
                'tinyint' => 'INTEGER',
                'smallint' => 'INTEGER',
                'mediumint' => 'INTEGER',
                'bigint' => 'INTEGER',
                'decimal' => 'REAL',
                'float' => 'REAL',
                'double' => 'REAL',
                'boolean' => 'INTEGER',
                'datetime' => 'TEXT',
                'date' => 'TEXT',
                'time' => 'TEXT',
                'timestamp' => 'TEXT',
                'uuid' => 'TEXT',
            ],
            'sqlserver' => [
                'tinyint' => 'TINYINT',
                'mediumint' => 'INT',
                'bigint' => 'BIGINT',
                'text' => 'NVARCHAR(MAX)',
                'tinytext' => 'NVARCHAR(255)',
                'mediumtext' => 'NVARCHAR(MAX)',
                'longtext' => 'NVARCHAR(MAX)',
                'boolean' => 'BIT',
                'datetime' => 'DATETIME2',
                'blob' => 'VARBINARY(MAX)',
                'uuid' => 'UNIQUEIDENTIFIER',
            ],
        ];

        $lowerType = strtolower($type);
        return $typeMap[$databaseType][$lowerType] ?? strtoupper($type);
    }

    /**
     * Get PostgreSQL SERIAL type.
     */
    private function getSerialType(string $type): string
    {
        return match (strtolower($type)) {
            'smallint', 'tinyint' => 'SMALLSERIAL',
            'bigint' => 'BIGSERIAL',
            default => 'SERIAL',
        };
    }

    /**
     * Format default value for SQL.
     */
    private function formatDefaultValue(string $value, string $type, string $databaseType): string
    {
        $lowerValue = strtolower($value);
        
        // Handle special values
        if (in_array($lowerValue, ['null', 'current_timestamp', 'now()', 'true', 'false'])) {
            if ($lowerValue === 'now()') {
                return 'CURRENT_TIMESTAMP';
            }
            return strtoupper($value);
        }

        // Numeric types don't need quotes
        if (in_array(strtolower($type), ['int', 'integer', 'bigint', 'smallint', 'tinyint', 'mediumint', 'float', 'double', 'decimal'])) {
            return $value;
        }

        // Boolean handling
        if (strtolower($type) === 'boolean') {
            return in_array($lowerValue, ['true', '1', 'yes']) ? 'TRUE' : 'FALSE';
        }

        // String values need quotes
        return "'" . addslashes($value) . "'";
    }

    /**
     * Generate foreign key constraint.
     */
    private function generateForeignKey($relationship, string $databaseType): string
    {
        $relationship->load(['fromTable', 'toTable', 'fromColumn', 'toColumn']);

        $sql = "ALTER TABLE " . $this->quoteIdentifier($relationship->fromTable->name, $databaseType);
        $sql .= " ADD CONSTRAINT " . $this->quoteIdentifier($relationship->name, $databaseType);
        $sql .= " FOREIGN KEY (" . $this->quoteIdentifier($relationship->fromColumn->name, $databaseType) . ")";
        $sql .= " REFERENCES " . $this->quoteIdentifier($relationship->toTable->name, $databaseType);
        $sql .= " (" . $this->quoteIdentifier($relationship->toColumn->name, $databaseType) . ")";
        $sql .= " ON DELETE " . strtoupper($relationship->on_delete);
        $sql .= " ON UPDATE " . strtoupper($relationship->on_update);
        $sql .= ";";

        return $sql;
    }

    /**
     * Quote identifier based on database type.
     */
    private function quoteIdentifier(string $identifier, string $databaseType): string
    {
        return match ($databaseType) {
            'mysql' => "`{$identifier}`",
            'postgresql' => "\"{$identifier}\"",
            'sqlserver' => "[{$identifier}]",
            default => $identifier,
        };
    }

    /**
     * Export project schema to JSON.
     */
    public function toJson(Project $project): string
    {
        return json_encode($project->getFullSchema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Export schema to CSV (table structure only).
     */
    public function toCsv(Project $project): string
    {
        $project->load(['tables.columns']);

        $csv = "table_name,column_name,type,length,nullable,is_primary_key,is_unique,is_auto_increment,default_value,comment\n";

        foreach ($project->tables as $table) {
            foreach ($table->columns as $column) {
                $row = [
                    $table->name,
                    $column->name,
                    $column->type,
                    $column->length ?? '',
                    $column->nullable ? 'YES' : 'NO',
                    $column->is_primary_key ? 'YES' : 'NO',
                    $column->is_unique ? 'YES' : 'NO',
                    $column->is_auto_increment ? 'YES' : 'NO',
                    $column->default_value ?? '',
                    $column->comment ?? '',
                ];

                // Escape values for CSV
                $row = array_map(function ($value) {
                    if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
                        return '"' . str_replace('"', '""', $value) . '"';
                    }
                    return $value;
                }, $row);

                $csv .= implode(',', $row) . "\n";
            }
        }

        return $csv;
    }

    /**
     * Export schema to Laravel migration format.
     */
    public function toLaravelMigration(Project $project): string
    {
        $project->load(['tables.columns', 'relationships']);
        
        $migrations = [];
        
        foreach ($project->tables as $table) {
            $migrations[] = $this->generateLaravelMigration($table);
        }

        return implode("\n\n" . str_repeat('=', 80) . "\n\n", $migrations);
    }

    /**
     * Generate Laravel migration for a single table.
     */
    private function generateLaravelMigration($table): string
    {
        $className = 'Create' . $this->studlyCase($table->name) . 'Table';
        $tableName = $table->name;

        $migration = "<?php\n\n";
        $migration .= "use Illuminate\\Database\\Migrations\\Migration;\n";
        $migration .= "use Illuminate\\Database\\Schema\\Blueprint;\n";
        $migration .= "use Illuminate\\Support\\Facades\\Schema;\n\n";
        $migration .= "return new class extends Migration\n{\n";
        $migration .= "    public function up(): void\n";
        $migration .= "    {\n";
        $migration .= "        Schema::create('{$tableName}', function (Blueprint \$table) {\n";

        foreach ($table->columns->sortBy('order') as $column) {
            $migration .= "            " . $this->generateLaravelColumn($column) . "\n";
        }

        $migration .= "        });\n";
        $migration .= "    }\n\n";
        $migration .= "    public function down(): void\n";
        $migration .= "    {\n";
        $migration .= "        Schema::dropIfExists('{$tableName}');\n";
        $migration .= "    }\n";
        $migration .= "};";

        return $migration;
    }

    /**
     * Generate Laravel column definition.
     */
    private function generateLaravelColumn($column): string
    {
        $type = strtolower($column->type);
        $name = $column->name;

        // Handle auto-increment primary key
        if ($column->is_primary_key && $column->is_auto_increment) {
            if ($type === 'bigint') {
                return "\$table->id('{$name}');";
            }
            return "\$table->increments('{$name}');";
        }

        // Map type to Laravel method
        $method = match ($type) {
            'int', 'integer' => $column->is_unsigned ? 'unsignedInteger' : 'integer',
            'bigint' => $column->is_unsigned ? 'unsignedBigInteger' : 'bigInteger',
            'smallint' => $column->is_unsigned ? 'unsignedSmallInteger' : 'smallInteger',
            'tinyint' => $column->is_unsigned ? 'unsignedTinyInteger' : 'tinyInteger',
            'mediumint' => $column->is_unsigned ? 'unsignedMediumInteger' : 'mediumInteger',
            'varchar' => 'string',
            'char' => 'char',
            'text' => 'text',
            'mediumtext' => 'mediumText',
            'longtext' => 'longText',
            'boolean' => 'boolean',
            'date' => 'date',
            'datetime' => 'dateTime',
            'timestamp' => 'timestamp',
            'time' => 'time',
            'year' => 'year',
            'decimal' => 'decimal',
            'float' => 'float',
            'double' => 'double',
            'json' => 'json',
            'uuid' => 'uuid',
            'binary' => 'binary',
            'blob' => 'binary',
            default => 'string',
        };

        // Build the definition
        $def = "\$table->{$method}('{$name}'";
        
        // Add length for string/char types
        if (in_array($method, ['string', 'char']) && $column->length) {
            $def .= ", {$column->length}";
        }
        
        // Add precision for decimal
        if ($method === 'decimal' && $column->length) {
            $parts = explode(',', $column->length);
            $def .= ", " . ($parts[0] ?? 10) . ", " . ($parts[1] ?? 2);
        }

        $def .= ")";

        // Add modifiers
        if ($column->nullable) {
            $def .= "->nullable()";
        }

        if ($column->default_value !== null) {
            $default = $this->formatLaravelDefault($column->default_value, $type);
            $def .= "->default({$default})";
        }

        if ($column->is_unique && !$column->is_primary_key) {
            $def .= "->unique()";
        }

        if ($column->comment) {
            $def .= "->comment('" . addslashes($column->comment) . "')";
        }

        return $def . ";";
    }

    /**
     * Format default value for Laravel migration.
     */
    private function formatLaravelDefault(string $value, string $type): string
    {
        $lowerValue = strtolower($value);

        if ($lowerValue === 'null') {
            return 'null';
        }

        if ($lowerValue === 'current_timestamp' || $lowerValue === 'now()') {
            return 'DB::raw(\'CURRENT_TIMESTAMP\')';
        }

        if (in_array($type, ['boolean', 'tinyint'])) {
            return in_array($lowerValue, ['true', '1', 'yes']) ? 'true' : 'false';
        }

        if (in_array($type, ['int', 'integer', 'bigint', 'smallint', 'tinyint', 'mediumint', 'float', 'double', 'decimal'])) {
            return $value;
        }

        return "'{$value}'";
    }

    /**
     * Convert string to StudlyCase.
     */
    private function studlyCase(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $value)));
    }
}
