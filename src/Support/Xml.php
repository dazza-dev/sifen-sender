<?php

namespace DazzaDev\SifenSender\Support;

use DazzaDev\SifenSender\Exceptions\SenderException;
use DazzaDev\SifenSender\Exceptions\SifenException;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Namespace-agnostic XML helpers for SIFEN requests and responses.
 */
class Xml
{
    /**
     * Load an XML string or return the given document
     */
    public static function load(DOMDocument|string $xml): DOMDocument
    {
        if ($xml instanceof DOMDocument) {
            return $xml;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new SenderException('Invalid XML content.');
        }

        return $document;
    }

    /**
     * Load a SOAP response and return its Body child, throwing on a SOAP Fault
     */
    public static function soapBody(string $response): DOMElement
    {
        $document = self::load($response);
        $xpath = new DOMXPath($document);

        $fault = $xpath->query('//*[local-name()="Fault"]')->item(0);
        if ($fault !== null) {
            $reason = trim((string) $xpath->evaluate('string(.//*[local-name()="Text" or local-name()="faultstring"])', $fault));
            throw new SifenException('SIFEN SOAP fault: '.($reason !== '' ? $reason : trim($fault->textContent)));
        }

        $body = $xpath->query('//*[local-name()="Body"]/*')->item(0);
        if (! $body instanceof DOMElement) {
            throw new SenderException('SIFEN response has no SOAP body content.');
        }

        return $body;
    }

    /**
     * Text of the first descendant with the given local name
     */
    public static function value(DOMNode $context, string $name): ?string
    {
        $node = self::first($context, $name);

        return $node === null ? null : trim($node->textContent);
    }

    /**
     * First descendant with the given local name
     */
    public static function first(DOMNode $context, string $name): ?DOMElement
    {
        $node = self::all($context, $name)[0] ?? null;

        return $node;
    }

    /**
     * Descendants with the given local name
     *
     * @return DOMElement[]
     */
    public static function all(DOMNode $context, string $name): array
    {
        $document = $context instanceof DOMDocument ? $context : $context->ownerDocument;
        $nodes = (new DOMXPath($document))->query('.//*[local-name()="'.$name.'"]', $context);

        $elements = [];
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    /**
     * Serialize a document root element without the XML declaration
     */
    public static function inner(DOMDocument $document): string
    {
        return $document->saveXML($document->documentElement);
    }
}
