<?php

namespace App\Services\Payment;

use App\Services\Socket\MiddlewareSocketService;

class NotificationService
{
    private OrderService $orders;

    public function __construct(OrderService $orders)
    {
        $this->orders = $orders;
    }

    public function sendNotification(string $reference): void
    {
        $project = 'payment';
        $path = 'notification';
        $content = $this->orders->latestById($reference);
        $body = [
            'type' => 'order',
            'data' => $content,
        ];
        (new MiddlewareSocketService($project, $path, $body))->sendNotif();
    }
}
