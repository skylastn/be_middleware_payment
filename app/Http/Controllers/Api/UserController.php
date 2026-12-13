<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Helper\LogHelper;
use App\Http\Helper\PaginationHelper;
use App\Http\Helper\ResponseHelper;
use App\Model\Request\User\SaveUserRequest;
use App\Model\Response\User\UserAdminResource;
use App\Services\System\UserService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(private UserService $service) {}

    public function index(Request $request): JsonResponse
    {
        $users = $this->service->list(
            $request->query('search'),
            $request->query('role'),
            PaginationHelper::perPage($request)
        );
        $users->setCollection($users->getCollection()->map(fn ($user) => new UserAdminResource($user)));

        return ResponseHelper::formatPagination($users);
    }

    public function show(int|string $id): JsonResponse
    {
        try {
            return ResponseHelper::successResponse(new UserAdminResource($this->service->detail($id)));
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), $ex->getCode() ?: 400);
        }
    }

    public function store(SaveUserRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $user = $this->service->create($request->validated());
            DB::commit();

            return ResponseHelper::successResponse(new UserAdminResource($user), 'Success Create User', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function update(SaveUserRequest $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $user = $this->service->update($id, $request->validated());
            DB::commit();

            return ResponseHelper::successResponse(new UserAdminResource($user), 'Success Update User');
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

            return ResponseHelper::successResponse(null, 'Success Delete User');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }
}
