<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Support\Xml;

/**
 * Response of the event reception service (rRetEnviEventoDe).
 */
class EventResponse
{
    /**
     * @param  ProcessingResult[]  $results
     */
    public function __construct(
        public readonly ?string $processedAt,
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
            array_map(ProcessingResult::fromElement(...), Xml::all($body, 'gResProcEVe')),
            $response,
        );
    }

    /**
     * Whether every event was approved
     */
    public function isApproved(): bool
    {
        if ($this->results === []) {
            return false;
        }

        foreach ($this->results as $result) {
            if (! $result->isApproved()) {
                return false;
            }
        }

        return true;
    }
}
