<?php

namespace DazzaDev\SifenSender\Tests;

use DazzaDev\SifenSender\Transport\CurlTransport;
use PHPUnit\Framework\TestCase;

class CurlTransportTest extends TestCase
{
    private const GATEWAY_FAILURE = [400, ['x-backside-transport' => 'FAIL FAIL'], '<dCodRes>0160</dCodRes>'];

    private const FOUND = [200, [], '<dCodRes>0502</dCodRes>'];

    public function test_gateway_failure_is_retried_until_a_response_arrives(): void
    {
        $transport = $this->transport([self::GATEWAY_FAILURE, self::GATEWAY_FAILURE, self::FOUND]);

        $this->assertSame('<dCodRes>0502</dCodRes>', $transport->post('https://sifen-test', '<x/>'));
        $this->assertSame(3, $transport->requests);
    }

    public function test_last_gateway_failure_is_returned_after_every_attempt(): void
    {
        $transport = $this->transport([self::GATEWAY_FAILURE, self::GATEWAY_FAILURE, self::GATEWAY_FAILURE, self::FOUND]);

        $this->assertSame('<dCodRes>0160</dCodRes>', $transport->post('https://sifen-test', '<x/>'));
        $this->assertSame(3, $transport->requests);
    }

    public function test_other_errors_are_not_retried(): void
    {
        $transport = $this->transport([[400, [], '<dCodRes>0141</dCodRes>'], self::FOUND]);

        $this->assertSame('<dCodRes>0141</dCodRes>', $transport->post('https://sifen-test', '<x/>'));
        $this->assertSame(1, $transport->requests);
    }

    public function test_generic_code_is_retried_without_the_gateway_header(): void
    {
        $transport = $this->transport([[200, [], '<ns2:dCodRes>0160</ns2:dCodRes>'], self::FOUND]);

        $this->assertSame('<dCodRes>0502</dCodRes>', $transport->post('https://sifen-test', '<x/>'));
        $this->assertSame(2, $transport->requests);
    }

    /**
     * Transport that answers each request with the next queued response
     *
     * @param  list<array{0: int, 1: array<string, string>, 2: string}>  $responses
     */
    private function transport(array $responses): CurlTransport
    {
        return new class($responses) extends CurlTransport
        {
            public int $requests = 0;

            /**
             * @param  list<array{0: int, 1: array<string, string>, 2: string}>  $responses
             */
            public function __construct(private array $responses)
            {
                parent::__construct('', '', null, 60, 3, 0);
            }

            protected function request(string $url, string $body): array
            {
                return $this->responses[$this->requests++];
            }
        };
    }
}
