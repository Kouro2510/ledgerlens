<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use Carbon\Carbon;

/**
 * Everything that can be checked with certainty is checked here, with plain rules.
 * No model is involved: arithmetic, formats and duplicates need exact, explainable answers.
 *
 * Severity "error" blocks approval; "warning" is shown to the reviewer but does not block.
 */
class InvoiceValidator
{
    public function validateInvoice(Invoice $invoice): array
    {
        $data = $invoice->toData();

        $isDuplicate = filled($data['invoice_number']) && filled($data['seller_tax_code'])
            && Invoice::query()
                ->where('id', '!=', $invoice->id)
                ->where('seller_tax_code', $data['seller_tax_code'])
                ->where('invoice_number', $data['invoice_number'])
                ->whereIn('status', [Invoice::NEEDS_REVIEW, Invoice::APPROVED])
                ->exists();

        return $this->validate($data, $invoice->raw_text, $isDuplicate);
    }

    /** @return array<int, array{code: string, label: string, passed: bool, severity: string, detail: string}> */
    public function validate(array $data, string $sourceText, bool $isDuplicate = false, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $tolerance = ($data['currency'] ?? 'VND') === 'VND' ? 1.0 : 0.01;
        $lines = $data['lines'] ?? [];
        $checks = [];

        // --- completeness
        $missing = array_keys(array_filter(
            ['seller name' => $data['seller_name'] ?? null, 'invoice number' => $data['invoice_number'] ?? null,
                'invoice date' => $data['invoice_date'] ?? null, 'total' => $data['total'] ?? null],
            fn ($v) => $v === null || $v === '',
        ));
        $checks[] = $this->check('required_fields', 'Required fields present', $missing === [], 'error',
            $missing === [] ? 'Seller, number, date and total are filled.' : 'Missing: '.implode(', ', $missing).'.');

        // --- tax codes
        $sellerTax = $data['seller_tax_code'] ?? null;
        if (blank($sellerTax)) {
            $checks[] = $this->check('seller_tax_code', 'Seller tax code', false, 'warning', 'No seller tax code found.');
        } elseif (! TaxCode::hasValidFormat($sellerTax)) {
            $checks[] = $this->check('seller_tax_code', 'Seller tax code', false, 'error', "\"{$sellerTax}\" is not 10 digits (optionally -NNN).");
        } else {
            $valid = TaxCode::isValid($sellerTax);
            $checks[] = $this->check('seller_tax_code', 'Seller tax code', $valid, 'warning',
                $valid ? 'Format and check digit are valid.' : "Check digit of {$sellerTax} does not match - possibly misread.");
        }
        if (filled($data['buyer_tax_code'] ?? null)) {
            $valid = TaxCode::isValid($data['buyer_tax_code']);
            $checks[] = $this->check('buyer_tax_code', 'Buyer tax code', $valid, 'warning',
                $valid ? 'Format and check digit are valid.' : "Check digit or format of {$data['buyer_tax_code']} does not match.");
        }

        // --- date
        if (filled($data['invoice_date'] ?? null)) {
            $date = Carbon::parse($data['invoice_date']);
            $ok = $date->lte($today) && $date->gte($today->copy()->subYears(10));
            $checks[] = $this->check('invoice_date', 'Invoice date is plausible', $ok, 'error',
                $ok ? $date->format('d/m/Y').'.' : $date->format('d/m/Y').' is in the future or more than 10 years old.');
        }

        // --- arithmetic
        $badLines = [];
        foreach ($lines as $i => $line) {
            if (isset($line['quantity'], $line['unit_price'], $line['amount'])
                && abs($line['quantity'] * $line['unit_price'] - $line['amount']) > $tolerance) {
                $badLines[] = $i + 1;
            }
        }
        if ($lines !== []) {
            $checks[] = $this->check('line_amounts', 'Line amount = quantity x unit price', $badLines === [], 'error',
                $badLines === [] ? count($lines).' line(s) checked.' : 'Does not hold for line '.implode(', ', $badLines).'.');
        }

        $lineSum = array_sum(array_map(fn ($l) => $l['amount'] ?? 0, $lines));
        if ($lines !== [] && isset($data['subtotal'])) {
            $ok = abs($lineSum - $data['subtotal']) <= $tolerance;
            $checks[] = $this->check('subtotal', 'Subtotal = sum of lines', $ok, 'error',
                $this->money($lineSum).' from lines vs '.$this->money($data['subtotal']).' stated.');
        }

        if (isset($data['subtotal'], $data['vat_amount'], $data['total'])) {
            $expected = $data['subtotal'] + $data['vat_amount'];
            $ok = abs($expected - $data['total']) <= $tolerance;
            $checks[] = $this->check('total', 'Total = subtotal + VAT', $ok, 'error',
                $this->money($data['subtotal']).' + '.$this->money($data['vat_amount']).' = '.$this->money($expected)
                .($ok ? '.' : ', but the total says '.$this->money($data['total']).'.'));
        }

        $ratedLines = array_filter($lines, fn ($l) => isset($l['vat_rate'], $l['amount']));
        if ($lines !== [] && count($ratedLines) === count($lines) && isset($data['vat_amount'])) {
            $expectedVat = array_sum(array_map(fn ($l) => $l['amount'] * $l['vat_rate'] / 100, $lines));
            // VAT is rounded per line on real invoices, so allow one unit of drift per line.
            $ok = abs($expectedVat - $data['vat_amount']) <= $tolerance * max(1, count($lines));
            $checks[] = $this->check('vat', 'VAT matches the line rates', $ok, 'warning',
                $this->money($expectedVat).' expected vs '.$this->money($data['vat_amount']).' stated.');
        }

        // --- grounding: catches values the model invented instead of read
        $ungrounded = [];
        if (filled($data['invoice_number'] ?? null) && ! $this->textContains($sourceText, $data['invoice_number'])) {
            $ungrounded[] = 'invoice number';
        }
        if (isset($data['total']) && ! $this->textContainsNumber($sourceText, $data['total'])) {
            $ungrounded[] = 'total';
        }
        if (filled($sellerTax) && ! $this->textContains($sourceText, $sellerTax)) {
            $ungrounded[] = 'seller tax code';
        }
        $checks[] = $this->check('grounding', 'Key values appear in the source text', $ungrounded === [], 'error',
            $ungrounded === [] ? 'Invoice number, total and tax code were found verbatim.' : 'Not found in the source: '.implode(', ', $ungrounded).'.');

        // --- duplicate
        $checks[] = $this->check('duplicate', 'Not a duplicate', ! $isDuplicate, 'error',
            $isDuplicate ? 'Another invoice with the same seller tax code and number already exists.' : 'No other invoice with this seller and number.');

        return $checks;
    }

    private function check(string $code, string $label, bool $passed, string $severity, string $detail): array
    {
        return compact('code', 'label', 'passed', 'severity', 'detail');
    }

    private function money(float $value): string
    {
        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, '.', ',');
    }

    private function textContains(string $haystack, string $needle): bool
    {
        $squash = fn (string $s) => mb_strtolower(preg_replace('/\s+/u', '', $s));

        return str_contains($squash($haystack), $squash($needle));
    }

    /** True when the number is written somewhere in the text, in any common thousands/decimal style. */
    private function textContainsNumber(string $text, float $number): bool
    {
        $whole = fmod($number, 1.0) === 0.0;
        $wanted = $whole ? [number_format($number, 0, '', '')] : [number_format($number, 2, '', ''), rtrim(number_format($number, 2, '', ''), '0')];

        preg_match_all('/\d[\d.,]*\d|\d/', $text, $compact);          // 1.500.000 / 1,500,000.50
        preg_match_all('/\d{1,3}(?: \d{3})+(?:[.,]\d+)?/', $text, $spaced); // 1 500 000

        foreach ([...$compact[0], ...$spaced[0]] as $written) {
            $digits = preg_replace('/\D/', '', $written);
            // "1.500.000,00" carries two decimal zeros the parsed number does not have.
            $candidates = [$digits, $whole && preg_match('/[.,]00$/', $written) ? substr($digits, 0, -2) : $digits];
            if (array_intersect($wanted, $candidates) !== []) {
                return true;
            }
        }

        return false;
    }
}
