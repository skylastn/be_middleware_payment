<?php

namespace App\Services\Payment;

use App\Enums\NetworkType;
use App\Enums\OrderStatus;
use App\Enums\PaymentModeType;
use App\Http\Helper\FormatHelper;
use App\Http\Helper\LogHelper;
use App\Http\Helper\OrderIdGenerator;
use App\Http\Helper\RequestHelper;
use App\Jobs\SendNotificationJob;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentMethod;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Services\Network\NetworkService;
use Exception;
use Illuminate\Http\Request;

class MidtransService
{
    private PaymentRepositoryService $paymentRepositoryService;

    private OrderHistoryService $orderHistoryService;

    private NetworkService $networkService;

    private OrderService $orderService;

    public function __construct(
        PaymentRepositoryService $paymentRepositoryService,
        OrderHistoryService $orderHistoryService,
        NetworkService $networkService,
        OrderService $orderService,
    ) {
        $this->paymentRepositoryService = $paymentRepositoryService;
        $this->orderHistoryService = $orderHistoryService;
        $this->networkService = $networkService;
        $this->orderService = $orderService;
    }

    public function getPaymentRepo(string|PaymentModeType|null $mode, int|string|null $id): ?PaymentRepository
    {
        $modeValue = PaymentModeType::fromName($mode)?->value ?? (config('payment.default_sandbox') ? PaymentModeType::prod->value : PaymentModeType::sandbox->value);
        if (FormatHelper::isNotEmpty($id)) {
            return $this->paymentRepositoryService->getById($id);
        }

        return $this->paymentRepositoryService->getByPaymentGatewayKey('midtrans', $modeValue);
    }

    public function orderMidtrans(Request $request, Project $project): array
    {
        $mode = PaymentModeType::fromName($request->mode) ?? PaymentModeType::sandbox;
        $paymentRepo = $this->getPaymentRepo($mode, $request->paymentGatewayId);
        $merchantOrderId = OrderIdGenerator::generate();

        $paymentAmount = $request->paymentAmount;

        $req['id'] = $merchantOrderId;
        $req['reference'] = $project->type.'-'.$request->merchantOrderId;
        $req['type'] = $project->type;
        $req['mode'] = $mode->value;
        $req['payment_method'] = '';
        $req['amount'] = (float) $paymentAmount;
        $customerName = trim(($request->firstName ?? '').' '.($request->lastName ?? ''));
        $req['name'] = $customerName ?: ($request->customerVaName ?? $request->name ?? null);
        $req['status'] = OrderStatus::PENDING->value;
        $req['return_url'] = $request->returnUrl ?? $request->return_url ?? $project->callback;
        $req['email'] = $request->email;

        $transactionDetails['order_id'] = $req['reference'] ?? $project->type.'-'.$req['id'];
        $transactionDetails['gross_amount'] = $paymentAmount ?? 0;
        $creditCard['secure'] = true;
        $customerDetails['first_name'] = $request->firstName ?? '';
        $customerDetails['last_name'] = $request->lastName ?? '';
        $customerDetails['email'] = $request->email ?? 'xfit.id@gmail.com';
        $customerDetails['phone'] = $request->phone ?? '081512356123';

        $params = [
            'transaction_details' => $transactionDetails,
            'credit_card' => $creditCard,
            'customer_details' => $customerDetails,
        ];

        $req['request'] = json_encode($params);
        $order = $this->orderService->createAndFind($req);
        LogHelper::sendLog(
            'Request Order Midtrans',
            json_encode($order),
            $project->id,
            'request_order_midtrans'
        );

        $createInvoice = $this->createTransactionMidtrans($params, $paymentRepo);
        $result = json_encode($createInvoice);
        LogHelper::sendLog(
            'Response Order Midtrans',
            json_encode($createInvoice),
            $project->id,
            'response_order_midtrans'
        );
        if ($createInvoice['statusCode'] != 201) {
            throw new Exception($createInvoice['response']->error_messages[0], $createInvoice['statusCode']);
        }
        $resData = is_array($createInvoice['response']) ? (object) $createInvoice['response'] : $createInvoice['response'];
        $globalValue = $resData->qr_string
            ?? (isset($resData->va_numbers[0]->va_number) ? $resData->va_numbers[0]->va_number : null)
            ?? (isset($resData->va_numbers[0]['va_number']) ? $resData->va_numbers[0]['va_number'] : null)
            ?? ($resData->permata_va_number ?? null)
            ?? ($resData->bca_va_number ?? null)
            ?? ($resData->bri_va_number ?? null)
            ?? ($resData->bni_va_number ?? null)
            ?? ($resData->bill_key ?? null)
            ?? null;

        $order->setResponse($result);
        $order->setPaymentRepositoryId($paymentRepo->id);
        $order->setUrl($resData->redirect_url ?? null);
        $order->setValue($globalValue);
        $order->save();

        $this->orderHistoryService->log(
            $order,
            OrderStatus::PENDING,
            'ORDER_CREATE_MIDTRANS',
            'Order created with status PENDING',
            $params,
            null
        );

        $response['link'] = $createInvoice['response']->redirect_url;
        $response['result'] = $createInvoice['response'];

        return $response;
    }

    public function createTransactionMidtrans(array $body, PaymentRepository $paymentRepo): array
    {
        $config = $paymentRepo->getValue();
        $urlOrderMidtrans = $config['midtrans_url'] ?? null;
        $serverKey = $config['midtrans_serverkey'] ?? null;

        if (empty($urlOrderMidtrans) || empty($serverKey)) {
            throw new Exception('Midtrans repository configuration is incomplete');
        }

        $headers = [
            'Authorization' => 'Basic '.base64_encode($serverKey.':'),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        try {
            $response = $this->networkService->sendRaw(
                $urlOrderMidtrans,
                NetworkType::POST,
                $headers,
                $body
            );

            $result['response'] = json_decode((string) $response->body()) ?? (object) ['error_messages' => ['Invalid JSON response from Midtrans']];
            $result['statusCode'] = $response->status();
        } catch (Exception $e) {
            $result['response'] = (object) ['error_messages' => [$e->getMessage()]];
            $result['statusCode'] = 500;
        }

        return $result;
    }

    /**
     * @return object{transaction_status: string, payment_type: string, order_id: string, fraud_status: ?string, transaction_id: ?string}
     */
    private function fetchTransactionStatus(string $baseUrl, string $serverKey, string $orderId): object
    {
        $headers = [
            'Accept' => 'application/json',
            'Authorization' => 'Basic '.base64_encode($serverKey.':'),
        ];

        $rawResponse = $this->networkService->get(
            rtrim($baseUrl, '/').'/v2/'.rawurlencode($orderId).'/status',
            $headers
        );

        $decoded = json_decode((string) $rawResponse);

        if (! is_object($decoded)) {
            throw new Exception('Midtrans API returned an invalid transaction status response');
        }

        if (isset($decoded->status_code) && (int) $decoded->status_code >= 401 && (int) $decoded->status_code !== 407) {
            throw new Exception('Midtrans API is returning API error. HTTP status code: '.$decoded->status_code);
        }

        return $decoded;
    }

    public function callback(Request $request): Order
    {
        $order = $this->orderService->latestById((string) $request->order_id);

        if (! $order) {
            throw new Exception('Order not found');
        }

        $order = $this->orderService->findOrFailCustom($order->id);
        $mode = $order->getMode() ?? PaymentModeType::sandbox;
        $paymentRepo = $this->getPaymentRepo($mode, $order->getPaymentRepositoryId());
        $serverKey = (string) $paymentRepo->getValue()['midtrans_serverkey'];
        $isProduction = $mode->isProduction() || ! str_starts_with($serverKey, 'SB-');
        $baseUrl = $isProduction ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        $orderId = (string) $request->input('order_id');
        $statusCode = (string) $request->input('status_code');
        $grossAmount = (string) $request->input('gross_amount');
        $signatureKey = (string) $request->input('signature_key');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            throw new Exception('Missing required Midtrans notification field', 403);
        }

        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
        if (! hash_equals($expectedSignature, $signatureKey)) {
            throw new Exception('Invalid Midtrans notification signature', 403);
        }

        $notif = $this->fetchTransactionStatus($baseUrl, $serverKey, $orderId);
        $transaction = $notif->transaction_status;
        $type = $notif->payment_type;
        $reference = $notif->order_id;
        $fraud = $notif->fraud_status;
        $status = match ($transaction) {
            'capture' => $type === 'credit_card' && $fraud === 'challenge'
                ? OrderStatus::FAILED
                : OrderStatus::SUCCESS,
            'settlement' => OrderStatus::SUCCESS,
            'pending' => OrderStatus::PENDING,
            'expire' => OrderStatus::EXPIRED,
            'deny', 'cancel' => OrderStatus::FAILED,
            default => null,
        };

        if (! FormatHelper::isNotEmpty($status)) {
            throw new Exception('Status Undefined', 403);
        }

        if (! $status->isSuccess()) {
            throw new Exception('Status '.$status->value, 403);
        }

        $previousStatus = $order->status;
        $order->setCallback(json_encode($request->all()));
        $order->setStatus($status);

        if ($type == 'bank_transfer') {
            $bankKey = ! empty($request->bank) ? $request->bank : 'permata';
            $paymentMethod = PaymentMethod::where('key', $bankKey)->orWhere('bankCode', $bankKey)->first();
        } else {
            $paymentMethod = PaymentMethod::where('key', $type)->first();
        }

        if (! FormatHelper::isNotEmpty($paymentMethod)) {
            throw new Exception('Payment Method not found');
        }

        $order->setPaymentMethod($paymentMethod->key);
        $order->save();

        $this->orderHistoryService->log(
            $order,
            $status,
            'WEBHOOK_MIDTRANS',
            "Midtrans transaction status received: {$transaction}",
            $request->all(),
            $previousStatus
        );

        $split = explode('-', $reference);
        $project = Project::where('type', $split[0])->first();
        LogHelper::sendLog(
            'Callback Midtrans',
            json_encode($order->callback),
            $project->id,
            'callback_order_midtrans'
        );
        $params['merchantOrderId'] = $order->getMerchantOrderId();
        $params['paymentCode'] = $paymentMethod->key;
        $params['resultCode'] = '00';
        $callback = RequestHelper::sendCallback($project->value, $params, $project->callback);

        SendNotificationJob::dispatch($reference);

        $order->refresh();

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    public function checkStatus(Order $order): array
    {
        $mode = $order->getMode() ?? PaymentModeType::sandbox;
        $paymentRepo = $this->getPaymentRepo($mode, $order->getPaymentRepositoryId());
        if (! $paymentRepo) {
            throw new Exception('Midtrans payment repository not found');
        }

        $config = $paymentRepo->getValue();
        $serverKey = $config['midtrans_serverkey'] ?? null;
        if (! $serverKey) {
            throw new Exception('Missing midtrans_serverkey in repository configuration');
        }

        $isSandbox = $mode === PaymentModeType::sandbox || str_starts_with((string) $serverKey, 'SB-');
        $baseUrl = $isSandbox ? 'https://api.sandbox.midtrans.com' : 'https://api.midtrans.com';

        $headers = [
            'Authorization' => 'Basic '.base64_encode($serverKey.':'),
            'Accept' => 'application/json',
        ];

        $rawResponse = $this->networkService->get("{$baseUrl}/v2/{$order->reference}/status", $headers);
        $data = json_decode((string) $rawResponse, true);

        if (! is_array($data)) {
            throw new Exception('Midtrans status inquiry returned an invalid response');
        }

        if (isset($data['status_code']) && (int) $data['status_code'] >= 400 && empty($data['transaction_status'])) {
            throw new Exception('Midtrans status inquiry failed: '.($data['status_message'] ?? 'HTTP '.$data['status_code']));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fetchHistory(PaymentRepository $repository, array $filters = []): array
    {
        $config = is_array($repository->value) ? $repository->value : (json_decode((string) $repository->value, true) ?: []);
        $serverKey = $config['midtrans_serverkey'] ?? null;
        if (! $serverKey) {
            throw new Exception('Missing midtrans_serverkey in repository configuration');
        }

        $isSandbox = $repository->mode === PaymentModeType::sandbox || $repository->mode === 'sandbox' || str_starts_with($serverKey, 'SB-');
        $baseUrl = $isSandbox ? 'https://api.sandbox.midtrans.com' : 'https://api.midtrans.com';
        $limit = min(max((int) ($filters['limit'] ?? $filters['per_page'] ?? 10), 1), 50);
        $page = (int) ($filters['page'] ?? 1);

        $headers = [
            'Authorization' => 'Basic '.base64_encode($serverKey.':'),
            'Accept' => 'application/json',
        ];
        $qs = http_build_query([
            'page' => $page,
            'per_page' => min($limit, 50),
        ]);
        $url = "{$baseUrl}/v2/history?{$qs}";

        $items = [];
        try {
            $responseBody = $this->networkService->get($url, $headers);
            $data = json_decode((string) $responseBody, true) ?: [];
            $records = $data['records'] ?? $data['data'] ?? [];
            foreach ($records as $row) {
                $items[] = [
                    'id' => $row['transaction_id'] ?? $row['order_id'] ?? '-',
                    'reference' => $row['order_id'] ?? '-',
                    'amount' => (float) ($row['gross_amount'] ?? 0),
                    'currency' => strtoupper($row['currency'] ?? 'IDR'),
                    'status' => strtoupper($row['transaction_status'] ?? 'PENDING'),
                    'payment_method' => $row['payment_type'] ?? '-',
                    'customer' => $row['customer_details']['email'] ?? '-',
                    'created_at' => $row['transaction_time'] ?? null,
                    'raw' => $row,
                ];
            }
        } catch (\Throwable $e) {
            // Log and return items
        }

        return [
            'gateway' => 'Midtrans',
            'has_more' => count($items) >= $limit,
            'total' => count($items),
            'items' => $items,
        ];
    }
}
