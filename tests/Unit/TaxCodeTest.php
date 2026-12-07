<?php

namespace Tests\Unit;

use App\Services\Invoices\TaxCode;
use PHPUnit\Framework\TestCase;

class TaxCodeTest extends TestCase
{
    public function test_accepts_codes_with_a_correct_check_digit(): void
    {
        $this->assertTrue(TaxCode::isValid('0312456782'));
        $this->assertTrue(TaxCode::isValid('0109988772'));
        $this->assertTrue(TaxCode::isValid('0312456782-001')); // branch suffix
    }

    public function test_rejects_a_single_misread_digit(): void
    {
        $this->assertFalse(TaxCode::isValid('0312456783'));
        $this->assertFalse(TaxCode::isValid('0312456182'));
    }

    public function test_rejects_wrong_shapes(): void
    {
        foreach ([null, '', '031245678', '03124567820', '0312456782-1', 'abcdefghij', '0312 456 782'] as $code) {
            $this->assertFalse(TaxCode::hasValidFormat($code), var_export($code, true));
            $this->assertFalse(TaxCode::isValid($code), var_export($code, true));
        }
    }

    public function test_some_prefixes_have_no_valid_check_digit(): void
    {
        $this->assertNull(TaxCode::checkDigit('370112233'));
        $this->assertFalse(TaxCode::isValid('3701122330'));
    }
}
