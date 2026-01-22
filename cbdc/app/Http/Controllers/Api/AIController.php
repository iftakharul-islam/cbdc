<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SchemaRelationship;
use App\Models\SchemaTable;
use App\Services\AISchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIController extends Controller
{
    public function __construct(
        private AISchemaService $aiService
    ) {}

    /**
     * Detect potential relationships in a project.
     */
    public function detectRelationships(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $detected = $this->aiService->detectRelationships($project);

        // Filter out already existing relationships
        $existing = $project->relationships()
            ->get()
            ->map(fn($r) => $r->from_table_id . '-' . $r->from_column_id . '-' . $r->to_table_id . '-' . $r->to_column_id)
            ->toArray();

        $suggestions = array_filter($detected, function ($rel) use ($existing) {
            $key = $rel['from_table_id'] . '-' . $rel['from_column_id'] . '-' . $rel['to_table_id'] . '-' . $rel['to_column_id'];
            return !in_array($key, $existing);
        });

        return response()->json([
            'suggestions' => array_values($suggestions),
            'total_detected' => count($detected),
            'new_suggestions' => count($suggestions),
        ]);
    }

    /**
     * Apply detected relationships to a project.
     */
    public function applyRelationships(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $validated = $request->validate([
            'relationships' => ['required', 'array'],
            'relationships.*.from_table_id' => ['required', 'exists:schema_tables,id'],
            'relationships.*.to_table_id' => ['required', 'exists:schema_tables,id'],
            'relationships.*.from_column_id' => ['required', 'exists:schema_columns,id'],
            'relationships.*.to_column_id' => ['required', 'exists:schema_columns,id'],
            'relationships.*.type' => ['required', 'in:one-to-one,one-to-many,many-to-many'],
        ]);

        $created = [];

        foreach ($validated['relationships'] as $relData) {
            // Verify tables belong to this project
            $fromTable = SchemaTable::where('id', $relData['from_table_id'])
                ->where('project_id', $project->id)
                ->first();
            $toTable = SchemaTable::where('id', $relData['to_table_id'])
                ->where('project_id', $project->id)
                ->first();

            if (!$fromTable || !$toTable) {
                continue;
            }

            // Check if relationship already exists
            $exists = SchemaRelationship::where('project_id', $project->id)
                ->where('from_table_id', $relData['from_table_id'])
                ->where('from_column_id', $relData['from_column_id'])
                ->where('to_table_id', $relData['to_table_id'])
                ->where('to_column_id', $relData['to_column_id'])
                ->exists();

            if (!$exists) {
                $relationship = SchemaRelationship::create([
                    'project_id' => $project->id,
                    'from_table_id' => $relData['from_table_id'],
                    'to_table_id' => $relData['to_table_id'],
                    'from_column_id' => $relData['from_column_id'],
                    'to_column_id' => $relData['to_column_id'],
                    'type' => $relData['type'],
                    'name' => 'fk_' . time() . '_' . uniqid(),
                    'on_delete' => 'cascade',
                    'on_update' => 'cascade',
                ]);

                $created[] = $relationship->load(['fromTable', 'toTable', 'fromColumn', 'toColumn']);
            }
        }

        return response()->json([
            'message' => count($created) . ' relationships created',
            'relationships' => $created,
        ]);
    }

    /**
     * Infer data types for columns.
     */
    public function inferDataTypes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'columns' => ['required', 'array'],
            'columns.*.name' => ['required', 'string'],
            'columns.*.type' => ['nullable', 'string'],
            'columns.*.length' => ['nullable', 'string'],
            'table_name' => ['nullable', 'string'],
        ]);

        $suggestions = $this->aiService->inferDataTypes(
            $validated['columns'],
            $validated['table_name'] ?? ''
        );

        return response()->json([
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Suggest indexes for a table.
     */
    public function suggestIndexes(Request $request, SchemaTable $table): JsonResponse
    {
        $this->authorizeProject($request, $table->project);

        $suggestions = $this->aiService->suggestIndexes($table);

        return response()->json([
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Suggest schema normalization improvements.
     */
    public function suggestNormalization(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $suggestions = $this->aiService->suggestNormalization($project);

        return response()->json([
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Generate table structure from natural language description.
     */
    public function generateFromDescription(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:2000'],
        ]);

        // Parse natural language to suggest table structure
        $description = strtolower($validated['description']);
        $suggestions = [];

        // Common entity patterns
        $entityPatterns = [
            'user' => [
                'name' => 'users',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'name', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'email', 'type' => 'varchar', 'length' => '255', 'is_unique' => true],
                    ['name' => 'password', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ],
            'product' => [
                'name' => 'products',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'name', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'description', 'type' => 'text', 'nullable' => true],
                    ['name' => 'price', 'type' => 'decimal', 'length' => '10,2'],
                    ['name' => 'sku', 'type' => 'varchar', 'length' => '100', 'is_unique' => true],
                    ['name' => 'stock', 'type' => 'int', 'default_value' => '0'],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ],
            'order' => [
                'name' => 'orders',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'user_id', 'type' => 'bigint', 'is_unsigned' => true],
                    ['name' => 'total', 'type' => 'decimal', 'length' => '10,2'],
                    ['name' => 'status', 'type' => 'varchar', 'length' => '50'],
                    ['name' => 'notes', 'type' => 'text', 'nullable' => true],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ],
            'post' => [
                'name' => 'posts',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'user_id', 'type' => 'bigint', 'is_unsigned' => true],
                    ['name' => 'title', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'slug', 'type' => 'varchar', 'length' => '255', 'is_unique' => true],
                    ['name' => 'content', 'type' => 'text'],
                    ['name' => 'published_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ],
            'category' => [
                'name' => 'categories',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'name', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'slug', 'type' => 'varchar', 'length' => '255', 'is_unique' => true],
                    ['name' => 'parent_id', 'type' => 'bigint', 'nullable' => true, 'is_unsigned' => true],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ],
            'comment' => [
                'name' => 'comments',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'user_id', 'type' => 'bigint', 'is_unsigned' => true],
                    ['name' => 'commentable_type', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'commentable_id', 'type' => 'bigint', 'is_unsigned' => true],
                    ['name' => 'content', 'type' => 'text'],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ],
        ];

        foreach ($entityPatterns as $keyword => $template) {
            if (str_contains($description, $keyword)) {
                $suggestions[] = $template;
            }
        }

        // If no specific patterns matched, create a generic table
        if (empty($suggestions)) {
            $suggestions[] = [
                'name' => 'items',
                'columns' => [
                    ['name' => 'id', 'type' => 'bigint', 'is_primary_key' => true, 'is_auto_increment' => true],
                    ['name' => 'name', 'type' => 'varchar', 'length' => '255'],
                    ['name' => 'created_at', 'type' => 'timestamp', 'nullable' => true],
                    ['name' => 'updated_at', 'type' => 'timestamp', 'nullable' => true],
                ],
            ];
        }

        return response()->json([
            'suggestions' => $suggestions,
            'message' => 'Generated ' . count($suggestions) . ' table suggestions based on your description',
        ]);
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
