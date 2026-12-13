<?php

namespace App\Model\Response\Socket;

use Exception;
use stdClass;

class SocketMiddlewareResponse
{
    private ?bool $status; // json:status Optional

    private ?string $message; // json:message Optional

    private ?string $data; // json:data Optional

    public function __construct(?bool $status, ?string $message, ?string $data)
    {
        $this->status = $status;
        $this->message = $message;
        $this->data = $data;
    }

    /**
     * @throws Exception
     */
    public static function fromStatus(?bool $value): ?bool
    {
        if (! is_null($value)) {
            return $value; /* bool */
        } else {
            return null;
        }
    }

    /**
     * @throws Exception
     */
    public function toStatus(): ?bool
    {
        if (SocketMiddlewareResponse::validateStatus($this->status)) {
            if (! is_null($this->status)) {
                return $this->status; /* bool */
            } else {
                return null;
            }
        }
        throw new Exception('never get to this SocketMiddlewareResponse::status');
    }

    /**
     * @throws Exception
     */
    public static function validateStatus(?bool $value): bool
    {
        if (! is_null($value)) {
            if (! is_bool($value)) {
                throw new Exception('Attribute Error:SocketMiddlewareResponse::status');
            }
        }

        return true;
    }

    public function getStatus(): ?bool
    {
        return $this->status;
    }

    /**
     * @throws Exception
     */
    public function setStatus(?bool $value): void
    {
        if (SocketMiddlewareResponse::validateStatus($value)) {
            $this->status = $value;
        }
    }

    public static function sampleStatus(): ?bool
    {
        return true; /* 31:status */
    }

    /**
     * @throws Exception
     */
    public static function fromMessage(?string $value): ?string
    {
        if (! is_null($value)) {
            return $value; /* string */
        } else {
            return null;
        }
    }

    /**
     * @throws Exception
     */
    public function toMessage(): ?string
    {
        if (SocketMiddlewareResponse::validateMessage($this->message)) {
            if (! is_null($this->message)) {
                return $this->message; /* string */
            } else {
                return null;
            }
        }
        throw new Exception('never get to this SocketMiddlewareResponse::message');
    }

    /**
     * @throws Exception
     */
    public static function validateMessage(?string $value): bool
    {
        if (! is_null($value)) {
            if (! is_string($value)) {
                throw new Exception('Attribute Error:SocketMiddlewareResponse::message');
            }
        }

        return true;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * @throws Exception
     */
    public function setMessage(?string $value): void
    {
        if (SocketMiddlewareResponse::validateMessage($value)) {
            $this->message = $value;
        }
    }

    public static function sampleMessage(): ?string
    {
        return 'SocketMiddlewareResponse::message::32'; /* 32:message */
    }

    /**
     * @throws Exception
     */
    public static function fromData(?string $value): ?string
    {
        if (! is_null($value)) {
            return $value; /* string */
        } else {
            return null;
        }
    }

    /**
     * @throws Exception
     */
    public function toData(): ?string
    {
        if (SocketMiddlewareResponse::validateData($this->data)) {
            if (! is_null($this->data)) {
                return $this->data; /* string */
            } else {
                return null;
            }
        }
        throw new Exception('never get to this SocketMiddlewareResponse::data');
    }

    /**
     * @throws Exception
     */
    public static function validateData(?string $value): bool
    {
        if (! is_null($value)) {
            if (! is_string($value)) {
                throw new Exception('Attribute Error:SocketMiddlewareResponse::data');
            }
        }

        return true;
    }

    public function getData(): ?string
    {
        return $this->data;
    }

    /**
     * @throws Exception
     */
    public function setData(?string $value): void
    {
        if (SocketMiddlewareResponse::validateData($value)) {
            $this->data = $value;
        }
    }

    public static function sampleData(): ?string
    {
        return 'SocketMiddlewareResponse::data::33'; /* 33:data */
    }

    /**
     * @throws Exception
     */
    public function validate(): bool
    {
        return SocketMiddlewareResponse::validateStatus($this->status)
            || SocketMiddlewareResponse::validateMessage($this->message)
            || SocketMiddlewareResponse::validateData($this->data);
    }

    /**
     * @throws Exception
     */
    public function to(): stdClass
    {
        $out = new stdClass;
        $out->status = $this->toStatus();
        $out->message = $this->toMessage();
        $out->data = $this->toData();

        return $out;
    }

    /**
     * @throws Exception
     */
    public static function from(stdClass $obj): SocketMiddlewareResponse
    {
        SocketMiddlewareResponse::validateStatus($obj->status);
        SocketMiddlewareResponse::validateMessage($obj->message);
        SocketMiddlewareResponse::validateData($obj->data);

        return new SocketMiddlewareResponse(
            SocketMiddlewareResponse::fromStatus($obj->status),
            SocketMiddlewareResponse::fromMessage($obj->message),
            SocketMiddlewareResponse::fromData($obj->data)
        );
    }

    public static function sample(): SocketMiddlewareResponse
    {
        return new SocketMiddlewareResponse(
            SocketMiddlewareResponse::sampleStatus(),
            SocketMiddlewareResponse::sampleMessage(),
            SocketMiddlewareResponse::sampleData()
        );
    }
}
