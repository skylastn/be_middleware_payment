<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectSlug;
use App\Http\Controllers\Controller;
use App\Http\Helper\FormatHelper;
use App\Http\Helper\LogHelper;
use App\Http\Helper\ResponseHelper;
use App\Model\Request\Payment\CreatePaymentRequest;
use App\Model\Request\Payment\PaymentCategory\CreatePaymentCategoryRequest;
use App\Model\Request\Payment\PaymentGateway\CreatePaymentGatewayRequest;
use App\Model\Request\Payment\PaymentMethod\CreatePaymentMethodRequest;
use App\Model\Request\Payment\PaymentRepository\CreatePaymentRepositoryRequest;
use App\Model\Request\Payment\Setting\CreateSettingRequest;
use App\Model\Response\Payment\PaymentMethod\PaymentMethodResource;
use App\Model\Response\Payment\PaymentRepository\PaymentRepositoryResource;
use App\Services\Payment\BankAgiService;
use App\Services\Payment\DuitkuService;
use App\Services\Payment\MidtransService;
use App\Services\Payment\OrderService;
use App\Services\Payment\PaprikaService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\SPNPayService;
use App\Services\Payment\StripeService;
use App\Services\Payment\XenditService;
use App\Services\System\AccessService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    private PaymentService $paymentService;

    private OrderService $orderService;

    private DuitkuService $duitkuService;

    private MidtransService $midtransService;

    private XenditService $xenditService;

    private SPNPayService $spnPayService;

    private StripeService $stripeService;

    private PaprikaService $paprikaService;

    private BankAgiService $bankAgiService;

    private AccessService $accessService;

    public function __construct(
        PaymentService $paymentService,
        OrderService $orderService,
        DuitkuService $duitkuService,
        MidtransService $midtransService,
        XenditService $xenditService,
        SPNPayService $spnPayService,
        StripeService $stripeService,
        PaprikaService $paprikaService,
        BankAgiService $bankAgiService,
        AccessService $accessService,
    ) {
        $this->paymentService = $paymentService;
        $this->orderService = $orderService;
        $this->duitkuService = $duitkuService;
        $this->midtransService = $midtransService;
        $this->xenditService = $xenditService;
        $this->spnPayService = $spnPayService;
        $this->stripeService = $stripeService;
        $this->paprikaService = $paprikaService;
        $this->bankAgiService = $bankAgiService;
        $this->accessService = $accessService;
    }

    public function getPaymentCategory(Request $request): JsonResponse
    {
        if (! $request->has('page') && ! $request->has('search') && ! $request->has('per_page') && ! $request->has('perPage') && ! auth('sanctum')->check()) {
            return ResponseHelper::successResponse($this->paymentService->getListPaymentCategory());
        }

        return ResponseHelper::formatPagination($this->paymentService->getPaginatedPaymentCategory($request));
    }

    public function getPaymentMethod(Request $request): JsonResponse
    {
        if (! $request->has('page') && ! $request->has('search') && ! $request->has('per_page') && ! $request->has('perPage') && ! auth('sanctum')->check()) {
            return ResponseHelper::successResponse($this->paymentService->getListPaymentMethod($request, true));
        }

        return ResponseHelper::formatPagination($this->paymentService->getPaginatedPaymentMethod($request));
    }

    public function getDetailPaymentMethod(Request $request): JsonResponse
    {
        $key = $request->query('key', $request->query('value'));
        $paymentGatewayId = $request->query('payment_gateway_id', $request->query('paymentGatewayId'));
        $paymentGatewayKey = $request->query('payment_gateway_key', $request->query('paymentGatewayKey', $request->query('from')));
        $onlyActive = auth('sanctum')->check() ? null : true;
        $result = $this->paymentService->getDetailPaymentMethod($key, $paymentGatewayId, $onlyActive, $paymentGatewayKey);

        return ResponseHelper::successResponse($result ? new PaymentMethodResource($result) : null);
    }

    public function createPayment(CreatePaymentRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $project = $request->attributes->get('project');
            $order = $this->orderService->detailByReferenceAndKey($request->reference, $project->type);
            if (! FormatHelper::isNotEmpty($order)) {
                throw new Exception('Order Not Found', 404);
            }

            $result = match ($project->getSlug()) {
                ProjectSlug::DUITKU => $this->duitkuService->createOrderPaymentDuitku($request, $project, $order),
                ProjectSlug::SPNPAY => $this->spnPayService->createOrderPaymentSPNPay($request, $project, $order),
                ProjectSlug::STRIPE => $this->stripeService->order($request, $project),
                ProjectSlug::PAPRIKA => $this->paprikaService->orderPaprika($request, $project),
                ProjectSlug::BANK_AGI => $this->bankAgiService->order($request, $project, $order),
                default => throw new Exception('Undefined Project'),
            };

            DB::commit();

            return ResponseHelper::successResponse($result);
        } catch (Exception $ex) {
            DB::rollBack();
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function getPaymentGateway(Request $request): JsonResponse
    {
        return ResponseHelper::formatPagination($this->paymentService->getPaginatedPaymentGateway($request));
    }

    public function getPaymentRepository(Request $request): JsonResponse
    {
        $repositories = $this->paymentService->getPaginatedPaymentRepository(
            $request,
            $this->accessService->allowedRepositoryIds($request->user())
        );
        $includeCredentials = (bool) $request->user()?->isAdmin();
        $repositories->setCollection($repositories->getCollection()->map(fn ($repository) => new PaymentRepositoryResource($repository, $includeCredentials)));

        return ResponseHelper::formatPagination($repositories);
    }

    public function getSetting(Request $request): JsonResponse
    {
        return ResponseHelper::formatPagination($this->paymentService->getPaginatedSetting($request));
    }

    public function showPaymentCategory(int|string $id): JsonResponse
    {
        $category = $this->paymentService->getPaymentCategoryById($id);
        if (! $category) {
            return ResponseHelper::failedResponse('Payment Category Not Found', 'Not Found', 404);
        }

        return ResponseHelper::successResponse($category);
    }

    public function createPaymentCategory(CreatePaymentCategoryRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $category = $this->paymentService->createPaymentCategory($request->validated());
            DB::commit();

            return ResponseHelper::successResponse($category, 'Success Create Payment Category', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function updatePaymentCategory(CreatePaymentCategoryRequest $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $category = $this->paymentService->updatePaymentCategory($id, $request->validated());
            DB::commit();

            return ResponseHelper::successResponse($category);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function deletePaymentCategory(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->paymentService->deletePaymentCategory($id);
            DB::commit();

            return ResponseHelper::successResponse(null, 'Success Delete Payment Category');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function showPaymentMethod(int|string $id): JsonResponse
    {
        $method = $this->paymentService->getPaymentMethodById($id);
        if (! $method) {
            return ResponseHelper::failedResponse('Payment Method Not Found', 'Not Found', 404);
        }

        return ResponseHelper::successResponse(new PaymentMethodResource($method));
    }

    public function createPaymentMethod(CreatePaymentMethodRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $method = $this->paymentService->createPaymentMethod($request->validated());
            DB::commit();

            return ResponseHelper::successResponse(new PaymentMethodResource($method), 'Success Create Payment Method', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function updatePaymentMethod(CreatePaymentMethodRequest $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $method = $this->paymentService->updatePaymentMethod($id, $request->validated());
            DB::commit();

            return ResponseHelper::successResponse(new PaymentMethodResource($method));
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function deletePaymentMethod(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->paymentService->deletePaymentMethod($id);
            DB::commit();

            return ResponseHelper::successResponse(null, 'Success Delete Payment Method');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function togglePaymentMethod(Request $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $isActive = $request->has('is_active') ? $request->boolean('is_active') : null;
            $method = $this->paymentService->togglePaymentMethod($id, $isActive);
            DB::commit();

            return ResponseHelper::successResponse(
                new PaymentMethodResource($method),
                $method->getIsActive() ? 'Payment method activated' : 'Payment method deactivated'
            );
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function showPaymentGateway(int|string $id): JsonResponse
    {
        $gateway = $this->paymentService->getPaymentGatewayById($id);
        if (! $gateway) {
            return ResponseHelper::failedResponse('Payment Gateway Not Found', 'Not Found', 404);
        }

        return ResponseHelper::successResponse($gateway);
    }

    public function createPaymentGateway(CreatePaymentGatewayRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $gateway = $this->paymentService->createPaymentGateway($request->validated());
            DB::commit();

            return ResponseHelper::successResponse($gateway, 'Success Create Payment Gateway', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function updatePaymentGateway(CreatePaymentGatewayRequest $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $gateway = $this->paymentService->updatePaymentGateway($id, $request->validated());
            DB::commit();

            return ResponseHelper::successResponse($gateway);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function deletePaymentGateway(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->paymentService->deletePaymentGateway($id);
            DB::commit();

            return ResponseHelper::successResponse(null, 'Success Delete Payment Gateway');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function showPaymentRepository(int|string $id): JsonResponse
    {
        $repository = $this->paymentService->getPaymentRepositoryById($id);
        if (! $repository || ! $this->accessService->canAccessRepository(request()->user(), (string) $repository->getAttribute('id'))) {
            return ResponseHelper::failedResponse('Payment Repository Not Found', 'Not Found', 404);
        }

        return ResponseHelper::successResponse(new PaymentRepositoryResource($repository, (bool) request()->user()?->isAdmin()));
    }

    public function testOrder(Request $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $repository = $this->paymentService->getPaymentRepositoryById($id);
            if (! $repository || ! $this->accessService->canAccessRepository($request->user(), (string) $repository->getAttribute('id'))) {
                return ResponseHelper::failedResponse('Payment Repository Not Found', 'Not Found', 404);
            }

            $testData = $this->paymentService->testCreateOrder($repository, $request->all());
            $simulatedRequest = $testData['request'];
            $project = $testData['project'];
            $slug = $testData['slug'];

            $result = match ($slug) {
                ProjectSlug::DUITKU => $this->duitkuService->orderDuitku($simulatedRequest, $project),
                ProjectSlug::MIDTRANS => $this->midtransService->orderMidtrans($simulatedRequest, $project),
                ProjectSlug::XENDIT => $this->xenditService->order($simulatedRequest, $project),
                ProjectSlug::SPNPAY => $this->spnPayService->createOrderSPNPay($simulatedRequest, $project),
                ProjectSlug::STRIPE => $this->stripeService->order($simulatedRequest, $project),
                ProjectSlug::PAPRIKA => $this->paprikaService->orderPaprika($simulatedRequest, $project),
                ProjectSlug::BANK_AGI => $this->bankAgiService->order($simulatedRequest, $project),
                default => throw new Exception('Undefined Project'),
            };

            DB::commit();

            return ResponseHelper::successResponse([
                'success' => true,
                'gateway' => $testData['gateway'],
                'mode' => $testData['mode'],
                'repository_id' => $repository->id,
                'order_reference' => 'TEST-'.$testData['order_number'],
                'amount' => $testData['amount'],
                'currency' => strtoupper($testData['currency']),
                'version' => $testData['version'],
                'checkout_url' => $result['link'] ?? $result['url'] ?? $result['invoice_url'] ?? $result['paymentUrl'] ?? null,
                'raw_result' => $result,
            ], 'Test order created successfully on gateway.');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine(), $ex->getFile());
        }
    }

    public function createPaymentRepository(CreatePaymentRepositoryRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $repository = $this->paymentService->createPaymentRepository($this->paymentRepositoryPayload($request));
            DB::commit();

            return ResponseHelper::successResponse(new PaymentRepositoryResource($repository, true), 'Success Create Payment Repository', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function updatePaymentRepository(CreatePaymentRepositoryRequest $request, int|string $id): JsonResponse
    {
        try {
            if (! $this->accessService->canAccessRepository($request->user(), (string) $id)) {
                throw new Exception('Payment Repository Not Found', 404);
            }

            DB::beginTransaction();
            $repository = $this->paymentService->updatePaymentRepository($id, $this->paymentRepositoryPayload($request));
            DB::commit();

            return ResponseHelper::successResponse(new PaymentRepositoryResource($repository, (bool) request()->user()?->isAdmin()));
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function deletePaymentRepository(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->paymentService->deletePaymentRepository($id);
            DB::commit();

            return ResponseHelper::successResponse(null, 'Success Delete Payment Repository');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function showSetting(int|string $id): JsonResponse
    {
        $setting = $this->paymentService->getSettingById($id);
        if (! $setting) {
            return ResponseHelper::failedResponse('Setting Not Found', 'Not Found', 404);
        }

        return ResponseHelper::successResponse($setting);
    }

    public function createSetting(CreateSettingRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $setting = $this->paymentService->createSetting($request->validated());
            DB::commit();

            return ResponseHelper::successResponse($setting, 'Success Create Setting', 201);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function updateSetting(CreateSettingRequest $request, int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $setting = $this->paymentService->updateSetting($id, $request->validated());
            DB::commit();

            return ResponseHelper::successResponse($setting);
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    public function deleteSetting(int|string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->paymentService->deleteSetting($id);
            DB::commit();

            return ResponseHelper::successResponse(null, 'Success Delete Setting');
        } catch (Exception $ex) {
            if (DB::transactionLevel() > 0) {
                DB::rollback();
            }
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function paymentRepositoryPayload(Request $request): array
    {
        $isUpdate = $request->isMethod('put') || $request->isMethod('patch');

        $data = $request->validate([
            'payment_gateway_id' => [$isUpdate ? 'sometimes' : 'required'],
            'key' => ['nullable'],
            'mode' => [$isUpdate ? 'sometimes' : 'required'],
            'value' => ['required'],
        ]);

        if (is_string($data['value'])) {
            $decoded = json_decode($data['value'], true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'value' => ['The value field must be a valid JSON string or object.'],
                ]);
            }
            $data['value'] = $decoded;
        } elseif (! is_array($data['value'])) {
            throw ValidationException::withMessages([
                'value' => ['The value field must be a valid JSON object or array.'],
            ]);
        }

        return $data;
    }
}
