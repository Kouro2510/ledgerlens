<?php

namespace Tests\Unit;

use App\Services\Invoices\InvoiceValidator;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class InvoiceValidatorTest extends TestCase
{
    private const SOURCE = <<<'TXT'
        Số: 0000127   Ngày 15/11/2026
        Mã số thuế: 0312456782
        Cộng tiền hàng: 6.050.000   Tiền thuế GTGT: 605.000   Tổng cộng: 6.655.000
        TXT;

    private function invoice(array $overrides = []): array
    {
        return array_replace([
            'seller_name' => 'CÔNG TY TNHH SAO MAI',
            'seller_tax_code' => '0312456782',
            'buyer_name' => 'CÔNG TY PHƯƠNG NAM',
            'buyer_tax_code' => '0109988772',
            'invoice_number' => '0000127',
            'invoice_date' => '2026-11-15',
            'currency' => 'VND',
            'subtotal' => 6050000.0,
            'vat_amount' => 605000.0,
            'total' => 6655000.0,
            'lines' => [
                ['description' => 'Giấy A4', 'quantity' => 20.0, 'unit_price' => 85000.0, 'amount' => 1700000.0, 'vat_rate' => 10.0],
                ['description' => 'Mực in', 'quantity' => 3.0, 'unit_price' => 1250000.0, 'amount' => 3750000.0, 'vat_rate' => 10.0],
                ['description' => 'Bìa hồ sơ', 'quantity' => 50.0, 'unit_price' => 12000.0, 'amount' => 600000.0, 'vat_rate' => 10.0],
            ],
        ], $overrides);
    }

    /** @return array<string, array> failed checks keyed by code */
    private function failures(array $data, string $source = self::SOURCE, bool $duplicate = false): array
    {
        $checks = (new InvoiceValidator)->validate($data, $source, $duplicate, Carbon::parse('2026-12-07'));

        return array_column(array_filter($checks, fn ($c) => ! $c['passed']), null, 'code');
    }

    public function test_a_correct_invoice_passes_every_check(): void
    {
        $this->assertSame([], $this->failures($this->invoice()));
    }

    public function test_total_that_does_not_add_up_blocks_approval(): void
    {
        $source = str_replace('6.655.000', '6.665.000', self::SOURCE);
        $failures = $this->failures($this->invoice(['total' => 6665000.0]), $source);

        $this->assertSame(['total'], array_keys($failures));
        $this->assertSame('error', $failures['total']['severity']);
    }

    public function test_line_amount_and_subtotal_are_recomputed(): void
    {
        $data = $this->invoice();
        $data['lines'][0]['amount'] = 1900000.0; // 20 x 85,000 is 1,700,000

        $this->assertEqualsCanonicalizing(['line_amounts', 'subtotal', 'vat'], array_keys($this->failures($data)));
    }

    public function test_misread_tax_code_is_a_warning_but_wrong_shape_is_an_error(): void
    {
        $misread = $this->failures($this->invoice(['seller_tax_code' => '0312456783']), str_replace('0312456782', '0312456783', self::SOURCE));
        $this->assertSame('warning', $misread['seller_tax_code']['severity']);

        $short = $this->failures($this->invoice(['seller_tax_code' => '03124567']), str_replace('0312456782', '03124567', self::SOURCE));
        $this->assertSame('error', $short['seller_tax_code']['severity']);
    }

    public function test_values_that_are_not_in_the_source_text_are_flagged_as_invented(): void
    {
        $failures = $this->failures($this->invoice(['invoice_number' => '0000999']));

        $this->assertSame(['grounding'], array_keys($failures));
        $this->assertStringContainsString('invoice number', $failures['grounding']['detail']);
    }

    public function test_grounding_accepts_other_number_styles(): void
    {
        $source = str_replace(['6.655.000', '6.050.000', '605.000'], ['6,655,000.00', '6,050,000.00', '605,000.00'], self::SOURCE);

        $this->assertSame([], $this->failures($this->invoice(), $source));
    }

    public function test_missing_fields_future_dates_and_duplicates_block(): void
    {
        $failures = $this->failures($this->invoice(['seller_name' => null, 'invoice_date' => '2027-01-01']), duplicate: true);

        $this->assertEqualsCanonicalizing(['required_fields', 'invoice_date', 'duplicate'], array_keys($failures));
    }

    public function test_foreign_currency_uses_cent_tolerance(): void
    {
        $data = $this->invoice(['currency' => 'USD', 'subtotal' => 4200.0, 'vat_amount' => 420.0, 'total' => 4620.5, 'lines' => []]);
        $source = 'No.: 0000127 Tax code 0312456782 Total 4,620.50';

        $this->assertSame(['total'], array_keys($this->failures($data, $source)));
    }
}
