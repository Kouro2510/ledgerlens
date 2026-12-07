<?php

namespace App\Services\Llm;

/**
 * How sensitive a piece of data is. The gateway uses this to decide where it may be processed.
 */
enum Sensitivity: string
{
    case Public = 'public';             // already published, or harmless if leaked
    case Internal = 'internal';         // company-internal: policies, procedures
    case Confidential = 'confidential'; // invoices, customers, money, people

    public function rank(): int
    {
        return match ($this) {
            self::Public => 0,
            self::Internal => 1,
            self::Confidential => 2,
        };
    }

    public static function strictest(self ...$levels): self
    {
        $strictest = self::Public;
        foreach ($levels as $level) {
            if ($level->rank() > $strictest->rank()) {
                $strictest = $level;
            }
        }

        return $strictest;
    }
}
