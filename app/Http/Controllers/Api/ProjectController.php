<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Helper\LogHelper;
use App\Http\Helper\ResponseHelper;
use App\Model\Request\Project\CreateProjectRequest;
use App\Model\Request\Project\UpdateProjectRequest;
use App\Model\Response\Project\ProjectResource;
use App\Services\System\AccessService;
use App\Services\System\ProjectService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    private ProjectService $projectService;

    private AccessService $accessService;

    public function __construct(ProjectService $projectService, AccessService $accessService)
    {
        $this->projectService = $projectService;
        $this->accessService = $accessService;
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $projects = $this->projectService->getListProject(
                $request,
                $this->accessService->allowedProjectIds($request->user())
            );
            $includeCredentials = (bool) $request->user()?->isAdmin();
            $projects->setCollection($projects->getCollection()->map(
                fn ($project) => new ProjectResource($project, $includeCredentials)
            ));

            return ResponseHelper::formatPagination($projects);
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);
            if (stripos($ex->getMessage(), 'unauthorized') !== false) {
                return ResponseHelper::unauthorizedResponse($ex->getMessage());
            }

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function show(Request $request, int|string $id): JsonResponse
    {
        try {
            $project = $this->projectService->getProjectById($id);
            if (! $project || ! $this->accessService->canAccessProject($request->user(), (int) $project->getAttribute('id'))) {
                return ResponseHelper::failedResponse('Project not found', 'Project not found', 404);
            }

            return ResponseHelper::successResponse(
                new ProjectResource($project, (bool) $request->user()?->isAdmin())
            );
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);
            if (stripos($ex->getMessage(), 'unauthorized') !== false) {
                return ResponseHelper::unauthorizedResponse($ex->getMessage());
            }

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function store(CreateProjectRequest $request): JsonResponse
    {
        try {
            $insert = $this->projectService->createWithLog($request);

            return ResponseHelper::successResponse(
                new ProjectResource($insert, (bool) $request->user()?->isAdmin()),
                'Success Create Project'
            );
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function update(UpdateProjectRequest $request, int|string $id): JsonResponse
    {
        try {

            DB::beginTransaction();
            $project = $this->projectService->update($request, $id);
            DB::commit();

            return ResponseHelper::successResponse(
                new ProjectResource($project, (bool) $request->user()?->isAdmin())
            );
        } catch (Exception $ex) {
            DB::rollback();
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function delete(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $project = $this->projectService->delete($id);
            DB::commit();

            return ResponseHelper::successResponse(
                new ProjectResource($project, (bool) request()->user()?->isAdmin())
            );
        } catch (Exception $ex) {
            DB::rollback();
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function logs(Request $request, int|string $id): JsonResponse
    {
        try {
            $this->assertProjectAccess($request, $id);
            $logs = $this->projectService->getProjectLogs($id, $request);

            return ResponseHelper::formatPagination($logs);
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function logKeys(Request $request, int|string $id): JsonResponse
    {
        try {
            $this->assertProjectAccess($request, $id);
            $keys = $this->projectService->getProjectLogKeys($id);

            return ResponseHelper::successResponse($keys, 'Success Get Project Log Keys');
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function clearLogs(Request $request, int|string $id): JsonResponse
    {
        try {
            $this->assertProjectAccess($request, $id);
            $this->projectService->clearProjectLogs($id);

            return ResponseHelper::successResponse(null, 'Success Clear Project Logs');
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function syncMissingLog(): JsonResponse
    {
        try {
            return ResponseHelper::successResponse(
                $this->projectService->syncMissingLogTables(),
                'Success Sync Missing Project Logs',
            );
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    private function assertProjectAccess(Request $request, int|string $id): void
    {
        if (! $this->accessService->canAccessProject($request->user(), (int) $id)) {
            throw new Exception('Project not found', 404);
        }
    }
}
