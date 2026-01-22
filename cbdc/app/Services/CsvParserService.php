<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Http\UploadedFile;

class CsvParserService
{
    /**
     * Maximum rows to sample for type inference.
     */
    private const SAMPLE_SIZE = 100;

    /**
     * Parse CSV file and infer schema.
     */
    public function parseFile(UploadedFile $file, string $tableName = null): array
    {
        $content = file_get_contents($file->getRealPath());
        return $this->parseCsvContent($content, $tableName ?? $this->inferTableName($file->getClientOriginalName()));
    }

    /**
     * Parse CSV content string and infer schema.
     */
    public function parseCsvContent(string $content, string $tableName = 'imported_table'): array
    {
        $lines = explode("\n", $content);
        $lines = array_filter($lines, fn($line) => trim($line) !== '');
        
        if (empty($lines)) {
            throw new \InvalidArgumentException('CSV file is empty');
        }

        // Detect delimiter
        $delimiter = $this->detectDelimiter($lines[0]);
        
        // Parse headers
        $headers = str_getcsv($lines[0], $delimiter);
        $headers = array_map('trim', $headers);
        
        // Validate headers
        if (empty($headers) || (count($headers) === 1 && empty($headers[0]))) {
            throw new \InvalidArgumentException('CSV file has no valid headers');
        }

        // Parse sample data rows
        $sampleData = [];
        $rowCount = min(count($lines) - 1, self::SAMPLE_SIZE);
        
        for ($i = 1; $i <= $rowCount; $i++) {
            if (!isset($lines[$i]) || trim($lines[$i]) === '') {
                continue;
            }
            $row = str_getcsv($lines[$i], $delimiter);
            foreach ($headers as $index => $header) {
                $value = $row[$index] ?? null;
                if (!isset($sampleData[$header])) {
                    $sampleData[$header] = [];
                }
                $sampleData[$header][] = $value;
            }
        }

        // Infer column types
        $columns = [];
        $order = 0;
        
        foreach ($headers as $header) {
            $cleanHeader = $this->sanitizeColumnName($header);
            $values = $sampleData[$header] ?? [];
            $inferredType = $this->inferColumnType($values);
            
            $columns[] = [
                'name' => $cleanHeader,
                'original_name' => $header,
                'type' => $inferredType['type'],
                'length' => $inferredType['length'],
                'nullable' => $inferredType['nullable'],
                'is_primary_key' => $this->isPotentialPrimaryKey($cleanHeader, $values),
                'is_unique' => false,
                'is_auto_increment' => false,
                'is_unsigned' => $inferredType['unsigned'] ?? false,
                'default_value' => null,
                'comment' => null,
                'order' => $order++,
                'sample_values' => array_slice($values, 0, 5),
            ];
        }

        return [
            'table_name' => $this->sanitizeTableName($tableName),
            'columns' => $columns,
            'row_count' => count($lines) - 1,
            'detected_delimiter' => $delimiter,
        ];
    }

    /**
     * Import CSV schema into a project.
     */
    public function importToProject(array $schema, Project $project, array $position = null): array
    {
        // Check if table already exists
        $existingTable = $project->tables()->where('name', $schema['table_name'])->first();
        if ($existingTable) {
            throw new \InvalidArgumentException("Table '{$schema['table_name']}' already exists in this project");
        }

        // Create table
        $table = $project->tables()->create([
            'name' => $schema['table_name'],
            'comment' => "Imported from CSV ({$schema['row_count']} rows)",
            'position' => $position ?? ['x' => 100, 'y' => 100],
            'color' => '#10B981',
        ]);

        // Create columns
        foreach ($schema['columns'] as $columnData) {
            $table->columns()->create([
                'name' => $columnData['name'],
                'type' => $columnData['type'],
                'length' => $columnData['length'],
                'nullable' => $columnData['nullable'],
                'default_value' => $columnData['default_value'],
                'is_primary_key' => $columnData['is_primary_key'],
                'is_unique' => $columnData['is_unique'],
                'is_auto_increment' => $columnData['is_auto_increment'],
                'is_unsigned' => $columnData['is_unsigned'],
                'comment' => $columnData['comment'],
                'order' => $columnData['order'],
            ]);
        }

        return [
            'table' => $table->load('columns'),
            'stats' => [
                'columns_created' => count($schema['columns']),
            ],
        ];
    }

    /**
     * Detect CSV delimiter.
     */
    private function detectDelimiter(string $line): string
    {
        $delimiters = [',', ';', "\t", '|'];
        $counts = [];

        foreach ($delimiters as $delimiter) {
            $counts[$delimiter] = substr_count($line, $delimiter);
        }

        arsort($counts);
        $detected = array_key_first($counts);

        return $counts[$detected] > 0 ? $detected : ',';
    }

    /**
     * Infer column type from sample values.
     */
    private function inferColumnType(array $values): array
    {
        $values = array_filter($values, fn($v) => $v !== null && $v !== '');
        
        if (empty($values)) {
            return ['type' => 'varchar', 'length' => '255', 'nullable' => true, 'unsigned' => false];
        }

        $nullable = count($values) < count($values);
        $maxLength = 0;
        
        $types = [
            'integer' => 0,
            'float' => 0,
            'boolean' => 0,
            'date' => 0,
            'datetime' => 0,
            'email' => 0,
            'uuid' => 0,
            'json' => 0,
            'string' => 0,
        ];

        foreach ($values as $value) {
            $value = trim($value);
            $maxLength = max($maxLength, strlen($value));

            // Check types
            if ($this->isInteger($value)) {
                $types['integer']++;
            } elseif ($this->isFloat($value)) {
                $types['float']++;
            } elseif ($this->isBoolean($value)) {
                $types['boolean']++;
            } elseif ($this->isDatetime($value)) {
                $types['datetime']++;
            } elseif ($this->isDate($value)) {
                $types['date']++;
            } elseif ($this->isEmail($value)) {
                $types['email']++;
            } elseif ($this->isUuid($value)) {
                $types['uuid']++;
            } elseif ($this->isJson($value)) {
                $types['json']++;
            } else {
                $types['string']++;
            }
        }

        $total = count($values);
        $threshold = 0.9; // 90% of values must match the type

        // Determine primary type
        if ($types['integer'] >= $total * $threshold) {
            $unsigned = $this->areAllPositive($values);
            if ($maxLength > 11) {
                return ['type' => 'bigint', 'length' => null, 'nullable' => $nullable, 'unsigned' => $unsigned];
            }
            return ['type' => 'int', 'length' => null, 'nullable' => $nullable, 'unsigned' => $unsigned];
        }

        if ($types['float'] >= $total * $threshold) {
            return ['type' => 'decimal', 'length' => '10,2', 'nullable' => $nullable, 'unsigned' => false];
        }

        if ($types['boolean'] >= $total * $threshold) {
            return ['type' => 'boolean', 'length' => null, 'nullable' => $nullable, 'unsigned' => false];
        }

        if ($types['datetime'] >= $total * $threshold) {
            return ['type' => 'datetime', 'length' => null, 'nullable' => $nullable, 'unsigned' => false];
        }

        if ($types['date'] >= $total * $threshold) {
            return ['type' => 'date', 'length' => null, 'nullable' => $nullable, 'unsigned' => false];
        }

        if ($types['email'] >= $total * $threshold) {
            return ['type' => 'varchar', 'length' => '255', 'nullable' => $nullable, 'unsigned' => false];
        }

        if ($types['uuid'] >= $total * $threshold) {
            return ['type' => 'uuid', 'length' => null, 'nullable' => $nullable, 'unsigned' => false];
        }

        if ($types['json'] >= $total * $threshold) {
            return ['type' => 'json', 'length' => null, 'nullable' => $nullable, 'unsigned' => false];
        }

        // Default to varchar or text based on length
        if ($maxLength > 255) {
            return ['type' => 'text', 'length' => null, 'nullable' => $nullable, 'unsigned' => false];
        }

        $length = $this->calculateVarcharLength($maxLength);
        return ['type' => 'varchar', 'length' => (string) $length, 'nullable' => $nullable, 'unsigned' => false];
    }

    /**
     * Check if value is an integer.
     */
    private function isInteger(string $value): bool
    {
        return preg_match('/^-?\d+$/', $value);
    }

    /**
     * Check if value is a float.
     */
    private function isFloat(string $value): bool
    {
        return preg_match('/^-?\d+\.\d+$/', $value);
    }

    /**
     * Check if value is a boolean.
     */
    private function isBoolean(string $value): bool
    {
        $boolValues = ['true', 'false', '1', '0', 'yes', 'no', 'y', 'n'];
        return in_array(strtolower($value), $boolValues);
    }

    /**
     * Check if value is a date.
     */
    private function isDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return strtotime($value) !== false;
        }
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
            return strtotime($value) !== false;
        }
        return false;
    }

    /**
     * Check if value is a datetime.
     */
    private function isDatetime(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/', $value)) {
            return strtotime($value) !== false;
        }
        return false;
    }

    /**
     * Check if value is an email.
     */
    private function isEmail(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Check if value is a UUID.
     */
    private function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
    }

    /**
     * Check if value is JSON.
     */
    private function isJson(string $value): bool
    {
        if (!in_array($value[0] ?? '', ['{', '['])) {
            return false;
        }
        json_decode($value);
        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * Check if all numeric values are positive.
     */
    private function areAllPositive(array $values): bool
    {
        foreach ($values as $value) {
            if (is_numeric($value) && $value < 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Calculate appropriate varchar length.
     */
    private function calculateVarcharLength(int $maxLength): int
    {
        $lengths = [20, 50, 100, 150, 200, 255];
        foreach ($lengths as $length) {
            if ($maxLength <= $length) {
                return $length;
            }
        }
        return 255;
    }

    /**
     * Check if column could be a primary key.
     */
    private function isPotentialPrimaryKey(string $name, array $values): bool
    {
        $pkPatterns = ['id', 'pk', 'key', '_id'];
        $nameLower = strtolower($name);
        
        foreach ($pkPatterns as $pattern) {
            if ($nameLower === $pattern || str_ends_with($nameLower, $pattern)) {
                // Also check if values are unique
                $uniqueValues = array_unique(array_filter($values, fn($v) => $v !== null && $v !== ''));
                $allValues = array_filter($values, fn($v) => $v !== null && $v !== '');
                return count($uniqueValues) === count($allValues);
            }
        }
        
        return false;
    }

    /**
     * Sanitize column name for SQL.
     */
    private function sanitizeColumnName(string $name): string
    {
        // Replace spaces and special chars with underscores
        $name = preg_replace('/[^a-zA-Z0-9_]/', '_', $name);
        // Ensure starts with letter or underscore
        if (preg_match('/^\d/', $name)) {
            $name = 'col_' . $name;
        }
        // Convert to lowercase
        return strtolower(trim($name, '_'));
    }

    /**
     * Sanitize table name for SQL.
     */
    private function sanitizeTableName(string $name): string
    {
        // Remove file extension if present
        $name = preg_replace('/\.\w+$/', '', $name);
        // Replace spaces and special chars with underscores
        $name = preg_replace('/[^a-zA-Z0-9_]/', '_', $name);
        // Ensure starts with letter or underscore
        if (preg_match('/^\d/', $name)) {
            $name = 'table_' . $name;
        }
        // Convert to lowercase
        return strtolower(trim($name, '_'));
    }

    /**
     * Infer table name from filename.
     */
    private function inferTableName(string $filename): string
    {
        return $this->sanitizeTableName(pathinfo($filename, PATHINFO_FILENAME));
    }
}
