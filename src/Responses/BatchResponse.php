<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Support\Xml;

/**
 * Response of the batch reception service (rResEnviLoteDe).
 */
class BatchResponse
{
    public const RECEIVED = '0300';

    public function __construct(
        public readonly ?string $processedAt,
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly ?string $batchNumber,
        public readonly ?string $processingTime,
        public readonly string $raw,
    ) {}

    /**
     * Parse the SOAP response
     */
    public static function fromXml(string $response): self
    {
        $body = Xml::soapBody($response);

        return new self(
            Xml::value($body, 'dFecProc'),
            Xml::value($body, 'dCodRes'),
            Xml::value($body, 'dMsgRes'),
            Xml::value($body, 'dProtConsLote'),
            Xml::value($body, 'dTpoProces'),
            $response,
        );
    }

    /**
     * Whether SIFEN accepted the batch for processing
     */
    public function isReceived(): bool
    {
        return $this->code === self::RECEIVED;
    }
}
