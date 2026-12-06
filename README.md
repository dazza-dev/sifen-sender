# SIFEN Sender 🇵🇾

Paquete para enviar documentos electrónicos y eventos a los web services del SIFEN (Paraguay): recepción síncrona, recepción por lotes, consulta de lotes, consulta de documentos, consulta de RUC y eventos.

Recibe XML ya firmados (ver [sifen-signer](https://github.com/dazza-dev/sifen-signer)) y devuelve las respuestas parseadas.

## Instalación

```bash
composer require dazza-dev/sifen-sender
```

## Uso

```php
use DazzaDev\SifenSender\Enums\Environments;
use DazzaDev\SifenSender\Sender;
use DazzaDev\SifenSender\Transport\CurlTransport;

$transport = CurlTransport::fromPkcs12('/ruta/certificado.p12', 'clave');
// o con PEM: new CurlTransport($certificadoPem, $llavePrivadaPem)

$sender = new Sender(Environments::TEST, $transport);

// Síncrono: 1 DE firmado
$response = $sender->send(id: 1, signedXml: $signedXml);
$response->isApproved();            // Aprobado o Aprobado con observación
$response->isRejected();
$response->authorizationNumber;     // dProtAut
$response->messages;                // [['code' => '0260', 'message' => '...']]

// Asíncrono: hasta 50 DE del mismo tipo y mismo RUC emisor
$batch = $sender->sendBatch(id: 2, signedXmls: [$xml1, $xml2]);
if ($batch->isReceived()) {
    $result = $sender->searchBatch(id: 3, batchNumber: $batch->batchNumber);
    $result->isProcessing();        // 0361
    $result->isDone();              // 0362
    $result->results;               // ProcessingResult[] por CDC
}

// Consultas
$document = $sender->search(id: 4, cdc: '0180…');
$taxpayer = $sender->searchRuc(id: 5, ruc: '80069563'); // sin dígito verificador

// Eventos (gGroupGesEve firmado)
$event = $sender->sendEvent(id: 6, signedEventXml: $signedEvent);
```

`id` es el `dId` de la petición (1 a 15 dígitos); lo genera quien llama.

Todas las respuestas guardan el XML original en `raw`.

## Errores

- `SenderException`: validación local (lote inválido, CDC, RUC, XML sin firma) o fallo de red.
- `SifenException`: SIFEN respondió con un SOAP Fault.

## Validaciones antes de enviar

- El XML de un DE debe tener raíz `rDE` y estar firmado; el de eventos, raíz `gGroupGesEve` y firmado.
- Lote: 1 a 50 DE, mismo `iTiDE`, mismo `dRucEm`, sin CDC repetidos y mensaje menor a 1000 KB.

## Certificado

El transporte usa TLS 1.2 mutuo con el certificado del contribuyente, cargado en memoria (`CURLOPT_SSLCERT_BLOB`), sin archivos temporales.

Los `.p12` con cifrado heredado (RC2-40) no abren con OpenSSL 3+; en ese caso extrae el PEM con `DazzaDev\SifenSigner\Certificate` y usa `new CurlTransport($pem, $key)`.

## Tests

```bash
composer test
composer analyse
```

La prueba de integración contra `sifen-test` (grupo `integration`) solo corre con `SIFEN_P12`, `SIFEN_P12_PASSWORD` y `SIFEN_RUC` definidos.

## Contribuciones

Contribuciones son bienvenidas. Si encuentras algún error o tienes ideas para mejoras, por favor abre un issue o envía un pull request. Asegúrate de seguir las guías de contribución.

## Autor

SIFEN Sender fue creado por [DAZZA](https://github.com/dazza-dev).

## Licencia

Este proyecto está licenciado bajo la [Licencia MIT](https://opensource.org/licenses/MIT).
