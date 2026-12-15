<?php

namespace DazzaDev\SifenSender\Transport;

use DazzaDev\SifenSender\Exceptions\SenderException;

/**
 * cURL transport with TLS 1.2 mutual authentication using the taxpayer certificate.
 */
class CurlTransport implements Transport
{
    /**
     * @param  string  $certificatePem  Client certificate in PEM format
     * @param  string  $privateKeyPem  Private key in PEM format
     * @param  int  $timeout  Request timeout in seconds
     * @param  int  $attempts  Requests made while SIFEN answers without processing the message
     * @param  int  $retryDelay  Milliseconds between those requests
     */
    public function __construct(
        private string $certificatePem,
        private string $privateKeyPem,
        private ?string $keyPassphrase = null,
        private int $timeout = 60,
        private int $attempts = 15,
        private int $retryDelay = 1000,
    ) {}

    /**
     * Create the transport from a PKCS#12 (.p12/.pfx) file
     */
    public static function fromPkcs12(string $path, string $password, int $timeout = 60): self
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new SenderException("Unable to read certificate file: {$path}");
        }

        $certs = [];
        if (! openssl_pkcs12_read($content, $certs, $password)) {
            throw new SenderException(
                'Unable to read the PKCS#12 certificate. Check the password, or pass PEM content for legacy files.'
            );
        }

        return new self($certs['cert'], $certs['pkey'], null, $timeout);
    }

    /**
     * Post the envelope and return the response body, retrying gateway failures and the generic 0160 code
     */
    public function post(string $url, string $body): string
    {
        for ($attempt = 1; ; $attempt++) {
            [$status, $headers, $response] = $this->request($url, $body);

            $unprocessed = self::isGatewayFailure($status, $headers) || str_contains($response, 'dCodRes>0160<');
            if ($attempt >= $this->attempts || ! $unprocessed) {
                return $response;
            }

            usleep($this->retryDelay * 1000);
        }
    }

    /**
     * Check if the SIFEN gateway answered without reaching its backend
     * (HTTP 400 with "X-Backside-Transport: FAIL", returned as code 0160)
     *
     * @param  array<string, string>  $headers  Response headers with lowercase names
     */
    public static function isGatewayFailure(int $status, array $headers): bool
    {
        return $status === 400 && str_contains(strtoupper($headers['x-backside-transport'] ?? ''), 'FAIL');
    }

    /**
     * Make one request
     *
     * @return array{0: int, 1: array<string, string>, 2: string} Status, headers with lowercase names and body
     */
    protected function request(string $url, string $body): array
    {
        $headers = [];
        $curl = curl_init($url);
        if ($curl === false) {
            throw new SenderException('Unable to initialize cURL.');
        }

        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/soap+xml; charset=utf-8'],
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLCERT_BLOB => $this->certificatePem,
            CURLOPT_SSLCERTTYPE => 'PEM',
            CURLOPT_SSLKEY_BLOB => $this->privateKeyPem,
            CURLOPT_SSLKEYTYPE => 'PEM',
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ];

        if ($this->keyPassphrase !== null) {
            $options[CURLOPT_KEYPASSWD] = $this->keyPassphrase;
        }

        curl_setopt_array($curl, $options);

        $response = curl_exec($curl);
        $error = curl_error($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($response === false || $response === true) {
            throw new SenderException("SIFEN request failed: {$error}");
        }

        if ($response === '') {
            throw new SenderException("SIFEN returned an empty response (HTTP {$status}).");
        }

        return [$status, $headers, $response];
    }
}
