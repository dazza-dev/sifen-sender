<?php

namespace DazzaDev\SifenSender\Tests\Integration;

use DazzaDev\SifenSender\Enums\Environments;
use DazzaDev\SifenSender\Sender;
use DazzaDev\SifenSender\Transport\CurlTransport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * RUC query against sifen-test, run only when SIFEN_P12, SIFEN_P12_PASSWORD and SIFEN_RUC are set.
 */
#[Group('integration')]
class SearchRucTest extends TestCase
{
    public function test_search_ruc_against_sifen_test(): void
    {
        $path = getenv('SIFEN_P12');
        $password = getenv('SIFEN_P12_PASSWORD');
        $ruc = getenv('SIFEN_RUC');

        if (! $path || $password === false || ! $ruc) {
            $this->markTestSkipped('Set SIFEN_P12, SIFEN_P12_PASSWORD and SIFEN_RUC to run.');
        }

        $sender = new Sender(Environments::TEST, CurlTransport::fromPkcs12($path, $password));
        $response = $sender->searchRuc(1, $ruc);

        $this->assertNotNull($response->code, $response->raw);
    }
}
