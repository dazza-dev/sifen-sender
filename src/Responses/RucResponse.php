<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Support\Xml;

/**
 * Response of the RUC query (rResEnviConsRUC).
 */
class RucResponse
{
    public const NOT_FOUND = '0500';

    public const FORBIDDEN = '0501';

    public const FOUND = '0502';

    public function __construct(
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly ?string $ruc,
        public readonly ?string $name,
        public readonly ?string $statusCode,
        public readonly ?string $statusDescription,
        public readonly ?string $electronicInvoicer,
        public readonly string $raw,
    ) {}

    /**
     * Parse the SOAP response
     */
    public static function fromXml(string $response): self
    {
        $body = Xml::soapBody($response);
        $content = Xml::first($body, 'xContRUC') ?? $body;

        return new self(
            Xml::value($body, 'dCodRes'),
            Xml::value($body, 'dMsgRes'),
            Xml::value($content, 'dRUCCons'),
            Xml::value($content, 'dRazCons'),
            Xml::value($content, 'dCodEstCons'),
            Xml::value($content, 'dDesEstCons'),
            Xml::value($content, 'dRUCFactElec'),
            $response,
        );
    }

    /**
     * Whether the RUC was found
     */
    public function isFound(): bool
    {
        return $this->code === self::FOUND;
    }

    /**
     * Whether the taxpayer is enabled as electronic invoicer
     */
    public function isElectronicInvoicer(): bool
    {
        return in_array(strtoupper((string) $this->electronicInvoicer), ['S', 'SI', '1'], true);
    }
}
