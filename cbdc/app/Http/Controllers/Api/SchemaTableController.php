<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SchemaTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchemaTableController extends Controller
{
    /**
     * Store a newly created table.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'comment' => ['nullable', 'string', 'max:500'],
            'position' => ['nullable', 'array'],
            'position.x' => ['nullable', 'numeric'],
            'position.y' => ['nullable', 'numeric'],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeProject($request, $project);

        // Check for duplicate table name in project
        $exists = $project->tables()->where('name', $validated['name'])->exists();
        if ($exists) {
            return response()->json([
                'message' => 'A table with this name already exists in the project',
            ], 422);
        }

        $table = $project->tables()->create($validated);

        return response()->json([
            'message' => 'Table created successfully',
            'table' => $table->load('columns', 'indexes'),
        ], 201);
    }

    /**
     * Display the specified table.
     */
    public function show(Request $request, SchemaTable $table): JsonResponse
    {
        $this->authorizeProject($request, $table->project);

        return response()->json([
            'table' => $table->load('columns', 'indexes'),
        ]);
    }

    /**
     * Update the specified table.
     */
    public function update(Request $request, SchemaTable $table): JsonResponse
    {
        $this->authorizeProject($request, $table->project);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'comment' => ['nullable', 'string', 'max:500'],
            'position' => ['nullable', 'array'],
            'position.x' => ['nullable', 'numeric'],
            'position.y' => ['nullable', 'numeric'],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        // Check for duplicate table name if name is being changed
        if (isset($validated['name']) && $validated['name'] !== $table->name) {
            $exists = $table->project->tables()
                ->where('name', $validated['name'])
                ->where('id', '!=', $table->id)
                ->exists();
            if ($exists) {
                return response()->json([
                    'message' => 'A table with this name already exists in the project',
                ], 422);
            }
        }

        $table->update($validated);

        return response()->json([
            'message' => 'Table updated successfully',
            'table' => $table->fresh()->load('columns', 'indexes'),
        ]);
    }

    /**
     * Remove the specified table.
     */
    public function destroy(Request $request, SchemaTable $table): JsonResponse
    {
        $this->authorizeProject($request, $table->project);

        $table->delete();

        return response()->json([
            'message' => 'Table deleted successfully',
        ]);
    }

    /**
     * Update positions for multiple tables (batch update).
     */
    public function updatePositions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'positions' => ['required', 'array'],
            'positions.*.id' => ['required', 'exists:schema_tables,id'],
            'positions.*.position' => ['required', 'array'],
            'positions.*.position.x' => ['required', 'numeric'],
            'positions.*.position.y' => ['required', 'numeric'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeProject($request, $project);

        foreach ($validated['positions'] as $item) {
            $table = SchemaTable::where('id', $item['id'])
                ->where('project_id', $project->id)
                ->first();
            
            if ($table) {
                $table->update(['position' => $item['position']]);
            }
        }

        return response()->json([
            'message' => 'Positions updated successfully',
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
