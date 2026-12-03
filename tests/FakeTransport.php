<?php

namespace DazzaDev\SifenSender\Tests;

use DazzaDev\SifenSender\Transport\Transport;

/**
 * Transport that records requests and returns a fixed response.
 */
class FakeTransport implements Transport
{
    public ?string $url = null;

    public ?string $body = null;

    public function __construct(private string $response) {}

    /**
     * Record the request and return the fixed response
     */
    public function post(string $url, string $body): string
    {
        $this->url = $url;
        $this->body = $body;

        return $this->response;
    }
}
