<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    /**
     * Display a listing of the user's projects.
     */
    public function index(Request $request): JsonResponse
    {
        $projects = $request->user()
            ->projects()
            ->withCount('tables')
            ->orderBy('updated_at', 'desc')
            ->paginate(20);

        return response()->json($projects);
    }

    /**
     * Store a newly created project.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'database_type' => ['required', Rule::in(['mysql', 'postgresql', 'sqlite', 'sqlserver'])],
            'settings' => ['nullable', 'array'],
        ]);

        $project = $request->user()->projects()->create($validated);

        return response()->json([
            'message' => 'Project created successfully',
            'project' => $project,
        ], 201);
    }

    /**
     * Display the specified project with full schema.
     */
    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        return response()->json([
            'project' => $project->getFullSchema(),
        ]);
    }

    /**
     * Update the specified project.
     */
    public function update(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'database_type' => ['sometimes', 'required', Rule::in(['mysql', 'postgresql', 'sqlite', 'sqlserver'])],
            'settings' => ['nullable', 'array'],
        ]);

        $project->update($validated);

        return response()->json([
            'message' => 'Project updated successfully',
            'project' => $project->fresh(),
        ]);
    }

    /**
     * Remove the specified project.
     */
    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $project->delete();

        return response()->json([
            'message' => 'Project deleted successfully',
        ]);
    }

    /**
     * Duplicate the specified project.
     */
    public function duplicate(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $newProject = $project->replicate();
        $newProject->name = $project->name . ' (Copy)';
        $newProject->user_id = $request->user()->id;
        $newProject->save();

        // Duplicate tables and columns
        $tableMapping = [];
        $columnMapping = [];

        foreach ($project->tables as $table) {
            $newTable = $table->replicate();
            $newTable->project_id = $newProject->id;
            $newTable->save();
            $tableMapping[$table->id] = $newTable->id;

            foreach ($table->columns as $column) {
                $newColumn = $column->replicate();
                $newColumn->schema_table_id = $newTable->id;
                $newColumn->save();
                $columnMapping[$column->id] = $newColumn->id;
            }

            foreach ($table->indexes as $index) {
                $newIndex = $index->replicate();
                $newIndex->schema_table_id = $newTable->id;
                $newIndex->save();
            }
        }

        // Duplicate relationships with new IDs
        foreach ($project->relationships as $relationship) {
            $newRelationship = $relationship->replicate();
            $newRelationship->project_id = $newProject->id;
            $newRelationship->from_table_id = $tableMapping[$relationship->from_table_id] ?? null;
            $newRelationship->to_table_id = $tableMapping[$relationship->to_table_id] ?? null;
            $newRelationship->from_column_id = $columnMapping[$relationship->from_column_id] ?? null;
            $newRelationship->to_column_id = $columnMapping[$relationship->to_column_id] ?? null;
            
            if ($newRelationship->from_table_id && $newRelationship->to_table_id) {
                $newRelationship->save();
            }
        }

        return response()->json([
            'message' => 'Project duplicated successfully',
            'project' => $newProject->getFullSchema(),
        ], 201);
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
