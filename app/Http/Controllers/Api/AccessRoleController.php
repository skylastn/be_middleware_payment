<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Helper\LogHelper;
use App\Http\Helper\PaginationHelper;
use App\Http\Helper\ResponseHelper;
use App\Model\Request\Access\SaveAccessRoleRequest;
use App\Model\Response\Access\AccessRoleResource;
use App\Services\System\AccessRoleService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccessRoleController extends Controller
{
    public function __construct(private AccessRoleService $service) {}

    public function index(Request $request): JsonResponse
    {
        $roles = $this->service->list(
            $request->query('search'),
            PaginationHelper::perPage($request)
        );
        $roles->setCollection($roles->getCollection()->map(fn ($role) => new AccessRoleResource($role)));

        return ResponseHelper::formatPagination($roles);
    }

    public function options(): JsonResponse
    {
        return ResponseHelper::successResponse(
            AccessRoleResource::collection($this->service->options())
        );
    }

    public function show(int|string $id): JsonResponse
    {
        try {
            return ResponseHelper::successResponse(new AccessRoleResource($this->service->detail($id)));
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), $ex->getCode() ?: 400);
        }
    }

    public function store(SaveAccessRoleRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $role = $this->service->create($request->validated());
            DB::commit();

            return ResponseHelper::successResponse(new AccessRoleResource($role), 'Success Create Access Role', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function update(SaveAccessRoleRequest $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $role = $this->service->update($id, $request->validated());
            DB::commit();

            return ResponseHelper::successResponse(new AccessRoleResource($role), 'Success Update Access Role');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function delete(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->service->delete($id);
            DB::commit();

            return ResponseHelper::successResponse(null, 'Success Delete Access Role');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }
}
