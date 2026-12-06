<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Support\Xml;

/**
 * Response of the batch result query (rResEnviConsLoteDe).
 */
class BatchResultResponse
{
    public const NOT_FOUND = '0360';

    public const PROCESSING = '0361';

    public const DONE = '0362';

    /**
     * @param  ProcessingResult[]  $results
     */
    public function __construct(
        public readonly ?string $processedAt,
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly array $results,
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
            Xml::value($body, 'dCodResLot'),
            Xml::value($body, 'dMsgResLot'),
            array_map(ProcessingResult::fromElement(...), Xml::all($body, 'gResProcLote')),
            $response,
        );
    }

    /**
     * Whether the batch number does not exist
     */
    public function isNotFound(): bool
    {
        return $this->code === self::NOT_FOUND;
    }

    /**
     * Whether the batch is still being processed
     */
    public function isProcessing(): bool
    {
        return $this->code === self::PROCESSING;
    }

    /**
     * Whether the batch finished processing
     */
    public function isDone(): bool
    {
        return $this->code === self::DONE;
    }
}
