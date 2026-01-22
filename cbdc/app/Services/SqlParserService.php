<?php

namespace App\Services;

use App\Models\Project;
use App\Models\SchemaColumn;
use App\Models\SchemaRelationship;
use App\Models\SchemaTable;

class SqlParserService
{
    /**
     * Parse SQL and import into a project.
     */
    public function parseAndImport(string $sql, Project $project): array
    {
        $tables = $this->parseSql($sql);
        $importedTables = [];
        $importedRelationships = [];
        $tableMapping = [];
        $columnMapping = [];

        // First pass: Create all tables and columns
        $posX = 50;
        $posY = 50;
        $tableCount = 0;

        foreach ($tables as $tableName => $tableData) {
            // Skip if table already exists
            $existingTable = $project->tables()->where('name', $tableName)->first();
            if ($existingTable) {
                $tableMapping[$tableName] = $existingTable->id;
                foreach ($existingTable->columns as $col) {
                    $columnMapping[$tableName . '.' . $col->name] = $col->id;
                }
                continue;
            }

            // Calculate position in grid
            $row = floor($tableCount / 4);
            $col = $tableCount % 4;
            $position = [
                'x' => $posX + ($col * 320),
                'y' => $posY + ($row * 350),
            ];

            $table = $project->tables()->create([
                'name' => $tableName,
                'comment' => $tableData['comment'] ?? null,
                'position' => $position,
                'color' => $this->getRandomTableColor(),
            ]);

            $tableMapping[$tableName] = $table->id;
            $importedTables[] = $table;

            // Create columns
            $order = 0;
            foreach ($tableData['columns'] as $columnData) {
                $column = $table->columns()->create([
                    'name' => $columnData['name'],
                    'type' => $columnData['type'],
                    'length' => $columnData['length'] ?? null,
                    'nullable' => $columnData['nullable'] ?? false,
                    'default_value' => $columnData['default'] ?? null,
                    'is_primary_key' => $columnData['primary_key'] ?? false,
                    'is_unique' => $columnData['unique'] ?? false,
                    'is_auto_increment' => $columnData['auto_increment'] ?? false,
                    'is_unsigned' => $columnData['unsigned'] ?? false,
                    'comment' => $columnData['comment'] ?? null,
                    'order' => $order++,
                ]);

                $columnMapping[$tableName . '.' . $columnData['name']] = $column->id;
            }

            $tableCount++;
        }

        // Second pass: Create relationships from foreign keys
        foreach ($tables as $tableName => $tableData) {
            if (!empty($tableData['foreign_keys'])) {
                foreach ($tableData['foreign_keys'] as $fk) {
                    $fromTableId = $tableMapping[$tableName] ?? null;
                    $toTableId = $tableMapping[$fk['references_table']] ?? null;
                    $fromColumnId = $columnMapping[$tableName . '.' . $fk['column']] ?? null;
                    $toColumnId = $columnMapping[$fk['references_table'] . '.' . $fk['references_column']] ?? null;

                    if ($fromTableId && $toTableId && $fromColumnId && $toColumnId) {
                        // Check if relationship already exists
                        $exists = SchemaRelationship::where('project_id', $project->id)
                            ->where('from_table_id', $fromTableId)
                            ->where('from_column_id', $fromColumnId)
                            ->where('to_table_id', $toTableId)
                            ->where('to_column_id', $toColumnId)
                            ->exists();

                        if (!$exists) {
                            $relationship = SchemaRelationship::create([
                                'project_id' => $project->id,
                                'from_table_id' => $fromTableId,
                                'to_table_id' => $toTableId,
                                'from_column_id' => $fromColumnId,
                                'to_column_id' => $toColumnId,
                                'type' => 'one-to-many',
                                'name' => $fk['name'] ?? 'fk_' . time() . '_' . uniqid(),
                                'on_delete' => $fk['on_delete'] ?? 'cascade',
                                'on_update' => $fk['on_update'] ?? 'cascade',
                            ]);

                            $importedRelationships[] = $relationship;
                        }
                    }
                }
            }
        }

        return [
            'tables' => $importedTables,
            'relationships' => $importedRelationships,
            'stats' => [
                'tables_created' => count($importedTables),
                'relationships_created' => count($importedRelationships),
            ],
        ];
    }

    /**
     * Parse SQL into structured table definitions.
     */
    public function parseSql(string $sql): array
    {
        $tables = [];
        
        // Remove comments
        $sql = preg_replace('/--.*$/m', '', $sql);
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
        
        // Find all CREATE TABLE statements
        preg_match_all(
            '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\']?(\w+)[`"\']?\s*\((.*?)\)(?:\s*ENGINE.*?)?(?:\s*CHARSET.*?)?;/is',
            $sql,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $match) {
            $tableName = $match[1];
            $tableBody = $match[2];
            
            $tables[$tableName] = $this->parseTableBody($tableBody);
        }

        return $tables;
    }

    /**
     * Parse the body of a CREATE TABLE statement.
     */
    private function parseTableBody(string $body): array
    {
        $columns = [];
        $foreignKeys = [];
        $primaryKeys = [];
        $uniqueKeys = [];

        // Split by comma, but respect parentheses
        $parts = $this->splitByComma($body);

        foreach ($parts as $part) {
            $part = trim($part);
            
            // PRIMARY KEY constraint
            if (preg_match('/^\s*PRIMARY\s+KEY\s*\(([^)]+)\)/i', $part, $pkMatch)) {
                $primaryKeys = array_map('trim', explode(',', str_replace(['`', '"', "'"], '', $pkMatch[1])));
                continue;
            }

            // FOREIGN KEY constraint
            if (preg_match('/^\s*(?:CONSTRAINT\s+[`"\']?(\w+)[`"\']?\s+)?FOREIGN\s+KEY\s*\([`"\']?(\w+)[`"\']?\)\s*REFERENCES\s+[`"\']?(\w+)[`"\']?\s*\([`"\']?(\w+)[`"\']?\)(?:\s+ON\s+DELETE\s+(CASCADE|SET\s+NULL|RESTRICT|NO\s+ACTION))?(?:\s+ON\s+UPDATE\s+(CASCADE|SET\s+NULL|RESTRICT|NO\s+ACTION))?/i', $part, $fkMatch)) {
                $foreignKeys[] = [
                    'name' => $fkMatch[1] ?? null,
                    'column' => $fkMatch[2],
                    'references_table' => $fkMatch[3],
                    'references_column' => $fkMatch[4],
                    'on_delete' => isset($fkMatch[5]) ? strtolower(str_replace(' ', ' ', $fkMatch[5])) : 'cascade',
                    'on_update' => isset($fkMatch[6]) ? strtolower(str_replace(' ', ' ', $fkMatch[6])) : 'cascade',
                ];
                continue;
            }

            // UNIQUE constraint
            if (preg_match('/^\s*(?:CONSTRAINT\s+\w+\s+)?UNIQUE\s*(?:KEY|INDEX)?\s*(?:\w+)?\s*\(([^)]+)\)/i', $part, $uniqueMatch)) {
                $uniqueColumns = array_map('trim', explode(',', str_replace(['`', '"', "'"], '', $uniqueMatch[1])));
                foreach ($uniqueColumns as $col) {
                    $uniqueKeys[] = $col;
                }
                continue;
            }

            // INDEX (skip)
            if (preg_match('/^\s*(?:KEY|INDEX)\s/i', $part)) {
                continue;
            }

            // Regular column definition
            $column = $this->parseColumnDefinition($part);
            if ($column) {
                $columns[] = $column;
            }
        }

        // Apply primary key info to columns
        foreach ($columns as &$column) {
            if (in_array($column['name'], $primaryKeys)) {
                $column['primary_key'] = true;
            }
            if (in_array($column['name'], $uniqueKeys)) {
                $column['unique'] = true;
            }
        }

        return [
            'columns' => $columns,
            'foreign_keys' => $foreignKeys,
        ];
    }

    /**
     * Parse a single column definition.
     */
    private function parseColumnDefinition(string $definition): ?array
    {
        $definition = trim($definition);
        
        // Match column name and type
        if (!preg_match('/^[`"\']?(\w+)[`"\']?\s+(\w+)(?:\(([^)]+)\))?(.*)$/i', $definition, $match)) {
            return null;
        }

        $name = $match[1];
        $type = strtolower($match[2]);
        $length = $match[3] ?? null;
        $modifiers = $match[4] ?? '';

        // Skip if it looks like a constraint
        if (in_array(strtoupper($name), ['PRIMARY', 'FOREIGN', 'UNIQUE', 'KEY', 'INDEX', 'CONSTRAINT', 'CHECK'])) {
            return null;
        }

        $column = [
            'name' => $name,
            'type' => $this->normalizeType($type),
            'length' => $length,
            'nullable' => true,
            'default' => null,
            'primary_key' => false,
            'unique' => false,
            'auto_increment' => false,
            'unsigned' => false,
            'comment' => null,
        ];

        // Parse modifiers
        $modifiers = strtoupper($modifiers);

        if (strpos($modifiers, 'NOT NULL') !== false) {
            $column['nullable'] = false;
        }

        if (strpos($modifiers, 'NULL') !== false && strpos($modifiers, 'NOT NULL') === false) {
            $column['nullable'] = true;
        }

        if (strpos($modifiers, 'PRIMARY KEY') !== false) {
            $column['primary_key'] = true;
            $column['nullable'] = false;
        }

        if (strpos($modifiers, 'AUTO_INCREMENT') !== false || strpos($modifiers, 'SERIAL') !== false) {
            $column['auto_increment'] = true;
        }

        if (strpos($modifiers, 'UNSIGNED') !== false) {
            $column['unsigned'] = true;
        }

        if (strpos($modifiers, 'UNIQUE') !== false) {
            $column['unique'] = true;
        }

        // Parse default value
        if (preg_match('/DEFAULT\s+([\'"]?)([^\'"]+)\1/i', $match[4] ?? '', $defaultMatch)) {
            $column['default'] = $defaultMatch[2];
        }

        // Parse comment
        if (preg_match('/COMMENT\s+[\'"]([^\'"]+)[\'"]/i', $match[4] ?? '', $commentMatch)) {
            $column['comment'] = $commentMatch[1];
        }

        return $column;
    }

    /**
     * Normalize SQL type names.
     */
    private function normalizeType(string $type): string
    {
        $typeMap = [
            'int' => 'int',
            'integer' => 'int',
            'tinyint' => 'tinyint',
            'smallint' => 'smallint',
            'mediumint' => 'mediumint',
            'bigint' => 'bigint',
            'float' => 'float',
            'double' => 'double',
            'decimal' => 'decimal',
            'numeric' => 'decimal',
            'varchar' => 'varchar',
            'char' => 'char',
            'text' => 'text',
            'tinytext' => 'tinytext',
            'mediumtext' => 'mediumtext',
            'longtext' => 'longtext',
            'blob' => 'blob',
            'tinyblob' => 'tinyblob',
            'mediumblob' => 'mediumblob',
            'longblob' => 'longblob',
            'date' => 'date',
            'datetime' => 'datetime',
            'timestamp' => 'timestamp',
            'time' => 'time',
            'year' => 'year',
            'boolean' => 'boolean',
            'bool' => 'boolean',
            'json' => 'json',
            'enum' => 'enum',
            'set' => 'set',
            'binary' => 'binary',
            'varbinary' => 'varbinary',
            'serial' => 'bigint',
            'uuid' => 'uuid',
        ];

        return $typeMap[strtolower($type)] ?? $type;
    }

    /**
     * Split string by comma, respecting parentheses.
     */
    private function splitByComma(string $str): array
    {
        $parts = [];
        $current = '';
        $depth = 0;

        for ($i = 0; $i < strlen($str); $i++) {
            $char = $str[$i];

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            } elseif ($char === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }

            $current .= $char;
        }

        if (trim($current) !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * Get a random color for table headers.
     */
    private function getRandomTableColor(): string
    {
        $colors = [
            '#3B82F6', // Blue
            '#10B981', // Green
            '#F59E0B', // Amber
            '#EF4444', // Red
            '#8B5CF6', // Purple
            '#EC4899', // Pink
            '#06B6D4', // Cyan
            '#F97316', // Orange
        ];

        return $colors[array_rand($colors)];
    }
}
