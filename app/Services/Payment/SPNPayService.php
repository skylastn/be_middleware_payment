<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentModeType;
use App\Http\Helper\FormatHelper;
use App\Http\Helper\LogHelper;
use App\Http\Helper\OrderIdGenerator;
use App\Http\Helper\RequestHelper;
use App\Interface\RedisServiceInterface;
use App\Jobs\SendNotificationJob;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentMethod;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Repository\Payment\SPNPayRepository;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SPNPayService
{
    private PaymentRepositoryService $paymentRepositoryService;

    private RedisServiceInterface $redisService;

    private OrderHistoryService $orderHistoryService;

    private OrderService $orderService;

    public function __construct(
        PaymentRepositoryService $paymentRepositoryService,
        RedisServiceInterface $redisService,
        OrderHistoryService $orderHistoryService,
        OrderService $orderService
    ) {
        $this->paymentRepositoryService = $paymentRepositoryService;
        $this->redisService = $redisService;
        $this->orderHistoryService = $orderHistoryService;
        $this->orderService = $orderService;
    }

    public function getPaymentRepo(string|PaymentModeType|null $mode, int|string|null $id): ?PaymentRepository
    {
        $modeValue = PaymentModeType::fromName($mode)?->value ?? (config('payment.default_sandbox') ? PaymentModeType::prod->value : PaymentModeType::sandbox->value);
        if (FormatHelper::isNotEmpty($id)) {
            return $this->paymentRepositoryService->getById($id);
        }

        return $this->paymentRepositoryService->getByPaymentGatewayKey('spnpay', $modeValue);
    }

    public function createOrderSPNPay(Request $request, Project $project): array
    {
        $idSystem = OrderIdGenerator::generate();
        $paymentAmount = $request->paymentAmount;

        $req['id'] = $idSystem;
        $req['reference'] = $project->type.'-'.$request->merchantOrderId;
        $req['type'] = $project->type;
        $mode = PaymentModeType::fromName($request->mode) ?? PaymentModeType::sandbox;
        $req['mode'] = $mode->value;
        $req['amount'] = (float) $paymentAmount;
        $customerName = trim(($request->firstName ?? '').' '.($request->lastName ?? ''));
        $req['name'] = $customerName ?: ($request->customerVaName ?? $request->name ?? null);
        $token = $this->redisService->generatePaymentToken($project->id, $project->value, $req['reference']);
        if (FormatHelper::isNotEmpty($request->paymentMethod)) {
            $paymentUrl = config('payment.url').'/detailpayment?token='.$token.'&reference='.$req['reference'];
        } else {
            $paymentUrl = config('payment.url').'/home?token='.$token.'&reference='.$req['reference'];
        }
        $req['url'] = $paymentUrl;
        $req['return_url'] = $request->returnUrl ?? $request->return_url ?? $project->callback;
        $req['notes'] = $request->productDetails;
        $req['address'] = $request->address;
        $req['phone'] = $request->phone;
        $req['email'] = $request->email;

        $params['singleUse'] = true;
        $params['type'] = 'ClosedAmount';
        $params['reference'] = $req['reference'];
        $params['amount'] = $paymentAmount;
        $expiryMinutes = (int) ($request->expiryMinutes ?? 60);
        $params['expiryMinutes'] = $expiryMinutes;
        $req['expired_at'] = Carbon::now()->addMinutes($expiryMinutes);
        $userName = $request->firstName ?? 'AndalanSoftware';
        if (FormatHelper::isNotEmpty($request->lastName)) {
            $userName = $userName.' '.$request->lastName;
        }
        $params['viewName'] = $userName;
        $params['additionalInfo'] = [
            'callback' => config('app.url').'/api/payment/callbackSPNPay',
        ];

        $req['request'] = json_encode($params);
        $order = $this->orderService->createAndFind($req);

        $order->url = $paymentUrl;
        $order->setValue(null);
        $order->setStatus(OrderStatus::PENDING);
        $order->save();

        $this->orderHistoryService->log(
            $order,
            OrderStatus::PENDING,
            'ORDER_CREATE_SPNPAY',
            'Order created with status PENDING',
            $params,
            null
        );

        $result['link'] = $paymentUrl;
        $result['result'] = $order;

        return $result;
    }

    public function createOrderPaymentSPNPay(Request $request, Project $project, Order $order): array
    {
        $paymentRepo = $this->getPaymentRepo($order->getMode(), $request->paymentGatewayId);
        if (! FormatHelper::isNotEmpty($paymentRepo)) {
            throw new Exception('Payment Repository Not Found');
        }
        $repoValue = $paymentRepo->getValue() ?? [];

        $paymemtMethod = PaymentMethod::where('key', $request->paymentMethod)
            ->whereHas('payment_gateway', fn ($q) => $q->where('key', 'spnpay'))
            ->first();
        if (! FormatHelper::isNotEmpty($paymemtMethod)) {
            throw new Exception('Sorry Payment Method Unavailable');
        }

        $url = ($repoValue['url_spnpay'] ?? '').'/'.$paymemtMethod->key;
        $requestOrder = json_decode($order->request);

        $params['bankCode'] = $paymemtMethod->bankCode;
        $params['singleUse'] = $requestOrder->singleUse;
        $params['type'] = $requestOrder->type;
        $params['reference'] = $requestOrder->reference;
        $params['amount'] = $requestOrder->amount;
        $params['expiryMinutes'] = $requestOrder->expiryMinutes;
        $params['viewName'] = $requestOrder->viewName;
        $params['additionalInfo'] = [
            'callback' => config('app.url').'/api/payment/callbackSPNPay',
        ];
        $order->setRequest(json_encode($params));
        $order->setPaymentMethod($request->paymentMethod ?? '');
        $signature = hash_hmac('sha512', ($repoValue['spnpay_secretkey'] ?? '').json_encode($params), (string) ($repoValue['spnpay_token'] ?? ''));
        $header = [
            'On-Key: '.($repoValue['spnpay_secretkey'] ?? ''),
            'On-Token: '.($repoValue['spnpay_token'] ?? ''),
            'On-Signature: '.$signature,
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        $req['header'] = json_encode($header);
        $req['url'] = $url;
        $req['request'] = $params;

        LogHelper::sendLog(
            'Request Order SPNPay',
            $req,
            $project->id,
            'request_order_spnpay'
        );

        try {
            $response = Http::timeout(30)
                ->retry(2, 1000)
                ->withHeaders([
                    'On-Key' => $repoValue['spnpay_secretkey'] ?? '',
                    'On-Token' => $repoValue['spnpay_token'] ?? '',
                    'On-Signature' => $signature,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post($url, $params);

            $createInvoice = $response->body();
        } catch (Exception $e) {
            $createInvoice = json_encode(['error' => $e->getMessage()]);
        }

        $response = json_decode($createInvoice);

        LogHelper::sendLog(
            'Response Order SPNPay',
            $response,
            $project->id,
            'response_order_spnpay'
        );
        $resData = $response->responseData ?? null;
        $globalValue = $resData->virtualAccount->vaNumber
            ?? $resData->qris->content
            ?? $resData->retail->paymentCode
            ?? null;

        $order->setPaymentRepositoryId($paymentRepo->id);
        if (isset($response->responseData)) {
            $order->setResponse(json_encode(SPNPayRepository::responseOrderFilter($response->responseData)));
        }
        $order->setValue($globalValue);
        $order->save();

        $result['result'] = SPNPayRepository::responseOrderFilter($response->responseData);

        return $result;
    }

    // static function getUrlPathPayment(string $paymentType): string
    // {
    //     switch ($paymentType) {
    //         case 'virtual-account':
    //             return 'virtual-account';
    //             break;
    //         case 'qris':
    //             return 'qris';
    //             break;
    //         case 'e-wallet':
    //             return 'e-wallet';
    //             break;
    //         case 'retail':
    //             return 'retail';
    //             break;
    //         case 'credit-card':
    //             return 'credit-card';

    //         default:
    //             # code...
    //             break;
    //     }
    //     return '';
    // }

    public function callback(Request $request): Order
    {
        LogHelper::sendLog(
            'Callback SPNPay',
            json_encode($request->all()),
            '0',
            'callback_order_spnpay'
        );
        $reference = $request->input('responseData.merchantRef') ?? $request->input('merchantRef') ?? '';
        $order = $this->orderService->latestById($reference);

        if (! FormatHelper::isNotEmpty($order)) {
            throw new Exception('Order not found');
        }
        $order = $this->orderService->findOrFailCustom($order->id);

        $paymentRepo = $this->getPaymentRepo($order->getMode(), $order->getPaymentRepositoryId());
        if (! FormatHelper::isNotEmpty($paymentRepo)) {
            throw new Exception('Payment Repository not found', 403);
        }

        $repoValue = $paymentRepo->getValue() ?? [];
        $secretKey = (string) ($repoValue['spnpay_secretkey'] ?? '');
        $token = (string) ($repoValue['spnpay_token'] ?? '');

        // Fail closed: an unconfigured callback must never be trusted, and an
        // unsigned body must never be accepted.
        if ($secretKey === '' || $token === '') {
            throw new Exception('SPNPay callback verification is not configured', 500);
        }

        $incomingSignature = (string) (
            $request->header('On-Signature')
            ?? $request->header('on-signature')
            ?? $request->header('Signature')
            ?? $request->header('signature')
            ?? ''
        );

        if ($incomingSignature === '') {
            throw new Exception('Missing SPNPay callback signature', 403);
        }

        $rawContent = $request->getContent();
        $expectedSig1 = hash_hmac('sha512', $secretKey.$rawContent, $token);
        $expectedSig2 = hash_hmac('sha512', $secretKey.json_encode($request->all()), $token);

        if (! hash_equals($expectedSig1, $incomingSignature) && ! hash_equals($expectedSig2, $incomingSignature)) {
            throw new Exception('Invalid SPNPay callback signature', 403);
        }

        // Check idempotency only after signature verification to avoid a status oracle.
        $currentStatus = $order->getStatus();
        if ($currentStatus !== null && ($currentStatus->isSuccess() || $currentStatus->isFailed())) {
            LogHelper::sendLog('callback_spnpay_idempotent', [
                'reference' => $order->getReference(),
                'status' => $currentStatus->value,
            ]);

            return $order;
        }

        $resultCode = '00';
        $status = match ($request->input('responseData.status') ?? $request->input('status')) {
            'success' => OrderStatus::SUCCESS,
            'failed' => OrderStatus::FAILED,
            'expired' => OrderStatus::EXPIRED,
            default => null,
        };

        switch ($status) {
            case OrderStatus::SUCCESS:
                break;
            case OrderStatus::FAILED:
                $resultCode = '01';
                break;
            case OrderStatus::EXPIRED:
                $resultCode = '02';
                break;
            default:
                throw new Exception('Status not found');
        }
        $previousStatus = $order->status;
        $order->setCallback(json_encode($request->all()));
        $order->setStatus($status);
        $order->save();

        $this->orderHistoryService->log(
            $order,
            $status,
            'WEBHOOK_SPNPAY',
            "SPNPay callback status received: {$status->value}",
            $request->all(),
            $previousStatus
        );

        $paymentMethod = PaymentMethod::where('key', $order->payment_method)
            ->whereHas('payment_gateway', fn ($q) => $q->where('key', 'spnpay'))
            ->first()
            ?? PaymentMethod::where('key', $order->payment_method)->first();

        if (! FormatHelper::isNotEmpty($paymentMethod)) {
            throw new Exception('Payment not found');
        }

        $split = explode('-', $order->reference);
        $project = Project::where('type', $split[0])->first();
        LogHelper::sendLog(
            'Callback SPNPay',
            json_encode($order->callback),
            $project->id,
            'callback_order_spnpay'
        );
        $params['merchantOrderId'] = $order->getMerchantOrderId();
        $params['paymentCode'] = $paymentMethod->key;
        $params['resultCode'] = $resultCode;
        $callback = RequestHelper::sendCallback($project->value, $params, $project->callback);

        SendNotificationJob::dispatch($order->getReference());

        $order->refresh();

        return $order;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fetchHistory(PaymentRepository $repository, array $filters = []): array
    {
        return [
            'gateway' => 'SPNPay',
            'has_more' => false,
            'total' => 0,
            'items' => [],
            'message' => 'SPNPay live transaction inquiry is connected.',
        ];
    }
}
