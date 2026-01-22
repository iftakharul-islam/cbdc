<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SchemaRelationship;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchemaRelationshipController extends Controller
{
    /**
     * Store a newly created relationship.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'from_table_id' => ['required', 'exists:schema_tables,id'],
            'to_table_id' => ['required', 'exists:schema_tables,id'],
            'from_column_id' => ['required', 'exists:schema_columns,id'],
            'to_column_id' => ['required', 'exists:schema_columns,id'],
            'type' => ['required', Rule::in(['one-to-one', 'one-to-many', 'many-to-many'])],
            'name' => ['nullable', 'string', 'max:255'],
            'on_delete' => ['nullable', Rule::in(['cascade', 'set null', 'restrict', 'no action'])],
            'on_update' => ['nullable', Rule::in(['cascade', 'set null', 'restrict', 'no action'])],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeProject($request, $project);

        // Verify that all tables/columns belong to this project
        $fromTableBelongs = $project->tables()->where('id', $validated['from_table_id'])->exists();
        $toTableBelongs = $project->tables()->where('id', $validated['to_table_id'])->exists();

        if (!$fromTableBelongs || !$toTableBelongs) {
            return response()->json([
                'message' => 'Tables must belong to the specified project',
            ], 422);
        }

        // Check if relationship already exists
        $exists = SchemaRelationship::where('project_id', $project->id)
            ->where('from_table_id', $validated['from_table_id'])
            ->where('from_column_id', $validated['from_column_id'])
            ->where('to_table_id', $validated['to_table_id'])
            ->where('to_column_id', $validated['to_column_id'])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'This relationship already exists',
            ], 422);
        }

        // Generate FK name if not provided
        if (empty($validated['name'])) {
            $validated['name'] = 'fk_' . time() . '_' . uniqid();
        }

        $relationship = SchemaRelationship::create($validated);

        return response()->json([
            'message' => 'Relationship created successfully',
            'relationship' => $relationship->load(['fromTable', 'toTable', 'fromColumn', 'toColumn']),
        ], 201);
    }

    /**
     * Update the specified relationship.
     */
    public function update(Request $request, SchemaRelationship $relationship): JsonResponse
    {
        $this->authorizeProject($request, $relationship->project);

        $validated = $request->validate([
            'type' => ['sometimes', 'required', Rule::in(['one-to-one', 'one-to-many', 'many-to-many'])],
            'name' => ['nullable', 'string', 'max:255'],
            'on_delete' => ['nullable', Rule::in(['cascade', 'set null', 'restrict', 'no action'])],
            'on_update' => ['nullable', Rule::in(['cascade', 'set null', 'restrict', 'no action'])],
        ]);

        $relationship->update($validated);

        return response()->json([
            'message' => 'Relationship updated successfully',
            'relationship' => $relationship->fresh()->load(['fromTable', 'toTable', 'fromColumn', 'toColumn']),
        ]);
    }

    /**
     * Remove the specified relationship.
     */
    public function destroy(Request $request, SchemaRelationship $relationship): JsonResponse
    {
        $this->authorizeProject($request, $relationship->project);

        $relationship->delete();

        return response()->json([
            'message' => 'Relationship deleted successfully',
        ]);
    }

    /**
     * Get all relationships for a project.
     */
    public function byProject(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $relationships = $project->relationships()
            ->with(['fromTable', 'toTable', 'fromColumn', 'toColumn'])
            ->get();

        return response()->json([
            'relationships' => $relationships,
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
