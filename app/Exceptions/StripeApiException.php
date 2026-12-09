<?php

namespace App\Exceptions;

use Exception;

class StripeApiException extends Exception
{
    public function __construct(
        string $message,
        private readonly ?string $stripeCode = null,
        private readonly ?string $stripeType = null,
        private readonly int $httpStatus = 0,
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function getStripeCode(): ?string
    {
        return $this->stripeCode;
    }

    public function getStripeType(): ?string
    {
        return $this->stripeType;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * A declined/failed payment (equivalent of the former Stripe\Exception\CardException).
     */
    public function isCardError(): bool
    {
        return $this->stripeType === 'card_error' || $this->stripeCode === 'card_declined';
    }

    /**
     * A raw card data / PCI restriction error.
     */
    public function isRawCardError(): bool
    {
        $message = $this->getMessage();

        return stripos($message, 'raw card') !== false
            || stripos($message, 'unsafe') !== false
            || stripos($message, 'Sending credit card numbers') !== false;
    }
}
