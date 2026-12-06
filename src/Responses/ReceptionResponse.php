<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Exceptions\SenderException;
use DazzaDev\SifenSender\Support\Xml;
use DOMElement;

/**
 * Response of the synchronous reception service (rRetEnviDe).
 */
class ReceptionResponse extends ProcessingResult
{
    /**
     * @param  array<int, array{code: ?string, message: ?string}>  $messages
     */
    public function __construct(
        ?string $id,
        ?string $status,
        ?string $authorizationNumber,
        array $messages,
        public readonly ?string $processedAt,
        public readonly ?string $digestValue,
        public readonly string $raw,
    ) {
        parent::__construct($id, $status, $authorizationNumber, $messages);
    }

    /**
     * Parse the SOAP response
     */
    public static function fromXml(string $response): self
    {
        $protocol = Xml::first(Xml::soapBody($response), 'rProtDe');
        if (! $protocol instanceof DOMElement) {
            throw new SenderException('SIFEN response has no rProtDe element.');
        }

        $result = ProcessingResult::fromElement($protocol);

        return new self(
            $result->id,
            $result->status,
            $result->authorizationNumber,
            $result->messages,
            Xml::value($protocol, 'dFecProc'),
            Xml::value($protocol, 'dDigVal'),
            $response,
        );
    }
}
