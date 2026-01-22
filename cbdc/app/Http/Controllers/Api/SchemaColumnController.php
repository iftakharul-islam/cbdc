<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchemaColumn;
use App\Models\SchemaTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchemaColumnController extends Controller
{
    /**
     * Store a newly created column.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schema_table_id' => ['required', 'exists:schema_tables,id'],
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'type' => ['required', 'string', 'max:50'],
            'length' => ['nullable', 'string', 'max:20'],
            'nullable' => ['boolean'],
            'default_value' => ['nullable', 'string', 'max:255'],
            'is_primary_key' => ['boolean'],
            'is_unique' => ['boolean'],
            'is_auto_increment' => ['boolean'],
            'is_unsigned' => ['boolean'],
            'comment' => ['nullable', 'string', 'max:500'],
            'order' => ['nullable', 'integer'],
        ]);

        $table = SchemaTable::findOrFail($validated['schema_table_id']);
        $this->authorizeProject($request, $table->project);

        // Check for duplicate column name in table
        $exists = $table->columns()->where('name', $validated['name'])->exists();
        if ($exists) {
            return response()->json([
                'message' => 'A column with this name already exists in the table',
            ], 422);
        }

        // Set default order if not provided
        if (!isset($validated['order'])) {
            $validated['order'] = $table->columns()->max('order') + 1;
        }

        $column = $table->columns()->create($validated);

        return response()->json([
            'message' => 'Column created successfully',
            'column' => $column,
        ], 201);
    }

    /**
     * Store multiple columns at once.
     */
    public function storeBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schema_table_id' => ['required', 'exists:schema_tables,id'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*.name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'columns.*.type' => ['required', 'string', 'max:50'],
            'columns.*.length' => ['nullable', 'string', 'max:20'],
            'columns.*.nullable' => ['boolean'],
            'columns.*.default_value' => ['nullable', 'string', 'max:255'],
            'columns.*.is_primary_key' => ['boolean'],
            'columns.*.is_unique' => ['boolean'],
            'columns.*.is_auto_increment' => ['boolean'],
            'columns.*.is_unsigned' => ['boolean'],
            'columns.*.comment' => ['nullable', 'string', 'max:500'],
        ]);

        $table = SchemaTable::findOrFail($validated['schema_table_id']);
        $this->authorizeProject($request, $table->project);

        $maxOrder = $table->columns()->max('order') ?? 0;
        $createdColumns = [];

        foreach ($validated['columns'] as $index => $columnData) {
            // Skip if column name already exists
            $exists = $table->columns()->where('name', $columnData['name'])->exists();
            if ($exists) {
                continue;
            }

            $columnData['schema_table_id'] = $table->id;
            $columnData['order'] = $maxOrder + $index + 1;
            $createdColumns[] = $table->columns()->create($columnData);
        }

        return response()->json([
            'message' => count($createdColumns) . ' columns created successfully',
            'columns' => $createdColumns,
        ], 201);
    }

    /**
     * Update the specified column.
     */
    public function update(Request $request, SchemaColumn $column): JsonResponse
    {
        $this->authorizeProject($request, $column->schemaTable->project);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'type' => ['sometimes', 'required', 'string', 'max:50'],
            'length' => ['nullable', 'string', 'max:20'],
            'nullable' => ['boolean'],
            'default_value' => ['nullable', 'string', 'max:255'],
            'is_primary_key' => ['boolean'],
            'is_unique' => ['boolean'],
            'is_auto_increment' => ['boolean'],
            'is_unsigned' => ['boolean'],
            'comment' => ['nullable', 'string', 'max:500'],
            'order' => ['nullable', 'integer'],
        ]);

        // Check for duplicate column name if name is being changed
        if (isset($validated['name']) && $validated['name'] !== $column->name) {
            $exists = $column->schemaTable->columns()
                ->where('name', $validated['name'])
                ->where('id', '!=', $column->id)
                ->exists();
            if ($exists) {
                return response()->json([
                    'message' => 'A column with this name already exists in the table',
                ], 422);
            }
        }

        $column->update($validated);

        return response()->json([
            'message' => 'Column updated successfully',
            'column' => $column->fresh(),
        ]);
    }

    /**
     * Remove the specified column.
     */
    public function destroy(Request $request, SchemaColumn $column): JsonResponse
    {
        $this->authorizeProject($request, $column->schemaTable->project);

        $column->delete();

        return response()->json([
            'message' => 'Column deleted successfully',
        ]);
    }

    /**
     * Reorder columns in a table.
     */
    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schema_table_id' => ['required', 'exists:schema_tables,id'],
            'column_ids' => ['required', 'array'],
            'column_ids.*' => ['required', 'exists:schema_columns,id'],
        ]);

        $table = SchemaTable::findOrFail($validated['schema_table_id']);
        $this->authorizeProject($request, $table->project);

        foreach ($validated['column_ids'] as $order => $columnId) {
            SchemaColumn::where('id', $columnId)
                ->where('schema_table_id', $table->id)
                ->update(['order' => $order]);
        }

        return response()->json([
            'message' => 'Columns reordered successfully',
        ]);
    }

    /**
     * Authorize that the user owns the project.
     */
    private function authorizeProject(Request $request, $project): void
    {
        if ($project->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized access to project');
        }
    }
}
