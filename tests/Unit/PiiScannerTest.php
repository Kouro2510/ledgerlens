<?php

namespace Tests\Unit;

use App\Services\Llm\PiiScanner;
use PHPUnit\Framework\TestCase;

class PiiScannerTest extends TestCase
{
    public function test_clean_text_has_no_findings(): void
    {
        $scanner = new PiiScanner;

        $this->assertSame([], $scanner->scan('Employees receive 12 days of annual leave. Invoices over 5.000.000 VND are paid by transfer.'));
        $this->assertFalse($scanner->hasAny('The office opens at 8:30 on 15/11/2026.'));
    }

    public function test_detects_each_identifier_type(): void
    {
        $findings = (new PiiScanner)->scan(<<<'TXT'
            Contact hoa.tran@example.com or 0912 345 678.
            MST 0312456782, STK: 1903 5566 7788 at Techcombank.
            CCCD 079201001234.
            TXT);

        $this->assertSame(['email' => 1, 'bank_account' => 1, 'national_id' => 1, 'tax_code' => 1, 'phone' => 1], $findings);
    }

    public function test_checksum_separates_tax_codes_from_phone_numbers(): void
    {
        $scanner = new PiiScanner;

        $this->assertSame(['tax_code' => 1], $scanner->scan('MST: 0312456782'));
        $this->assertSame(['phone' => 1], $scanner->scan('Hotline: +84 912 345 678'));
        $this->assertSame(['tax_code' => 1], $scanner->scan('Chi nhánh: 0312456782-001'));
    }
}
