<?php

namespace App\Services;

use App\Models\Project;
use App\Models\SchemaColumn;
use App\Models\SchemaRelationship;
use App\Models\SchemaTable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AISchemaService
{
    private string $apiKey;
    private string $apiProvider;
    private string $model;

    public function __construct()
    {
        $this->apiKey = config('services.openai.key', '');
        $this->apiProvider = config('services.ai.provider', 'openai');
        $this->model = config('services.ai.model', 'gpt-4o');
    }

    /**
     * Auto-detect relationships between tables.
     */
    public function detectRelationships(Project $project): array
    {
        $project->load(['tables.columns']);
        
        // First try rule-based detection
        $detectedRelationships = $this->ruleBasedRelationshipDetection($project);
        
        // If AI is available, enhance with AI analysis
        if ($this->isAIAvailable()) {
            $aiRelationships = $this->aiRelationshipDetection($project);
            $detectedRelationships = $this->mergeRelationships($detectedRelationships, $aiRelationships);
        }

        return $detectedRelationships;
    }

    /**
     * Rule-based relationship detection.
     */
    private function ruleBasedRelationshipDetection(Project $project): array
    {
        $relationships = [];
        $tables = $project->tables;

        // Build a map of table names to their ID columns
        $tableIdColumns = [];
        foreach ($tables as $table) {
            foreach ($table->columns as $column) {
                if ($column->is_primary_key) {
                    $tableIdColumns[$table->name] = [
                        'table_id' => $table->id,
                        'column_id' => $column->id,
                        'column_name' => $column->name,
                    ];
                }
            }
        }

        // Look for foreign key patterns
        foreach ($tables as $table) {
            foreach ($table->columns as $column) {
                $columnName = strtolower($column->name);

                // Common FK patterns: user_id, userId, fk_user, etc.
                $patterns = [
                    '/^(.+)_id$/i',           // user_id -> users
                    '/^(.+)Id$/i',            // userId -> users
                    '/^fk_(.+)$/i',           // fk_user -> users
                    '/^(.+)_fk$/i',           // user_fk -> users
                    '/^id_(.+)$/i',           // id_user -> users
                ];

                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $column->name, $matches)) {
                        $referencedTableName = $this->guessTableName($matches[1], array_keys($tableIdColumns));
                        
                        if ($referencedTableName && isset($tableIdColumns[$referencedTableName])) {
                            $refTable = $tableIdColumns[$referencedTableName];
                            
                            // Don't create self-referencing FKs unless explicitly named
                            if ($table->id === $refTable['table_id'] && $column->is_primary_key) {
                                continue;
                            }

                            $relationships[] = [
                                'from_table_id' => $table->id,
                                'from_table_name' => $table->name,
                                'to_table_id' => $refTable['table_id'],
                                'to_table_name' => $referencedTableName,
                                'from_column_id' => $column->id,
                                'from_column_name' => $column->name,
                                'to_column_id' => $refTable['column_id'],
                                'to_column_name' => $refTable['column_name'],
                                'type' => 'one-to-many',
                                'confidence' => 0.85,
                                'reason' => 'Column naming convention suggests foreign key',
                            ];
                        }
                        break;
                    }
                }
            }
        }

        return $relationships;
    }

    /**
     * Guess the referenced table name from a partial name.
     */
    private function guessTableName(string $partial, array $tableNames): ?string
    {
        $partial = strtolower($partial);
        
        // Direct match
        foreach ($tableNames as $tableName) {
            if (strtolower($tableName) === $partial) {
                return $tableName;
            }
        }

        // Pluralized match (user -> users)
        $pluralized = $partial . 's';
        foreach ($tableNames as $tableName) {
            if (strtolower($tableName) === $pluralized) {
                return $tableName;
            }
        }

        // Singularized match (users -> user)
        if (str_ends_with($partial, 's')) {
            $singularized = rtrim($partial, 's');
            foreach ($tableNames as $tableName) {
                if (strtolower($tableName) === $singularized) {
                    return $tableName;
                }
            }
        }

        // Partial match
        foreach ($tableNames as $tableName) {
            if (str_contains(strtolower($tableName), $partial)) {
                return $tableName;
            }
        }

        return null;
    }

    /**
     * AI-powered relationship detection.
     */
    private function aiRelationshipDetection(Project $project): array
    {
        $schemaDescription = $this->buildSchemaDescription($project);
        
        $prompt = <<<PROMPT
Analyze this database schema and suggest potential relationships (foreign keys) that might be missing.

Schema:
{$schemaDescription}

For each suggested relationship, provide:
1. Source table and column
2. Target table and column  
3. Relationship type (one-to-one, one-to-many, many-to-many)
4. Confidence level (0-1)
5. Brief reason

Respond in JSON format:
{
  "relationships": [
    {
      "from_table": "table_name",
      "from_column": "column_name",
      "to_table": "table_name",
      "to_column": "column_name",
      "type": "one-to-many",
      "confidence": 0.9,
      "reason": "explanation"
    }
  ]
}
PROMPT;

        try {
            $response = $this->callAI($prompt);
            return $this->parseAIRelationshipResponse($response, $project);
        } catch (\Exception $e) {
            Log::warning('AI relationship detection failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Infer data types for columns based on their names and context.
     */
    public function inferDataTypes(array $columns, string $tableName = ''): array
    {
        $inferred = [];

        foreach ($columns as $column) {
            $name = strtolower($column['name'] ?? '');
            $currentType = $column['type'] ?? 'varchar';

            $suggestedType = $this->inferTypeFromName($name, $currentType);
            
            if ($suggestedType['type'] !== $currentType || $suggestedType['length'] !== ($column['length'] ?? null)) {
                $inferred[] = [
                    'column_name' => $column['name'],
                    'current_type' => $currentType,
                    'current_length' => $column['length'] ?? null,
                    'suggested_type' => $suggestedType['type'],
                    'suggested_length' => $suggestedType['length'],
                    'reason' => $suggestedType['reason'],
                    'confidence' => $suggestedType['confidence'],
                ];
            }
        }

        return $inferred;
    }

    /**
     * Infer type from column name.
     */
    private function inferTypeFromName(string $name, string $currentType): array
    {
        // Email
        if (str_contains($name, 'email')) {
            return ['type' => 'varchar', 'length' => '255', 'reason' => 'Email addresses need varchar(255)', 'confidence' => 0.95];
        }

        // UUID/GUID
        if (preg_match('/^(uuid|guid)$/i', $name) || str_ends_with($name, '_uuid')) {
            return ['type' => 'uuid', 'length' => null, 'reason' => 'UUID column detected', 'confidence' => 0.95];
        }

        // Timestamps
        if (in_array($name, ['created_at', 'updated_at', 'deleted_at', 'timestamp', 'datetime'])) {
            return ['type' => 'timestamp', 'length' => null, 'reason' => 'Timestamp column by naming convention', 'confidence' => 0.95];
        }

        // Dates
        if (preg_match('/(_date|_at|date_|_on)$/', $name) || in_array($name, ['birthdate', 'dob', 'date'])) {
            if (str_contains($name, 'time') || str_ends_with($name, '_at')) {
                return ['type' => 'datetime', 'length' => null, 'reason' => 'DateTime column by naming convention', 'confidence' => 0.85];
            }
            return ['type' => 'date', 'length' => null, 'reason' => 'Date column by naming convention', 'confidence' => 0.85];
        }

        // Boolean flags
        if (preg_match('/^(is_|has_|can_|should_|was_|will_)/', $name) || 
            in_array($name, ['active', 'enabled', 'visible', 'published', 'verified', 'approved'])) {
            return ['type' => 'boolean', 'length' => null, 'reason' => 'Boolean flag by naming convention', 'confidence' => 0.90];
        }

        // Money/Price
        if (preg_match('/(price|amount|cost|total|balance|salary|fee|rate|budget)/', $name)) {
            return ['type' => 'decimal', 'length' => '10,2', 'reason' => 'Currency/money field', 'confidence' => 0.90];
        }

        // Phone numbers
        if (str_contains($name, 'phone') || str_contains($name, 'mobile') || str_contains($name, 'tel')) {
            return ['type' => 'varchar', 'length' => '20', 'reason' => 'Phone number field', 'confidence' => 0.85];
        }

        // IP addresses
        if (str_contains($name, 'ip') && (str_contains($name, 'address') || str_ends_with($name, '_ip'))) {
            return ['type' => 'varchar', 'length' => '45', 'reason' => 'IP address field (supports IPv6)', 'confidence' => 0.85];
        }

        // URLs
        if (str_contains($name, 'url') || str_contains($name, 'link') || str_contains($name, 'website')) {
            return ['type' => 'varchar', 'length' => '2048', 'reason' => 'URL field', 'confidence' => 0.85];
        }

        // Long text
        if (in_array($name, ['description', 'content', 'body', 'text', 'notes', 'comment', 'message', 'bio'])) {
            return ['type' => 'text', 'length' => null, 'reason' => 'Long text content field', 'confidence' => 0.85];
        }

        // JSON
        if (str_contains($name, 'json') || str_contains($name, 'data') || str_contains($name, 'meta') || str_contains($name, 'options') || str_contains($name, 'settings')) {
            return ['type' => 'json', 'length' => null, 'reason' => 'JSON/structured data field', 'confidence' => 0.75];
        }

        // Status/Type enum-like
        if (in_array($name, ['status', 'type', 'state', 'role', 'level', 'category'])) {
            return ['type' => 'varchar', 'length' => '50', 'reason' => 'Status/type field', 'confidence' => 0.80];
        }

        // ID/Foreign key
        if ($name === 'id' || str_ends_with($name, '_id')) {
            return ['type' => 'bigint', 'length' => null, 'reason' => 'ID/Foreign key field', 'confidence' => 0.90];
        }

        // Counts
        if (str_contains($name, 'count') || str_contains($name, 'quantity') || str_contains($name, 'qty') || str_contains($name, 'number')) {
            return ['type' => 'int', 'length' => null, 'reason' => 'Counter/quantity field', 'confidence' => 0.85];
        }

        // Percentages
        if (str_contains($name, 'percent') || str_contains($name, 'ratio') || str_contains($name, 'score')) {
            return ['type' => 'decimal', 'length' => '5,2', 'reason' => 'Percentage/ratio field', 'confidence' => 0.80];
        }

        // Return current type if no better suggestion
        return ['type' => $currentType, 'length' => null, 'reason' => 'No better type suggested', 'confidence' => 0.5];
    }

    /**
     * Suggest indexes for a table.
     */
    public function suggestIndexes(SchemaTable $table): array
    {
        $table->load(['columns', 'outgoingRelationships', 'incomingRelationships']);
        $suggestions = [];

        foreach ($table->columns as $column) {
            $name = strtolower($column->name);

            // Foreign keys should be indexed
            if (str_ends_with($name, '_id') && !$column->is_primary_key) {
                $isFK = $table->outgoingRelationships->contains('from_column_id', $column->id);
                $suggestions[] = [
                    'columns' => [$column->name],
                    'type' => 'index',
                    'reason' => $isFK ? 'Foreign key column' : 'Potential foreign key column',
                    'confidence' => $isFK ? 0.95 : 0.80,
                ];
            }

            // Common query columns
            if (in_array($name, ['email', 'username', 'slug', 'code', 'sku'])) {
                if (!$column->is_unique) {
                    $suggestions[] = [
                        'columns' => [$column->name],
                        'type' => 'unique',
                        'reason' => 'Common unique identifier field',
                        'confidence' => 0.85,
                    ];
                }
            }

            // Status columns
            if (in_array($name, ['status', 'type', 'state', 'category_id'])) {
                $suggestions[] = [
                    'columns' => [$column->name],
                    'type' => 'index',
                    'reason' => 'Frequently filtered column',
                    'confidence' => 0.75,
                ];
            }

            // Date columns often used in queries
            if (in_array($name, ['created_at', 'updated_at', 'published_at', 'date'])) {
                $suggestions[] = [
                    'columns' => [$column->name],
                    'type' => 'index',
                    'reason' => 'Date column often used for sorting/filtering',
                    'confidence' => 0.70,
                ];
            }
        }

        // Composite index suggestions
        $statusCol = $table->columns->firstWhere('name', 'status');
        $createdAtCol = $table->columns->firstWhere('name', 'created_at');
        if ($statusCol && $createdAtCol) {
            $suggestions[] = [
                'columns' => ['status', 'created_at'],
                'type' => 'index',
                'reason' => 'Common filter + sort combination',
                'confidence' => 0.70,
            ];
        }

        return $suggestions;
    }

    /**
     * Schema normalization suggestions.
     */
    public function suggestNormalization(Project $project): array
    {
        $project->load(['tables.columns']);
        $suggestions = [];

        foreach ($project->tables as $table) {
            $columns = $table->columns;

            // Look for repeated column groups (potential normalization)
            $repeatedGroups = $this->findRepeatedColumnGroups($columns);
            foreach ($repeatedGroups as $group) {
                $suggestions[] = [
                    'table' => $table->name,
                    'type' => 'extract_table',
                    'columns' => $group['columns'],
                    'reason' => "Repeated column pattern ({$group['pattern']}) suggests a separate table",
                    'suggested_table_name' => $table->name . '_' . $group['base_name'],
                    'confidence' => 0.70,
                ];
            }

            // Look for columns that might be better as JSON
            $jsonCandidates = $this->findJsonCandidates($columns);
            foreach ($jsonCandidates as $candidate) {
                $suggestions[] = [
                    'table' => $table->name,
                    'type' => 'consolidate_to_json',
                    'columns' => $candidate['columns'],
                    'reason' => 'These columns could be consolidated into a JSON field',
                    'suggested_column_name' => $candidate['suggested_name'],
                    'confidence' => 0.60,
                ];
            }
        }

        return $suggestions;
    }

    /**
     * Find repeated column groups (like address1, address2, address3).
     */
    private function findRepeatedColumnGroups($columns): array
    {
        $groups = [];
        $columnNames = $columns->pluck('name')->toArray();

        foreach ($columnNames as $name) {
            if (preg_match('/^(.+?)(\d+)$/', $name, $matches)) {
                $baseName = $matches[1];
                $number = (int) $matches[2];

                if (!isset($groups[$baseName])) {
                    $groups[$baseName] = [];
                }
                $groups[$baseName][] = $name;
            }
        }

        $result = [];
        foreach ($groups as $baseName => $cols) {
            if (count($cols) >= 2) {
                $result[] = [
                    'base_name' => rtrim($baseName, '_'),
                    'pattern' => $baseName . 'N',
                    'columns' => $cols,
                ];
            }
        }

        return $result;
    }

    /**
     * Find columns that could be consolidated to JSON.
     */
    private function findJsonCandidates($columns): array
    {
        $candidates = [];
        $columnNames = $columns->pluck('name')->toArray();

        // Look for social media links pattern
        $socialPatterns = ['facebook', 'twitter', 'linkedin', 'instagram', 'youtube', 'tiktok'];
        $socialCols = array_filter($columnNames, fn($name) => 
            collect($socialPatterns)->contains(fn($p) => str_contains(strtolower($name), $p))
        );
        if (count($socialCols) >= 2) {
            $candidates[] = [
                'columns' => array_values($socialCols),
                'suggested_name' => 'social_links',
            ];
        }

        // Look for contact info pattern
        $contactPatterns = ['phone', 'fax', 'mobile', 'work_phone', 'home_phone'];
        $contactCols = array_filter($columnNames, fn($name) => 
            collect($contactPatterns)->contains(fn($p) => str_contains(strtolower($name), $p))
        );
        if (count($contactCols) >= 2) {
            $candidates[] = [
                'columns' => array_values($contactCols),
                'suggested_name' => 'contact_info',
            ];
        }

        return $candidates;
    }

    /**
     * Build a text description of the schema for AI.
     */
    private function buildSchemaDescription(Project $project): string
    {
        $desc = "Tables:\n";
        
        foreach ($project->tables as $table) {
            $desc .= "\n{$table->name}:\n";
            foreach ($table->columns as $column) {
                $type = $column->type;
                if ($column->length) {
                    $type .= "({$column->length})";
                }
                $flags = [];
                if ($column->is_primary_key) $flags[] = 'PK';
                if ($column->is_unique) $flags[] = 'UNIQUE';
                if (!$column->nullable) $flags[] = 'NOT NULL';
                if ($column->is_auto_increment) $flags[] = 'AUTO_INCREMENT';
                
                $flagStr = !empty($flags) ? ' [' . implode(', ', $flags) . ']' : '';
                $desc .= "  - {$column->name}: {$type}{$flagStr}\n";
            }
        }

        return $desc;
    }

    /**
     * Call AI API.
     */
    private function callAI(string $prompt): string
    {
        if ($this->apiProvider === 'openai') {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a database design expert. Respond only with valid JSON.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => 0.3,
                'max_tokens' => 2000,
            ]);

            if ($response->successful()) {
                return $response->json('choices.0.message.content');
            }

            throw new \Exception('AI API call failed: ' . $response->body());
        }

        throw new \Exception('Unsupported AI provider: ' . $this->apiProvider);
    }

    /**
     * Check if AI is available.
     */
    private function isAIAvailable(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * Parse AI relationship response.
     */
    private function parseAIRelationshipResponse(string $response, Project $project): array
    {
        try {
            // Extract JSON from response
            if (preg_match('/\{.*\}/s', $response, $matches)) {
                $data = json_decode($matches[0], true);
            } else {
                $data = json_decode($response, true);
            }

            if (!isset($data['relationships'])) {
                return [];
            }

            $results = [];
            $tableMap = $project->tables->keyBy('name');

            foreach ($data['relationships'] as $rel) {
                $fromTable = $tableMap[$rel['from_table']] ?? null;
                $toTable = $tableMap[$rel['to_table']] ?? null;

                if (!$fromTable || !$toTable) {
                    continue;
                }

                $fromColumn = $fromTable->columns->firstWhere('name', $rel['from_column']);
                $toColumn = $toTable->columns->firstWhere('name', $rel['to_column']);

                if (!$fromColumn || !$toColumn) {
                    continue;
                }

                $results[] = [
                    'from_table_id' => $fromTable->id,
                    'from_table_name' => $fromTable->name,
                    'to_table_id' => $toTable->id,
                    'to_table_name' => $toTable->name,
                    'from_column_id' => $fromColumn->id,
                    'from_column_name' => $fromColumn->name,
                    'to_column_id' => $toColumn->id,
                    'to_column_name' => $toColumn->name,
                    'type' => $rel['type'] ?? 'one-to-many',
                    'confidence' => $rel['confidence'] ?? 0.7,
                    'reason' => $rel['reason'] ?? 'AI suggestion',
                ];
            }

            return $results;
        } catch (\Exception $e) {
            Log::warning('Failed to parse AI response: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Merge rule-based and AI relationships.
     */
    private function mergeRelationships(array $ruleBased, array $aiBased): array
    {
        $merged = $ruleBased;
        $existing = [];

        foreach ($ruleBased as $rel) {
            $key = $rel['from_table_id'] . '-' . $rel['from_column_id'] . '-' . $rel['to_table_id'] . '-' . $rel['to_column_id'];
            $existing[$key] = true;
        }

        foreach ($aiBased as $rel) {
            $key = $rel['from_table_id'] . '-' . $rel['from_column_id'] . '-' . $rel['to_table_id'] . '-' . $rel['to_column_id'];
            if (!isset($existing[$key])) {
                $merged[] = $rel;
            }
        }

        return $merged;
    }
}
