<?php

namespace App\Services\Invoices;

use Carbon\Carbon;
use Throwable;

/**
 * Turns whatever came back from the model (or from the review form) into one predictable shape.
 * The model is asked for clean numbers and ISO dates, but it is never trusted to comply.
 */
class InvoiceNormalizer
{
    private const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'];

    public function normalize(array $raw): array
    {
        $lines = [];
        foreach ((array) ($raw['lines'] ?? []) as $line) {
            if (! is_array($line)) {
                continue;
            }
            $normalized = [
                'description' => $this->text($line['description'] ?? null, 500),
                'quantity' => $this->number($line['quantity'] ?? null),
                'unit_price' => $this->number($line['unit_price'] ?? null),
                'amount' => $this->number($line['amount'] ?? null),
                'vat_rate' => $this->number($line['vat_rate'] ?? null),
            ];
            if (array_filter($normalized, fn ($v) => $v !== null) !== []) {
                $lines[] = $normalized;
            }
        }

        return [
            'seller_name' => $this->text($raw['seller_name'] ?? null),
            'seller_tax_code' => $this->taxCode($raw['seller_tax_code'] ?? null),
            'buyer_name' => $this->text($raw['buyer_name'] ?? null),
            'buyer_tax_code' => $this->taxCode($raw['buyer_tax_code'] ?? null),
            'invoice_number' => $this->text($raw['invoice_number'] ?? null, 50),
            'invoice_date' => $this->date($raw['invoice_date'] ?? null),
            'currency' => strtoupper(substr($this->text($raw['currency'] ?? null) ?? 'VND', 0, 3)),
            'subtotal' => $this->number($raw['subtotal'] ?? null),
            'vat_amount' => $this->number($raw['vat_amount'] ?? null),
            'total' => $this->number($raw['total'] ?? null),
            'lines' => $lines,
        ];
    }

    /**
     * Parses "1.500.000", "1,500,000", "1.500.000,50", "1500000.5", "10%" ...
     * Vietnamese documents use "." for thousands and "," for decimals; English ones the opposite.
     */
    public function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (! is_string($value)) {
            return null;
        }

        $s = preg_replace('/[^\d.,-]/u', '', $value);
        if ($s === '' || ! preg_match('/\d/', $s)) {
            return null;
        }

        $lastDot = strrpos($s, '.');
        $lastComma = strrpos($s, ',');

        if ($lastDot !== false && $lastComma !== false) {
            // Both present: whichever comes last is the decimal separator.
            [$decimal, $thousands] = $lastDot > $lastComma ? ['.', ','] : [',', '.'];
            $s = str_replace($decimal, '.', str_replace($thousands, '', $s));
        } elseif ($lastDot !== false || $lastComma !== false) {
            $sep = $lastDot !== false ? '.' : ',';
            // One kind only: "1.500" / "1.500.000" are thousands groups, "1.5" / "12,75" are decimals.
            $isThousands = substr_count($s, $sep) > 1 || preg_match('/^-?\d{1,3}\\'.$sep.'\d{3}$/', $s);
            $s = str_replace($sep, $isThousands ? '' : '.', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    public function date(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        foreach (self::DATE_FORMATS as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, trim($value));
                if ($date && $date->format($format) === trim($value)) {
                    return $date->format('Y-m-d');
                }
            } catch (Throwable) {
                // try the next format
            }
        }

        return null;
    }

    private function text(mixed $value, int $max = 255): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' || in_array(strtolower($text), ['null', 'n/a', 'none'], true) ? null : mb_substr($text, 0, $max);
    }

    private function taxCode(mixed $value): ?string
    {
        $text = $this->text($value, 30);

        return $text === null ? null : preg_replace('/[^\d-]/', '', $text);
    }
}
