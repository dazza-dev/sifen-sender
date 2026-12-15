<?php

namespace DazzaDev\SifenSender\Tests;

use DazzaDev\SifenSender\Enums\Environments;
use DazzaDev\SifenSender\Exceptions\SenderException;
use DazzaDev\SifenSender\Exceptions\SifenException;
use DazzaDev\SifenSender\Sender;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class SenderTest extends TestCase
{
    private const CDC = '01800695631001001000000122026120211234567893';

    private const CDC_2 = '01800695631001001000000132026120211234567890';

    private static function rde(string $cdc = self::CDC, string $type = '1', string $ruc = '80069563', bool $signed = true): string
    {
        $signature = $signed
            ? '<Signature xmlns="http://www.w3.org/2000/09/xmldsig#"><SignedInfo/></Signature>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rDE xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dVerFor>150</dVerFor>'
            .'<DE Id="'.$cdc.'"><gTimb><iTiDE>'.$type.'</iTiDE></gTimb>'
            .'<gDatGralOpe><gEmis><dRucEm>'.$ruc.'</dRucEm></gEmis></gDatGralOpe></DE>'
            .$signature.'</rDE>';
    }

    private static function soap(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope"><env:Header/><env:Body>'
            .$body
            .'</env:Body></env:Envelope>';
    }

    private static function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadXML($xml);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('soap', Sender::SOAP_NAMESPACE);
        $xpath->registerNamespace('s', Sender::NAMESPACE);

        return $xpath;
    }

    public function test_send_wraps_signed_rde_and_parses_approval(): void
    {
        $transport = new FakeTransport(self::soap(
            '<ns2:rRetEnviDe xmlns:ns2="http://ekuatia.set.gov.py/sifen/xsd"><ns2:rProtDe>'
            .'<ns2:Id>'.self::CDC.'</ns2:Id><ns2:dFecProc>2026-12-02T10:00:00-03:00</ns2:dFecProc>'
            .'<ns2:dDigVal>abc=</ns2:dDigVal><ns2:dEstRes>Aprobado</ns2:dEstRes><ns2:dProtAut>123456</ns2:dProtAut>'
            .'<ns2:gResProc><ns2:dCodRes>0260</ns2:dCodRes><ns2:dMsgRes>Autorización del DE satisfactoria</ns2:dMsgRes></ns2:gResProc>'
            .'</ns2:rProtDe></ns2:rRetEnviDe>'
        ));

        $response = (new Sender(Environments::TEST, $transport))->send(7, self::rde());

        $this->assertSame('https://sifen-test.set.gov.py/de/ws/sync/recibe.wsdl', $transport->url);
        $xpath = self::xpath((string) $transport->body);
        $this->assertSame('7', $xpath->evaluate('string(/soap:Envelope/soap:Body/s:rEnviDe/s:dId)'));
        $this->assertSame(self::CDC, $xpath->evaluate('string(/soap:Envelope/soap:Body/s:rEnviDe/s:xDE/s:rDE/s:DE/@Id)'));
        $this->assertStringNotContainsString('<?xml', substr((string) $transport->body, 10));

        $this->assertTrue($response->isApproved());
        $this->assertFalse($response->isRejected());
        $this->assertSame(self::CDC, $response->id);
        $this->assertSame('123456', $response->authorizationNumber);
        $this->assertSame('abc=', $response->digestValue);
        $this->assertSame([['code' => '0260', 'message' => 'Autorización del DE satisfactoria']], $response->messages);
    }

    public function test_send_parses_rejection(): void
    {
        $transport = new FakeTransport(self::soap(
            '<rRetEnviDe xmlns="http://ekuatia.set.gov.py/sifen/xsd"><rProtDe><dFecProc>2026-12-02T10:00:00-03:00</dFecProc>'
            .'<dEstRes>Rechazado</dEstRes><gResProc><dCodRes>1001</dCodRes><dMsgRes>CDC duplicado</dMsgRes></gResProc>'
            .'</rProtDe></rRetEnviDe>'
        ));

        $response = (new Sender(Environments::PRODUCTION, $transport))->send(1, self::rde());

        $this->assertSame('https://sifen.set.gov.py/de/ws/sync/recibe.wsdl', $transport->url);
        $this->assertTrue($response->isRejected());
        $this->assertFalse($response->isApproved());
        $this->assertSame('1001', $response->messages[0]['code']);
    }

    public function test_send_rejects_unsigned_document_and_invalid_id(): void
    {
        $sender = new Sender(Environments::TEST, new FakeTransport(''));

        try {
            $sender->send(1, self::rde(signed: false));
            $this->fail('Unsigned document accepted.');
        } catch (SenderException $exception) {
            $this->assertStringContainsString('signed', $exception->getMessage());
        }

        $this->expectException(SenderException::class);
        $sender->send('1234567890123456', self::rde());
    }

    public function test_soap_fault_throws_sifen_exception(): void
    {
        $transport = new FakeTransport(self::soap(
            '<env:Fault xmlns:env="http://www.w3.org/2003/05/soap-envelope"><env:Code><env:Value>env:Sender</env:Value></env:Code>'
            .'<env:Reason><env:Text xml:lang="es">Certificado no válido</env:Text></env:Reason></env:Fault>'
        ));

        $this->expectException(SifenException::class);
        $this->expectExceptionMessage('Certificado no válido');

        (new Sender(Environments::TEST, $transport))->send(1, self::rde());
    }

    public function test_send_batch_zips_documents(): void
    {
        $transport = new FakeTransport(self::soap(
            '<rResEnviLoteDe xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dFecProc>2026-12-02T10:00:00-03:00</dFecProc>'
            .'<dCodRes>0300</dCodRes><dMsgRes>Lote recibido con éxito</dMsgRes>'
            .'<dProtConsLote>987654321</dProtConsLote><dTpoProces>10</dTpoProces></rResEnviLoteDe>'
        ));

        $response = (new Sender(Environments::TEST, $transport))->sendBatch(3, [self::rde(), self::rde(self::CDC_2)]);

        $this->assertSame('https://sifen-test.set.gov.py/de/ws/async/recibe-lote.wsdl', $transport->url);
        $this->assertTrue($response->isReceived());
        $this->assertSame('987654321', $response->batchNumber);
        $this->assertSame('10', $response->processingTime);

        $encoded = self::xpath((string) $transport->body)->evaluate('string(//s:rEnvioLote/s:xDE)');
        $path = (string) tempnam(sys_get_temp_dir(), 'sifen-test');
        file_put_contents($path, base64_decode($encoded));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $batch = (string) $zip->getFromName('lote.xml');
        $zip->close();
        unlink($path);

        $xpath = self::xpath($batch);
        $this->assertSame(2.0, $xpath->evaluate('count(/rLoteDE/s:rDE)'));
        $this->assertSame(self::CDC_2, $xpath->evaluate('string(/rLoteDE/s:rDE[2]/s:DE/@Id)'));
    }

    public function test_send_batch_validates_documents(): void
    {
        $sender = new Sender(Environments::TEST, new FakeTransport(''));

        $cases = [
            'empty' => [],
            'too many' => array_fill(0, 51, self::rde()),
            'duplicated' => [self::rde(), self::rde()],
            'mixed types' => [self::rde(), self::rde(self::CDC_2, '5')],
            'mixed issuers' => [self::rde(), self::rde(self::CDC_2, '1', '80000001')],
        ];

        foreach ($cases as $name => $documents) {
            try {
                $sender->sendBatch(1, $documents);
                $this->fail("Batch accepted: {$name}.");
            } catch (SenderException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_search_batch_parses_results(): void
    {
        $transport = new FakeTransport(self::soap(
            '<rResEnviConsLoteDe xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dFecProc>2026-12-02T10:05:00-03:00</dFecProc>'
            .'<dCodResLot>0362</dCodResLot><dMsgResLot>Procesamiento de lote concluido</dMsgResLot>'
            .'<gResProcLote><id>'.self::CDC.'</id><dEstRes>Aprobado con observación</dEstRes><dProtAut>111</dProtAut>'
            .'<gResProc><dCodRes>0261</dCodRes><dMsgRes>Observación</dMsgRes></gResProc></gResProcLote>'
            .'<gResProcLote><id>'.self::CDC_2.'</id><dEstRes>Rechazado</dEstRes>'
            .'<gResProc><dCodRes>1000</dCodRes><dMsgRes>Error</dMsgRes></gResProc></gResProcLote>'
            .'</rResEnviConsLoteDe>'
        ));

        $response = (new Sender(Environments::TEST, $transport))->searchBatch(4, '108966926112549066');

        $this->assertSame('https://sifen-test.set.gov.py/de/ws/consultas/consulta-lote.wsdl', $transport->url);
        $this->assertSame('108966926112549066', self::xpath((string) $transport->body)->evaluate('string(//s:rEnviConsLoteDe/s:dProtConsLote)'));
        $this->assertTrue($response->isDone());
        $this->assertFalse($response->isProcessing());
        $this->assertCount(2, $response->results);
        $this->assertSame(self::CDC, $response->results[0]->id);
        $this->assertTrue($response->results[0]->isApprovedWithObservations());
        $this->assertTrue($response->results[0]->isApproved());
        $this->assertTrue($response->results[1]->isRejected());
    }

    public function test_search_returns_document_content(): void
    {
        $transport = new FakeTransport(self::soap(
            '<rEnviConsDeResponse xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dFecProc>2026-12-02T10:05:00-03:00</dFecProc>'
            .'<dCodRes>0422</dCodRes><dMsgRes>CDC encontrado</dMsgRes>'
            .'<xContenDE>&lt;rContDe&gt;&lt;/rContDe&gt;</xContenDE></rEnviConsDeResponse>'
        ));

        $response = (new Sender(Environments::TEST, $transport))->search(5, self::CDC);

        $this->assertSame('https://sifen-test.set.gov.py/de/ws/consultas/consulta.wsdl', $transport->url);
        $this->assertSame(self::CDC, self::xpath((string) $transport->body)->evaluate('string(//s:rEnviConsDeRequest/s:dCDC)'));
        $this->assertTrue($response->isFound());
        $this->assertSame('<rContDe></rContDe>', $response->content);

        $this->expectException(SenderException::class);
        (new Sender(Environments::TEST, $transport))->search(5, '123');
    }

    public function test_generic_rejection_is_not_taken_as_document_not_found(): void
    {
        $transport = new FakeTransport(self::genericRejection());

        $this->expectException(SenderException::class);
        $this->expectExceptionMessage('0160 XML Mal Formado.');
        (new Sender(Environments::TEST, $transport))->search(5, self::CDC);
    }

    public function test_generic_rejection_of_an_event_keeps_its_message(): void
    {
        $event = '<gGroupGesEve xmlns="http://ekuatia.set.gov.py/sifen/xsd"><rGesEve>'
            .'<Signature xmlns="http://www.w3.org/2000/09/xmldsig#"/></rGesEve></gGroupGesEve>';

        $response = (new Sender(Environments::TEST, new FakeTransport(self::genericRejection())))->sendEvent(8, $event);

        $this->assertFalse($response->isApproved());
        $this->assertTrue($response->results[0]->isRejected());
        $this->assertSame([['code' => '0160', 'message' => 'XML Mal Formado.']], $response->results[0]->messages);
    }

    private static function genericRejection(): string
    {
        return self::soap(
            '<ns2:rRetEnviDe xmlns:ns2="http://ekuatia.set.gov.py/sifen/xsd"><ns2:rProtDe><ns2:dEstRes>Rechazado</ns2:dEstRes>'
            .'<ns2:gResProc><ns2:dCodRes>0160</ns2:dCodRes><ns2:dMsgRes>XML Mal Formado.</ns2:dMsgRes></ns2:gResProc>'
            .'</ns2:rProtDe></ns2:rRetEnviDe>'
        );
    }

    public function test_search_ruc_parses_taxpayer(): void
    {
        $transport = new FakeTransport(self::soap(
            '<rResEnviConsRUC xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dCodRes>0502</dCodRes><dMsgRes>RUC encontrado</dMsgRes>'
            .'<xContRUC><dRUCCons>80069563</dRUCCons><dRazCons>EMPRESA S.A.</dRazCons><dCodEstCons>ACT</dCodEstCons>'
            .'<dDesEstCons>ACTIVO</dDesEstCons><dRUCFactElec>S</dRUCFactElec></xContRUC></rResEnviConsRUC>'
        ));

        $response = (new Sender(Environments::TEST, $transport))->searchRuc(6, '80069563');

        $this->assertSame('https://sifen-test.set.gov.py/de/ws/consultas/consulta-ruc.wsdl', $transport->url);
        $this->assertSame('80069563', self::xpath((string) $transport->body)->evaluate('string(//s:rEnviConsRUC/s:dRUCCons)'));
        $this->assertTrue($response->isFound());
        $this->assertSame('EMPRESA S.A.', $response->name);
        $this->assertSame('ACTIVO', $response->statusDescription);
        $this->assertTrue($response->isElectronicInvoicer());

        $this->expectException(SenderException::class);
        (new Sender(Environments::TEST, $transport))->searchRuc(6, '80069563-1');
    }

    public function test_send_event_wraps_group_and_parses_results(): void
    {
        $event = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<gGroupGesEve xmlns="http://ekuatia.set.gov.py/sifen/xsd"><rGesEve><rEve Id="15"><dFecFirma>2026-12-02T10:00:00</dFecFirma></rEve>'
            .'<Signature xmlns="http://www.w3.org/2000/09/xmldsig#"/></rGesEve></gGroupGesEve>';

        $transport = new FakeTransport(self::soap(
            '<rRetEnviEventoDe xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dFecProc>2026-12-02T10:01:00-03:00</dFecProc>'
            .'<gResProcEVe><dEstRes>Aprobado</dEstRes><dProtAut>222</dProtAut><id>15</id>'
            .'<gResProc><dCodRes>0600</dCodRes><dMsgRes>Evento registrado correctamente</dMsgRes></gResProc></gResProcEVe>'
            .'</rRetEnviEventoDe>'
        ));

        $response = (new Sender(Environments::TEST, $transport))->sendEvent(8, $event);

        $this->assertSame('https://sifen-test.set.gov.py/de/ws/eventos/evento.wsdl', $transport->url);
        $this->assertSame('15', self::xpath((string) $transport->body)->evaluate('string(//s:rEnviEventoDe/s:dEvReg/s:gGroupGesEve/s:rGesEve/s:rEve/@Id)'));
        $this->assertTrue($response->isApproved());
        $this->assertSame('15', $response->results[0]->id);
        $this->assertSame('222', $response->results[0]->authorizationNumber);

        $this->expectException(SenderException::class);
        (new Sender(Environments::TEST, $transport))->sendEvent(8, self::rde());
    }
}
