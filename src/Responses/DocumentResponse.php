<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Support\Xml;

/**
 * Response of the document query by CDC (rEnviConsDeResponse).
 */
class DocumentResponse
{
    public const NOT_FOUND = '0420';

    public const FORBIDDEN = '0421';

    public const FOUND = '0422';

    public function __construct(
        public readonly ?string $processedAt,
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly ?string $content,
        public readonly string $raw,
    ) {}

    /**
     * Parse the SOAP response
     */
    public static function fromXml(string $response): self
    {
        $body = Xml::soapBody($response);
        $content = Xml::first($body, 'xContenDE');

        return new self(
            Xml::value($body, 'dFecProc'),
            Xml::value($body, 'dCodRes'),
            Xml::value($body, 'dMsgRes'),
            $content === null ? null : self::contentOf($content),
            $response,
        );
    }

    /**
     * Whether the document was found
     */
    public function isFound(): bool
    {
        return $this->code === self::FOUND;
    }

    /**
     * Serialized children of xContenDE, or its text when it holds escaped XML
     */
    private static function contentOf(\DOMElement $element): string
    {
        $xml = '';
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $xml .= $element->ownerDocument->saveXML($child);
            }
        }

        return $xml !== '' ? $xml : trim($element->textContent);
    }
}
