<?php

namespace Tests\Unit;

use App\Services\Payments\DarajaClient;
use PHPUnit\Framework\TestCase;

class DarajaClientUnitTest extends TestCase
{
    public function test_it_normalizes_various_phone_formats(): void
    {
        // 07... format
        $this->assertEquals('254712345678', DarajaClient::normalizePhone('0712345678'));
        $this->assertEquals('254799112233', DarajaClient::normalizePhone('0799112233'));

        // +254... format
        $this->assertEquals('254712345678', DarajaClient::normalizePhone('+254712345678'));

        // 254... format
        $this->assertEquals('254712345678', DarajaClient::normalizePhone('254712345678'));

        // 7... format
        $this->assertEquals('254712345678', DarajaClient::normalizePhone('712345678'));

        // 01... format (Safaricom new prefix)
        $this->assertEquals('254112345678', DarajaClient::normalizePhone('0112345678'));

        // formatted with spaces / dashes
        $this->assertEquals('254712345678', DarajaClient::normalizePhone('+254 712-345-678'));
    }
}
