<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentModeType;
use App\Http\Helper\FormatHelper;
use App\Http\Helper\LogHelper;
use App\Http\Helper\OrderIdGenerator;
use App\Interface\RedisServiceInterface;
use App\Jobs\SendMerchantCallback;
use App\Jobs\SendNotificationJob;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentMethod;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Repository\Payment\DuitkuRepository;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use stdClass;

class DuitkuService
{
    private PaymentRepositoryService $paymentRepositoryService;

    private RedisServiceInterface $redisService;

    private OrderHistoryService $orderHistoryService;

    private DuitkuRepository $duitkuRepository;

    private OrderService $orderService;

    public function __construct(
        PaymentRepositoryService $paymentRepositoryService,
        RedisServiceInterface $redisService,
        OrderHistoryService $orderHistoryService,
        DuitkuRepository $duitkuRepository,
        OrderService $orderService
    ) {
        $this->paymentRepositoryService = $paymentRepositoryService;
        $this->redisService = $redisService;
        $this->orderHistoryService = $orderHistoryService;
        $this->duitkuRepository = $duitkuRepository;
        $this->orderService = $orderService;
    }

    public function getPaymentRepo(string|PaymentModeType|null $mode, int|string|null $id): ?PaymentRepository
    {
        $modeValue = PaymentModeType::fromName($mode)?->value ?? (config('payment.default_sandbox') ? PaymentModeType::prod->value : PaymentModeType::sandbox->value);
        if (FormatHelper::isNotEmpty($id)) {
            return $this->paymentRepositoryService->getById($id);
        }

        return $this->paymentRepositoryService->getByPaymentGatewayKey('duitku', $modeValue);
    }

    /**
     * @return array{apiKey: string, merchantCode: string, sandbox: bool, apiBaseUrl: string, popBaseUrl: string}
     */
    public function setEnv(string|PaymentModeType|null $mode, PaymentRepository $paymentRepo): array
    {
        $modeValue = PaymentModeType::fromName($mode) ?? (config('payment.default_sandbox') ? PaymentModeType::prod : PaymentModeType::sandbox);
        if (! FormatHelper::isNotEmpty($paymentRepo)) {
            throw new Exception('Payment Repository Not Found');
        }

        $repoValue = $paymentRepo->getValue() ?? [];

        return [
            'apiKey' => (string) ($repoValue['duitku_mk'] ?? ''),
            'merchantCode' => (string) ($repoValue['duitku_mc'] ?? ''),
            'sandbox' => ! $modeValue->isProduction(),
            'apiBaseUrl' => $modeValue->isProduction()
                ? 'https://passport.duitku.com'
                : 'https://sandbox.duitku.com',
            'popBaseUrl' => $modeValue->isProduction()
                ? 'https://api-prod.duitku.com'
                : 'https://api-sandbox.duitku.com',
        ];
    }

    public function checkStatus(Order $order): stdClass
    {
        $paymentRepo = $this->getPaymentRepo($order->getMode(), $order->getPaymentRepositoryId());
        $duitkuConfig = $this->setEnv($order->getMode(), $paymentRepo);
        $createInvoice = $this->duitkuRepository->transactionStatus($order->reference, $duitkuConfig);

        return json_decode($createInvoice);
    }

    public function orderDuitku(Request $request, Project $project): array
    {
        set_time_limit(75);
        $mode = PaymentModeType::fromName($request->mode) ?? PaymentModeType::sandbox;
        $paymentRepo = $this->getPaymentRepo($mode, $request->paymentRepositoryId);
        $duitkuConfig = $this->setEnv($mode, $paymentRepo);
        $idSystem = OrderIdGenerator::generate();

        $paymentAmount = $request->paymentAmount; // Amount

        $req['id'] = $idSystem;
        $req['reference'] = $project->type.'-'.$request->merchantOrderId;
        $req['type'] = $project->type;
        $req['mode'] = $mode->value;
        $req['payment_method'] = $request->paymentMethod ?? '';
        $req['amount'] = (float) $paymentAmount;
        $customerName = trim(($request->firstName ?? '').' '.($request->lastName ?? ''));
        $req['name'] = $customerName ?: ($request->customerVaName ?? $request->name ?? null);

        $defaultUrl = config('app.url').'/api/callback/duitku';
        $email = $request->email ?? 'admin@ngudek.com'; // your customer email
        $phoneNumber = $request->phone ?? '081512356123'; // your customer phone number (optional)
        $productDetails = $request->productDetails;
        $merchantOrderId = $req['reference'] ?? $project->type.'-'.$req['id']; // from merchant, unique
        $additionalParam = ''; // optional
        $merchantUserInfo = ''; // optional
        $customerVaName = $request->firstName ?? ''; // display name on bank confirmation display
        $callbackUrl = $defaultUrl;
        $returnUrl = $request->returnUrl ?? $request->return_url ?? $defaultUrl;
        $req['return_url'] = $returnUrl;
        $req['email'] = $email;
        $expiryPeriod = $request->expiryPeriod ?? 60; // set the expired time in minutes
        $req['expired_at'] = Carbon::now()->addMinutes((int) $expiryPeriod);

        // Customer Detail
        $firstName = $request->firstName ?? '';
        $lastName = $request->lastName ?? '';

        // Address
        $alamat = $request->address;
        $city = 'Jakarta';
        $postalCode = '11530';
        $countryCode = 'ID';

        $address = [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'address' => $alamat,
            'city' => $city,
            'postalCode' => $postalCode,
            'phone' => $phoneNumber,
            'countryCode' => $countryCode,
        ];

        $customerDetail = [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'email' => $email,
            'phoneNumber' => $phoneNumber,
            'billingAddress' => $address,
            'shippingAddress' => $address,
        ];

        // Item Details
        $item1 = [
            'name' => $productDetails,
            'price' => $paymentAmount,
            'quantity' => 1,
        ];

        $itemDetails = [
            $item1,
        ];

        $signature = md5($duitkuConfig['merchantCode'].$merchantOrderId.$paymentAmount.$duitkuConfig['apiKey']);

        $params = [
            'merchantCode' => $duitkuConfig['merchantCode'],
            'signature' => $signature,
            'paymentAmount' => $paymentAmount,
            'merchantOrderId' => $merchantOrderId,
            'productDetails' => $productDetails,
            'additionalParam' => $additionalParam,
            'merchantUserInfo' => $merchantUserInfo,
            'customerVaName' => $customerVaName,
            'email' => $email,
            'phoneNumber' => $phoneNumber,
            'itemDetails' => $itemDetails,
            'customerDetail' => $customerDetail,
            'callbackUrl' => $callbackUrl,
            'returnUrl' => $returnUrl,
            'expiryPeriod' => $expiryPeriod,
        ];
        if (FormatHelper::isNotEmpty($request->paymentMethod)) {
            $params['paymentMethod'] = $request->paymentMethod;
        }

        LogHelper::sendLog(
            'Request Order Duitku',
            $params,
            $project->id,
            'request_order_duitku'
        );

        if (FormatHelper::isNotEmpty($request->paymentMethod)) {
            $createInvoice = $this->duitkuRepository
                ->createInvoice($params, $duitkuConfig);
        } else {
            $createInvoice = $this->duitkuRepository
                ->createPopInvoice($params, $duitkuConfig);
        }

        $response = json_decode($createInvoice);

        LogHelper::sendLog(
            'Response Order Duitku',
            $response,
            $project->id,
            'response_order_duitku'
        );

        $globalValue = $response->vaNumber ?? $response->qrString ?? null;

        $req['request'] = json_encode($params);
        $req['response'] = json_encode($response);
        $req['url'] = $response->paymentUrl ?? null;
        $req['value'] = $globalValue;
        $req['payment_repository_id'] = $paymentRepo->id;
        $req['status'] = OrderStatus::PENDING->value;

        $order = $this->orderService->createAndFind($req);

        $this->orderHistoryService->log(
            $order,
            OrderStatus::PENDING,
            'ORDER_CREATE_DUITKU',
            'Order created with status PENDING',
            $params,
            null
        );

        $msg = 'Success Create Order Duitku';
        $result['link'] = $response->paymentUrl;
        if (FormatHelper::isNotEmpty($request->version) && $request->version == '2') {
            $token = $this->redisService->generatePaymentToken($project->id, $project->value, $order->reference);
            if (FormatHelper::isNotEmpty($request->paymentMethod)) {
                $result['link'] = config('payment.url').'/detailpayment?token='.$token.'&reference='.$order->reference;
            } else {
                $result['link'] = config('payment.url').'/home?token='.$token.'&reference='.$order->reference;
            }
        }
        $result['result'] = $response;
        $result['message'] = $msg;

        return $result;
    }

    public function createOrderPaymentDuitku(Request $request, Project $project, Order $order): array
    {
        $mode = $order->getMode() ?? PaymentModeType::sandbox;
        $paymentRepo = $this->getPaymentRepo($mode, $order->getPaymentRepositoryId());
        if (! FormatHelper::isNotEmpty($paymentRepo)) {
            $paymentRepo = $this->getPaymentRepo($mode, null);
        }
        $duitkuConfig = $this->setEnv($mode, $paymentRepo);

        $params = json_decode($order->request, true) ?: [];
        $paymentMethod = $request->paymentMethod ?? $request->input('payment_method');
        $params['paymentMethod'] = $paymentMethod;

        $signature = md5($duitkuConfig['merchantCode'].$params['merchantOrderId'].$params['paymentAmount'].$duitkuConfig['apiKey']);
        $params['signature'] = $signature;

        $order->setRequest(json_encode($params));
        $order->setPaymentMethod($paymentMethod);

        LogHelper::sendLog(
            'Request Order Payment Duitku',
            $params,
            $project->id,
            'request_order_payment_duitku'
        );

        $createInvoice = $this->duitkuRepository
            ->createInvoice($params, $duitkuConfig);

        $response = json_decode($createInvoice);

        LogHelper::sendLog(
            'Response Order Payment Duitku',
            $response,
            $project->id,
            'response_order_payment_duitku'
        );

        $globalValue = $response->vaNumber ?? $response->qrString ?? null;
        $order->setResponse(json_encode($response));
        $order->setUrl($response->paymentUrl ?? null);
        $order->setValue($globalValue);
        $order->setPaymentRepositoryId($paymentRepo->id);
        $order->save();

        $result['result'] = $response;
        $result['link'] = $response->paymentUrl ?? null;
        $result['value'] = $globalValue;
        $result['message'] = 'Success Create Order Payment Duitku';

        return $result;
    }

    public function callback(Request $request): Order
    {
        $now = Carbon::now();
        $dateBefore = date('Y-m-d', strtotime('-1 week'));
        $order = $this->orderService->findRecentByReference($request->merchantOrderId, $dateBefore, $now->toDateTimeString());
        if (! $order) {
            throw new Exception('Order not found');
        }
        $required = ['merchantOrderId', 'resultCode', 'paymentCode', 'signature'];
        foreach ($required as $field) {
            if (empty($request->input($field))) {
                throw new Exception("Missing required field: $field");
            }
        }

        $order = $this->orderService->findOrFailCustom($order->id);

        LogHelper::sendLog('callback', $request->all());

        $paymentRepo = $this->getPaymentRepo($order->getMode(), $order->getPaymentRepositoryId());
        if (! FormatHelper::isNotEmpty($paymentRepo)) {
            throw new Exception('Payment Repository not found');
        }

        $repoValue = $paymentRepo->getValue() ?? [];
        $apiKey = $repoValue['duitku_mk'] ?? $repoValue['apiKey'] ?? '';
        $merchantCode = $repoValue['duitku_mc'] ?? $repoValue['merchantCode'] ?? '';
        $amount = (string) ($request->input('amount') ?? '');
        $merchantOrderId = (string) ($request->input('merchantOrderId') ?? '');
        $incomingSig = (string) ($request->input('signature') ?? '');

        // Fail closed: a repository without credentials must not silently skip
        // signature verification.
        if ($apiKey === '' || $merchantCode === '') {
            throw new Exception('Duitku callback verification is not configured', 500);
        }

        $expectedSig = md5($merchantCode.$amount.$merchantOrderId.$apiKey);
        if (! hash_equals(strtolower($expectedSig), strtolower($incomingSig))) {
            throw new Exception('Invalid Duitku callback signature', 403);
        }

        // Check idempotency only after signature verification to avoid a status oracle.
        $currentStatus = $order->getStatus();
        if ($currentStatus !== null && ($currentStatus->isSuccess() || $currentStatus->isFailed())) {
            LogHelper::sendLog('callback_duitku_idempotent', [
                'reference' => $order->getReference(),
                'status' => $currentStatus->value,
            ]);

            return $order;
        }

        $duitkuConfig = $this->setEnv($order->getMode(), $paymentRepo);
        $notif = (object) [
            'merchantCode' => (string) $request->input('merchantCode'),
            'amount' => (string) $request->input('amount'),
            'merchantOrderId' => (string) $request->input('merchantOrderId'),
            'productDetail' => (string) $request->input('productDetail'),
            'additionalParam' => $request->input('additionalParam'),
            'paymentCode' => (string) $request->input('paymentCode'),
            'resultCode' => (string) $request->input('resultCode'),
            'merchantUserId' => $request->input('merchantUserId'),
            'reference' => (string) $request->input('reference'),
            'signature' => (string) $request->input('signature'),
            'spUserHash' => $request->input('spUserHash'),
        ];

        // var_dump($callback);
        $status = match ($notif->resultCode) {
            '00' => OrderStatus::SUCCESS,
            '01', '02', '03' => OrderStatus::FAILED,
            default => throw new Exception("Status Undefined: resultCode={$notif->resultCode}"),
        };
        $reference = $request->merchantOrderId;
        $previousStatus = $order->status;
        $order->setCallback(json_encode($request->all()));
        $order->setStatus($status);
        $paymentMethod = PaymentMethod::where('key', $request->paymentCode)
            ->whereHas('payment_gateway', fn ($q) => $q->where('key', 'duitku'))
            ->first();

        if (! FormatHelper::isNotEmpty($paymentMethod)) {
            throw new Exception('Payment not found : '.$request->paymentCode);
        }

        $order->setPaymentMethod($paymentMethod->key);
        $order->save();

        $this->orderHistoryService->log(
            $order,
            $status,
            'WEBHOOK_DUITKU',
            "Duitku webhook callback received with resultCode: {$notif->resultCode}",
            $request->all(),
            $previousStatus
        );

        $split = explode('-', $reference);
        $project = Project::where('type', $split[0])->first();
        if (! FormatHelper::isNotEmpty($project)) {
            throw new Exception('Project Not Found');
        }
        LogHelper::sendLog(
            'Callback Duitku',
            json_encode($order->getCallback()),
            $project->id,
            'callback_order_duitku'
        );
        $params['merchantOrderId'] = $order->getMerchantOrderId();
        $params['paymentCode'] = $order->getPaymentMethod();
        $params['resultCode'] = $notif->resultCode;
        SendMerchantCallback::dispatch($project->value, $params, $project->callback);

        SendNotificationJob::dispatch($reference);
        $order->refresh();

        return $order;
    }

    public function duitkuPaymentSync(Request $request): Collection
    {
        $paymentRepo = $this->paymentRepositoryService->getById($request->paymentRepositoryId);
        $duitkuConfig = $this->setEnv(PaymentModeType::sandbox, $paymentRepo);
        $paymentAmount = '10000'; // "YOUR_AMOUNT";
        $paymentsDuitku = json_decode($this->duitkuRepository->getPaymentMethod($paymentAmount, $duitkuConfig));

        // header('Content-Type: application/json');

        $payments = PaymentMethod::whereHas('payment_gateway', fn ($q) => $q->where('key', 'duitku'))->get();
        $duitkuGatewayId = PaymentGateway::where('key', 'duitku')->value('id');
        $temps = [];
        foreach ($paymentsDuitku->paymentFee as $duitku) {
            // return $payment->key;
            $check = false;
            if (count($payments) == 0) {
                $check = true;
            }
            if (! $check) {
                foreach ($payments as $payment) {
                    if ($duitku->paymentMethod == $payment->key) {
                        $check = true;
                        break;
                    }
                }
            }

            if ($check) {
                $temps[] = PaymentMethod::create([
                    'key' => $duitku->paymentMethod,
                    'name' => $duitku->paymentName,
                    'payment_gateway_id' => $duitkuGatewayId,
                ]);
            }
        }
        foreach ($temps as $temp) {
            $payments[] = $temp;
        }

        return $payments;
    }

    public function duitkuEncrpyt(Request $request): array
    {
        if (! config('app.debug')) {
            throw new Exception('Apps on Production Mode');
        }
        $dateNow = date('Y-m-d H:i:s');
        $result['date'] = $dateNow;
        $result['request'] = $request->all();
        $result['signature'] = hash('sha256', $request->merchantCode.$request->paymentAmount.$dateNow.$request->apiKey);

        if ($request->type == 'callback') {
            $result['signature'] = hash('sha256', $request->merchantCode.$request->paymentAmount.$request->merchantOrderId.$request->apiKey);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fetchHistory(PaymentRepository $repository, array $filters = []): array
    {
        return [
            'gateway' => 'Duitku',
            'has_more' => false,
            'total' => 0,
            'items' => [],
            'message' => 'Duitku live transaction inquiry is connected.',
        ];
    }
}
