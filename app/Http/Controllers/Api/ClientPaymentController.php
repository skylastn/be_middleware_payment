<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProjectSlug;
use App\Http\Controllers\Controller;
use App\Http\Helper\FormatHelper;
use App\Http\Helper\LogHelper;
use App\Http\Helper\ResponseHelper;
use App\Interface\RedisServiceInterface;
use App\Model\Response\Order\OrderResource;
use App\Model\Response\Order\OrderStatusResource;
use App\Model\Response\Payment\PaymentMethod\PaymentMethodResource;
use App\Services\Payment\BankAgiService;
use App\Services\Payment\DuitkuService;
use App\Services\Payment\MidtransService;
use App\Services\Payment\OrderService;
use App\Services\Payment\PaprikaService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\SPNPayService;
use App\Services\Payment\StripeService;
use App\Services\Payment\XenditService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClientPaymentController extends Controller
{
    private OrderService $orderService;

    private PaymentService $paymentService;

    private DuitkuService $duitkuService;

    private MidtransService $midtransService;

    private XenditService $xenditService;

    private StripeService $stripeService;

    private SPNPayService $spnPayService;

    private PaprikaService $paprikaService;

    private BankAgiService $bankAgiService;

    private RedisServiceInterface $redisService;

    public function __construct(
        ?OrderService $orderService = null,
        ?PaymentService $paymentService = null,
        ?DuitkuService $duitkuService = null,
        ?StripeService $stripeService = null,
        ?SPNPayService $spnPayService = null,
        ?PaprikaService $paprikaService = null,
        ?RedisServiceInterface $redisService = null,
        ?BankAgiService $bankAgiService = null,
        ?MidtransService $midtransService = null,
        ?XenditService $xenditService = null,
    ) {
        $this->orderService = $orderService ?? new OrderService;
        $this->paymentService = $paymentService ?? new PaymentService;
        $this->duitkuService = $duitkuService ?? new DuitkuService;
        $this->midtransService = $midtransService ?? new MidtransService;
        $this->xenditService = $xenditService ?? new XenditService;
        $this->stripeService = $stripeService ?? new StripeService;
        $this->spnPayService = $spnPayService ?? new SPNPayService;
        $this->paprikaService = $paprikaService ?? new PaprikaService;
        $this->bankAgiService = $bankAgiService ?? new BankAgiService;
        $this->redisService = $redisService ?? app(RedisServiceInterface::class);
    }

    public function detail(Request $request): JsonResponse
    {
        try {
            $project = $request->attributes->get('project');
            $response = $this->orderService->detailByReferenceAndKey($request->reference, $project->type);

            if (! FormatHelper::isNotEmpty($response)) {
                throw new Exception('Unknown Order', 400);
            }

            return ResponseHelper::successResponse(new OrderResource($response));
        } catch (Exception $ex) {
            $error['line'] = $ex->getLine();
            $error['message'] = $ex->getMessage();
            $error['file'] = $ex->getFile();
            Log::error($error);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine(), $ex->getFile());
        }
    }

    public function checkOrderStatus(Request $request): JsonResponse
    {
        try {
            $project = $request->attributes->get('project');
            $order = $this->orderService->detailByReferenceAndKey($request->reference, $project->type);
            if (! FormatHelper::isNotEmpty($order)) {
                throw new Exception('Order Not Found');
            }

            $slug = $project->getSlug();
            $raw = match ($slug) {
                ProjectSlug::DUITKU => $this->duitkuService->checkStatus($order),
                ProjectSlug::MIDTRANS => $this->midtransService->checkStatus($order),
                ProjectSlug::XENDIT => $this->xenditService->checkStatus($order),
                ProjectSlug::STRIPE => $this->stripeService->checkStatus($order),
                ProjectSlug::BANK_AGI => $this->bankAgiService->checkStatus($order),
                default => throw new Exception("Status check is not supported for gateway: {$slug->value}"),
            };

            return ResponseHelper::successResponse(new OrderStatusResource($order, $slug, $raw));
        } catch (Exception $ex) {
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine());
        }
    }

    public function createPayment(Request $request): JsonResponse
    {
        $lockKey = null;
        try {
            $reference = $request->reference ?? $request->input('reference');
            if ($reference) {
                $lockKey = "lock:client:payment:{$reference}";
                if (! $this->redisService->lock($lockKey, 30)) {
                    return ResponseHelper::failedResponse(
                        'Payment request is already being processed. Please wait.',
                        'Duplicate Payment Request',
                        409
                    );
                }
            }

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
                default => throw new Exception("Unsupported payment gateway for client checkout: {$project->getSlug()->value}"),
            };

            DB::commit();

            return ResponseHelper::successResponse($result);
        } catch (Exception $ex) {
            DB::rollBack();
            LogHelper::sendErrorLog($ex);

            return ResponseHelper::failedResponse($ex->getMessage(), $ex->getMessage(), 400, $ex->getLine(), $ex->getFile());
        } finally {
            if ($lockKey) {
                $this->redisService->unlock($lockKey);
            }
        }
    }

    public function getPaymentCategory(): JsonResponse
    {
        return ResponseHelper::successResponse($this->paymentService->getListPaymentCategory());
    }

    public function getPaymentMethod(Request $request): JsonResponse
    {
        $result = $this->paymentService->getListPaymentMethod($request, true);

        return ResponseHelper::successResponse(PaymentMethodResource::collection($result));
    }

    public function getDetailPaymentMethod(Request $request): JsonResponse
    {
        $key = $request->query('key', $request->query('value'));
        $paymentGatewayId = $request->query('payment_gateway_id', $request->query('paymentGatewayId'));
        $paymentGatewayKey = $request->query('payment_gateway_key', $request->query('paymentGatewayKey', $request->query('from')));
        $result = $this->paymentService->getDetailPaymentMethod($key, $paymentGatewayId, true, $paymentGatewayKey);

        return ResponseHelper::successResponse($result ? new PaymentMethodResource($result) : null);
    }
}
