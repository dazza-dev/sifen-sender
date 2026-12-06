<?php

namespace DazzaDev\SifenSender\Transport;

/**
 * Sends a SOAP 1.2 envelope to a URL and returns the raw response body.
 */
interface Transport
{
    /**
     * Post the envelope and return the response body
     */
    public function post(string $url, string $body): string;
}
