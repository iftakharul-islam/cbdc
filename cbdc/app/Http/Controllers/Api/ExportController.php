<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ExportController extends Controller
{
    public function __construct(
        private ExportService $exportService
    ) {}

    /**
     * Export project schema as SQL.
     */
    public function exportSql(Request $request, Project $project): Response
    {
        $this->authorizeProject($request, $project);

        $sql = $this->exportService->toSql($project);

        return response($sql, 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $project->name . '.sql"',
        ]);
    }

    /**
     * Preview SQL export (JSON response with SQL string).
     */
    public function previewSql(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $sql = $this->exportService->toSql($project);

        return response()->json([
            'sql' => $sql,
            'database_type' => $project->database_type,
        ]);
    }

    /**
     * Export project schema as JSON.
     */
    public function exportJson(Request $request, Project $project): Response
    {
        $this->authorizeProject($request, $project);

        $json = $this->exportService->toJson($project);

        return response($json, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="' . $project->name . '.json"',
        ]);
    }

    /**
     * Export project schema as CSV.
     */
    public function exportCsv(Request $request, Project $project): Response
    {
        $this->authorizeProject($request, $project);

        $csv = $this->exportService->toCsv($project);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $project->name . '.csv"',
        ]);
    }

    /**
     * Export project schema as Laravel migrations.
     */
    public function exportLaravelMigration(Request $request, Project $project): Response
    {
        $this->authorizeProject($request, $project);

        $migrations = $this->exportService->toLaravelMigration($project);

        return response($migrations, 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $project->name . '_migrations.php"',
        ]);
    }

    /**
     * Preview Laravel migration export.
     */
    public function previewLaravelMigration(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request, $project);

        $migrations = $this->exportService->toLaravelMigration($project);

        return response()->json([
            'migrations' => $migrations,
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
