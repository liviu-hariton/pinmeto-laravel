<?php

namespace LHDev\PinmetoLaravel;

use Exception;

/**
 * Thrown when the API answers with an error
 */
class ApiException extends Exception
{
    private int $status_code;

    private string $response_body;

    public function __construct(string $message, int $status_code, string $response_body)
    {
        parent::__construct($message, $status_code);

        $this->status_code = $status_code;
        $this->response_body = $response_body;
    }

    public function getStatusCode(): int
    {
        return $this->status_code;
    }

    public function getResponseBody(): string
    {
        return $this->response_body;
    }
}
