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
     * Parse the SOAP response; a generic rejection without gResProcEVe becomes one rejected result
     */
    public static function fromXml(string $response): self
    {
        $body = Xml::soapBody($response);
        $results = array_map(ProcessingResult::fromElement(...), Xml::all($body, 'gResProcEVe'));

        $code = Xml::value($body, 'dCodRes');
        if ($results === [] && $code !== null) {
            $results[] = new ProcessingResult(null, ProcessingResult::REJECTED, null, [
                ['code' => $code, 'message' => Xml::value($body, 'dMsgRes')],
            ]);
        }

        return new self(Xml::value($body, 'dFecProc'), $results, $response);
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
