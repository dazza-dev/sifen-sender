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
     */
    public function __construct(
        private string $certificatePem,
        private string $privateKeyPem,
        private ?string $keyPassphrase = null,
        private int $timeout = 60,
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
     * Post the envelope and return the response body
     */
    public function post(string $url, string $body): string
    {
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

        return $response;
    }
}
