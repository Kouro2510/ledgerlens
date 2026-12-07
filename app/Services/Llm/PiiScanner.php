<?php

namespace App\Services\Llm;

use App\Services\Invoices\TaxCode;

/**
 * Rule-based detector for identifiers that must not leave the company network.
 * Deliberately regex, not a model: it has to be fast, explainable and impossible to talk out of its answer.
 */
class PiiScanner
{
    private const BANK_KEYWORDS = 'stk|số tài khoản|so tai khoan|tài khoản số|account no\.?|account number|a\/c|iban';

    /**
     * @return array<string, int> identifier type => number of occurrences (only types that were found)
     */
    public function scan(string $text): array
    {
        $found = [
            'email' => preg_match_all('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', $text),
            'bank_account' => preg_match_all('/(?:'.self::BANK_KEYWORDS.')\W{0,5}\d[\d .-]{6,20}\d/iu', $text),
            'national_id' => preg_match_all('/(?<![\d-])\d{12}(?![\d-])/', $text),
            'tax_code' => 0,
            'phone' => 0,
        ];

        // A 10-digit number starting with 0 can be a company tax code or a mobile number.
        // The tax-code checksum tells them apart.
        preg_match_all('/(?<![\d-])(?:\+84|0)(?:[ .]?\d){9}(?:-\d{3})?(?![\d-])/', $text, $matches);
        foreach ($matches[0] as $candidate) {
            $digits = preg_replace('/^\+84/', '0', preg_replace('/[ .]/', '', $candidate));
            if (TaxCode::isValid($digits)) {
                $found['tax_code']++;
            } elseif (preg_match('/^0[35789]\d{8}$/', $digits)) {
                $found['phone']++;
            }
        }

        return array_filter($found);
    }

    public function hasAny(string $text): bool
    {
        return $this->scan($text) !== [];
    }
}
