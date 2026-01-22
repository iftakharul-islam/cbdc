<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\CsvParserService;
use App\Services\SqlParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function __construct(
        private SqlParserService $sqlParser,
        private CsvParserService $csvParser
    ) {}

    /**
     * Import SQL into a project.
     */
    public function importSql(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'sql' => ['required', 'string', 'min:10'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeProject($request, $project);

        try {
            $result = $this->sqlParser->parseAndImport($validated['sql'], $project);

            return response()->json([
                'message' => 'SQL imported successfully',
                'stats' => $result['stats'],
                'tables' => collect($result['tables'])->map(fn($t) => $t->load('columns')),
                'relationships' => $result['relationships'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to parse SQL: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Parse SQL without importing (preview).
     */
    public function parseSql(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sql' => ['required', 'string', 'min:10'],
        ]);

        try {
            $tables = $this->sqlParser->parseSql($validated['sql']);

            return response()->json([
                'message' => 'SQL parsed successfully',
                'tables' => $tables,
                'table_count' => count($tables),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to parse SQL: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Import CSV into a project.
     */
    public function importCsv(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'table_name' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'position' => ['nullable', 'array'],
            'position.x' => ['nullable', 'numeric'],
            'position.y' => ['nullable', 'numeric'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeProject($request, $project);

        try {
            // Parse CSV to get schema
            $schema = $this->csvParser->parseFile(
                $request->file('file'),
                $validated['table_name'] ?? null
            );

            // Import into project
            $result = $this->csvParser->importToProject(
                $schema,
                $project,
                $validated['position'] ?? null
            );

            return response()->json([
                'message' => 'CSV imported successfully',
                'table' => $result['table'],
                'stats' => $result['stats'],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to import CSV: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Parse CSV without importing (preview).
     */
    public function parseCsv(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'table_name' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $schema = $this->csvParser->parseFile(
                $request->file('file'),
                $validated['table_name'] ?? null
            );

            return response()->json([
                'message' => 'CSV parsed successfully',
                'schema' => $schema,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to parse CSV: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Import JSON schema into a project.
     */
    public function importJson(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'schema' => ['required', 'array'],
            'schema.tables' => ['required', 'array'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeProject($request, $project);

        try {
            $importedTables = [];
            $importedRelationships = [];
            $tableMapping = [];
            $columnMapping = [];

            // Import tables
            foreach ($validated['schema']['tables'] as $tableData) {
                $existingTable = $project->tables()->where('name', $tableData['name'])->first();
                if ($existingTable) {
                    $tableMapping[$tableData['id'] ?? $tableData['name']] = $existingTable->id;
                    foreach ($existingTable->columns as $col) {
                        $columnMapping[$tableData['name'] . '.' . $col->name] = $col->id;
                    }
                    continue;
                }

                $table = $project->tables()->create([
                    'name' => $tableData['name'],
                    'comment' => $tableData['comment'] ?? null,
                    'position' => $tableData['position'] ?? ['x' => 100, 'y' => 100],
                    'color' => $tableData['color'] ?? '#3B82F6',
                ]);

                $tableMapping[$tableData['id'] ?? $tableData['name']] = $table->id;
                $importedTables[] = $table;

                // Import columns
                foreach ($tableData['columns'] ?? [] as $columnData) {
                    $column = $table->columns()->create([
                        'name' => $columnData['name'],
                        'type' => $columnData['type'],
                        'length' => $columnData['length'] ?? null,
                        'nullable' => $columnData['nullable'] ?? true,
                        'default_value' => $columnData['default_value'] ?? null,
                        'is_primary_key' => $columnData['is_primary_key'] ?? false,
                        'is_unique' => $columnData['is_unique'] ?? false,
                        'is_auto_increment' => $columnData['is_auto_increment'] ?? false,
                        'is_unsigned' => $columnData['is_unsigned'] ?? false,
                        'comment' => $columnData['comment'] ?? null,
                        'order' => $columnData['order'] ?? 0,
                    ]);

                    $columnMapping[($tableData['id'] ?? $tableData['name']) . '.' . ($columnData['id'] ?? $columnData['name'])] = $column->id;
                }
            }

            // Import relationships
            foreach ($validated['schema']['relationships'] ?? [] as $relData) {
                $fromTableId = $tableMapping[$relData['from_table_id']] ?? null;
                $toTableId = $tableMapping[$relData['to_table_id']] ?? null;
                
                // Try to find columns by ID or name
                $fromColumnId = null;
                $toColumnId = null;

                if ($fromTableId && $toTableId) {
                    $fromTable = $project->tables()->find($fromTableId);
                    $toTable = $project->tables()->find($toTableId);

                    if ($fromTable && $toTable) {
                        // Find from column
                        foreach ($fromTable->columns as $col) {
                            if ($col->id == $relData['from_column_id'] || $col->name == ($relData['from_column_name'] ?? '')) {
                                $fromColumnId = $col->id;
                                break;
                            }
                        }

                        // Find to column
                        foreach ($toTable->columns as $col) {
                            if ($col->id == $relData['to_column_id'] || $col->name == ($relData['to_column_name'] ?? '')) {
                                $toColumnId = $col->id;
                                break;
                            }
                        }
                    }
                }

                if ($fromTableId && $toTableId && $fromColumnId && $toColumnId) {
                    $relationship = $project->relationships()->create([
                        'from_table_id' => $fromTableId,
                        'to_table_id' => $toTableId,
                        'from_column_id' => $fromColumnId,
                        'to_column_id' => $toColumnId,
                        'type' => $relData['type'] ?? 'one-to-many',
                        'name' => $relData['name'] ?? 'fk_' . time() . '_' . uniqid(),
                        'on_delete' => $relData['on_delete'] ?? 'cascade',
                        'on_update' => $relData['on_update'] ?? 'cascade',
                    ]);

                    $importedRelationships[] = $relationship;
                }
            }

            return response()->json([
                'message' => 'JSON schema imported successfully',
                'stats' => [
                    'tables_created' => count($importedTables),
                    'relationships_created' => count($importedRelationships),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to import JSON schema: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Authorize that the user owns the project.
     */
    private function authorizeProject(Request $request, Project $project): void
    {
        if ($project->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized access to project');
        }
    }
}
