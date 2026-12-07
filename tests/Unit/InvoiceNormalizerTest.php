<?php

namespace Tests\Unit;

use App\Services\Invoices\InvoiceNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InvoiceNormalizerTest extends TestCase
{
    #[DataProvider('numbers')]
    public function test_parses_vietnamese_and_english_number_styles(mixed $input, ?float $expected): void
    {
        $this->assertSame($expected, (new InvoiceNormalizer)->number($input));
    }

    public static function numbers(): array
    {
        return [
            'vietnamese thousands' => ['1.500.000', 1500000.0],
            'english thousands' => ['1,500,000', 1500000.0],
            'vietnamese with decimals' => ['1.500.000,50', 1500000.5],
            'english with decimals' => ['4,620.00', 4620.0],
            'single thousands group' => ['85.000', 85000.0],
            'decimal point' => ['1.5', 1.5],
            'decimal comma' => ['12,75', 12.75],
            'percent' => ['10%', 10.0],
            'currency suffix' => ['6.655.000 đ', 6655000.0],
            'already a number' => [6655000, 6655000.0],
            'negative' => ['-250.000', -250000.0],
            'empty' => ['', null],
            'words' => ['n/a', null],
            'null' => [null, null],
        ];
    }

    public function test_parses_common_date_formats_and_rejects_impossible_dates(): void
    {
        $normalizer = new InvoiceNormalizer;

        $this->assertSame('2026-11-15', $normalizer->date('2026-11-15'));
        $this->assertSame('2026-11-15', $normalizer->date('15/11/2026'));
        $this->assertSame('2026-11-15', $normalizer->date('15-11-2026'));
        $this->assertNull($normalizer->date('31/02/2026'));
        $this->assertNull($normalizer->date('next week'));
        $this->assertNull($normalizer->date(null));
    }

    public function test_normalizes_a_messy_model_answer(): void
    {
        $data = (new InvoiceNormalizer)->normalize([
            'seller_name' => "  CÔNG TY   TNHH\nSAO MAI ",
            'seller_tax_code' => 'MST: 0312456782',
            'buyer_name' => 'null',
            'invoice_number' => '0000127',
            'invoice_date' => '15/11/2026',
            'currency' => 'vnd',
            'total' => '6.655.000',
            'lines' => [
                ['description' => 'Giấy A4', 'quantity' => '20', 'unit_price' => '85.000', 'amount' => '1.700.000', 'vat_rate' => '10%'],
                ['description' => null, 'quantity' => null, 'unit_price' => null, 'amount' => null, 'vat_rate' => null],
                'not a line',
            ],
        ]);

        $this->assertSame('CÔNG TY TNHH SAO MAI', $data['seller_name']);
        $this->assertSame('0312456782', $data['seller_tax_code']);
        $this->assertNull($data['buyer_name']);
        $this->assertNull($data['buyer_tax_code']);
        $this->assertSame('2026-11-15', $data['invoice_date']);
        $this->assertSame('VND', $data['currency']);
        $this->assertSame(6655000.0, $data['total']);
        $this->assertNull($data['subtotal']);
        $this->assertCount(1, $data['lines'], 'empty and malformed lines are dropped');
        $this->assertSame(85000.0, $data['lines'][0]['unit_price']);
        $this->assertSame(10.0, $data['lines'][0]['vat_rate']);
    }
}
