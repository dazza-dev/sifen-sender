<?php

namespace DazzaDev\SifenSender;

use DazzaDev\SifenSender\Enums\Environments;
use DazzaDev\SifenSender\Enums\Services;
use DazzaDev\SifenSender\Exceptions\SenderException;
use DazzaDev\SifenSender\Responses\BatchResponse;
use DazzaDev\SifenSender\Responses\BatchResultResponse;
use DazzaDev\SifenSender\Responses\DocumentResponse;
use DazzaDev\SifenSender\Responses\EventResponse;
use DazzaDev\SifenSender\Responses\ReceptionResponse;
use DazzaDev\SifenSender\Responses\RucResponse;
use DazzaDev\SifenSender\Support\Xml;
use DazzaDev\SifenSender\Transport\Transport;
use DOMDocument;
use DOMElement;
use ZipArchive;

/**
 * Client for the SIFEN web services (MT §9).
 */
class Sender
{
    public const NAMESPACE = 'http://ekuatia.set.gov.py/sifen/xsd';

    public const SOAP_NAMESPACE = 'http://www.w3.org/2003/05/soap-envelope';

    public const MAX_BATCH_DOCUMENTS = 50;

    public const MAX_BATCH_BYTES = 1000 * 1024;

    public function __construct(
        private Environments $environment,
        private Transport $transport,
    ) {}

    /**
     * Send one signed DE to the synchronous reception service
     */
    public function send(int|string $id, DOMDocument|string $signedXml): ReceptionResponse
    {
        $rde = $this->signedDocument($signedXml);

        $body = '<rEnviDe xmlns="'.self::NAMESPACE.'">'
            .'<dId>'.$this->requestId($id).'</dId>'
            .'<xDE>'.Xml::inner($rde).'</xDE>'
            .'</rEnviDe>';

        return ReceptionResponse::fromXml($this->call(Services::RECEIVE, $body));
    }

    /**
     * Send up to 50 signed DE of the same type and issuer to the batch reception service
     *
     * @param  array<int, DOMDocument|string>  $signedXmls
     */
    public function sendBatch(int|string $id, array $signedXmls): BatchResponse
    {
        $count = count($signedXmls);
        if ($count < 1 || $count > self::MAX_BATCH_DOCUMENTS) {
            throw new SenderException('A batch must contain between 1 and '.self::MAX_BATCH_DOCUMENTS.' documents.');
        }

        $types = [];
        $issuers = [];
        $cdcs = [];
        $content = '';

        foreach ($signedXmls as $signedXml) {
            $rde = $this->signedDocument($signedXml);
            $de = Xml::first($rde, 'DE');

            $cdc = $de?->getAttribute('Id');
            if ($cdc === null || $cdc === '') {
                throw new SenderException('Every batch document must have a CDC.');
            }
            if (isset($cdcs[$cdc])) {
                throw new SenderException("Duplicated CDC in batch: {$cdc}.");
            }

            $cdcs[$cdc] = true;
            $types[Xml::value($rde, 'iTiDE')] = true;
            $issuers[Xml::value($rde, 'dRucEm')] = true;
            $content .= Xml::inner($rde);
        }

        if (count($types) > 1) {
            throw new SenderException('Every batch document must have the same document type.');
        }
        if (count($issuers) > 1) {
            throw new SenderException('Every batch document must have the same issuer RUC.');
        }

        $batch = base64_encode($this->zip('<rLoteDE>'.$content.'</rLoteDE>'));

        $body = '<rEnvioLote xmlns="'.self::NAMESPACE.'">'
            .'<dId>'.$this->requestId($id).'</dId>'
            .'<xDE>'.$batch.'</xDE>'
            .'</rEnvioLote>';

        if (strlen($body) >= self::MAX_BATCH_BYTES) {
            throw new SenderException('The batch message must be smaller than 1000 KB.');
        }

        return BatchResponse::fromXml($this->call(Services::RECEIVE_BATCH, $body));
    }

    /**
     * Query the processing result of a batch; sifen-test returns 18-digit batch numbers
     */
    public function searchBatch(int|string $id, string $batchNumber): BatchResultResponse
    {
        if (! preg_match('/^\d{1,20}$/', $batchNumber)) {
            throw new SenderException('The batch number must have between 1 and 20 digits.');
        }

        $body = '<rEnviConsLoteDe xmlns="'.self::NAMESPACE.'">'
            .'<dId>'.$this->requestId($id).'</dId>'
            .'<dProtConsLote>'.$batchNumber.'</dProtConsLote>'
            .'</rEnviConsLoteDe>';

        return BatchResultResponse::fromXml($this->call(Services::BATCH_RESULT, $body));
    }

    /**
     * Query a DE by its CDC
     *
     * @throws SenderException If SIFEN answers without saying whether the document exists
     */
    public function search(int|string $id, string $cdc): DocumentResponse
    {
        if (! preg_match('/^\d{44}$/', $cdc)) {
            throw new SenderException('The CDC must have 44 digits.');
        }

        $body = '<rEnviConsDeRequest xmlns="'.self::NAMESPACE.'">'
            .'<dId>'.$this->requestId($id).'</dId>'
            .'<dCDC>'.$cdc.'</dCDC>'
            .'</rEnviConsDeRequest>';

        $response = DocumentResponse::fromXml($this->call(Services::SEARCH, $body));
        if (! in_array($response->code, [DocumentResponse::FOUND, DocumentResponse::NOT_FOUND, DocumentResponse::FORBIDDEN], true)) {
            throw new SenderException("SIFEN could not answer the query: {$response->code} {$response->message}");
        }

        return $response;
    }

    /**
     * Query a taxpayer by RUC, without the check digit
     */
    public function searchRuc(int|string $id, string $ruc): RucResponse
    {
        if (! preg_match('/^\d{5,8}$/', $ruc)) {
            throw new SenderException('The RUC must have between 5 and 8 digits, without the check digit.');
        }

        $body = '<rEnviConsRUC xmlns="'.self::NAMESPACE.'">'
            .'<dId>'.$this->requestId($id).'</dId>'
            .'<dRUCCons>'.$ruc.'</dRUCCons>'
            .'</rEnviConsRUC>';

        return RucResponse::fromXml($this->call(Services::SEARCH_RUC, $body));
    }

    /**
     * Send a signed event group (gGroupGesEve) to the event reception service
     */
    public function sendEvent(int|string $id, DOMDocument|string $signedEventXml): EventResponse
    {
        $document = Xml::load($signedEventXml);
        $root = $document->documentElement;

        if (! $root instanceof DOMElement || $root->localName !== 'gGroupGesEve') {
            throw new SenderException('The event XML root must be gGroupGesEve.');
        }
        if (Xml::all($root, 'Signature') === []) {
            throw new SenderException('The event XML must be signed.');
        }

        $body = '<rEnviEventoDe xmlns="'.self::NAMESPACE.'">'
            .'<dId>'.$this->requestId($id).'</dId>'
            .'<dEvReg>'.Xml::inner($document).'</dEvReg>'
            .'</rEnviEventoDe>';

        return EventResponse::fromXml($this->call(Services::EVENT, $body));
    }

    /**
     * Wrap the body in a SOAP 1.2 envelope and post it to the service
     */
    private function call(Services $service, string $body): string
    {
        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soap:Envelope xmlns:soap="'.self::SOAP_NAMESPACE.'">'
            .'<soap:Header/>'
            .'<soap:Body>'.$body.'</soap:Body>'
            .'</soap:Envelope>';

        return $this->transport->post($service->url($this->environment), $envelope);
    }

    /**
     * Load a signed rDE and check its root and signature
     */
    private function signedDocument(DOMDocument|string $signedXml): DOMDocument
    {
        $document = Xml::load($signedXml);
        $root = $document->documentElement;

        if (! $root instanceof DOMElement || $root->localName !== 'rDE') {
            throw new SenderException('The document XML root must be rDE.');
        }
        if (Xml::all($root, 'Signature') === []) {
            throw new SenderException('The document XML must be signed.');
        }

        return $document;
    }

    /**
     * Validate the request id (dId), 1 to 15 digits
     */
    private function requestId(int|string $id): string
    {
        $id = (string) $id;
        if (! preg_match('/^\d{1,15}$/', $id)) {
            throw new SenderException('The request id must have between 1 and 15 digits.');
        }

        return $id;
    }

    /**
     * Compress the batch XML into a zip archive
     */
    private function zip(string $xml): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sifen');
        if ($path === false) {
            throw new SenderException('Unable to create a temporary file for the batch.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new SenderException('Unable to create the batch zip.');
            }
            $zip->addFromString('lote.xml', $xml);
            $zip->close();

            $content = file_get_contents($path);
            if ($content === false) {
                throw new SenderException('Unable to read the batch zip.');
            }

            return $content;
        } finally {
            @unlink($path);
        }
    }
}
