<?php

namespace DazzaDev\SifenSender\Enums;

/**
 * SIFEN environments.
 */
enum Environments: int
{
    case TEST = 1;
    case PRODUCTION = 2;

    /**
     * Base URL of the web services
     */
    public function baseUrl(): string
    {
        return match ($this) {
            self::TEST => 'https://sifen-test.set.gov.py',
            self::PRODUCTION => 'https://sifen.set.gov.py',
        };
    }
}
