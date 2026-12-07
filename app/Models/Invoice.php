<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const QUEUED = 'queued';
    public const PROCESSING = 'processing';
    public const NEEDS_REVIEW = 'needs_review';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const FAILED = 'failed';

    public const STATUSES = [self::QUEUED, self::PROCESSING, self::NEEDS_REVIEW, self::APPROVED, self::REJECTED, self::FAILED];

    /** Header fields the model extracts and a reviewer may correct. */
    public const FIELDS = [
        'seller_name', 'seller_tax_code', 'buyer_name', 'buyer_tax_code', 'invoice_number',
        'invoice_date', 'currency', 'subtotal', 'vat_amount', 'total',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'subtotal' => 'float',
            'vat_amount' => 'float',
            'total' => 'float',
            'checks' => 'array',
            'extraction' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Whitespace and letter case are ignored, so the same invoice exported twice still hashes the same. */
    public static function hashText(string $text): string
    {
        return hash('sha256', mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text))));
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::QUEUED, self::PROCESSING], true);
    }

    public function isReviewable(): bool
    {
        return $this->status === self::NEEDS_REVIEW;
    }

    /** Checks that block approval (severity "error" and not passed). */
    public function blockingChecks(): array
    {
        return array_values(array_filter(
            $this->checks ?? [],
            fn (array $c) => ! $c['passed'] && $c['severity'] === 'error',
        ));
    }

    /** Same shape the validator and the extractor work with. */
    public function toData(): array
    {
        $data = $this->only(self::FIELDS);
        $data['invoice_date'] = $this->invoice_date?->format('Y-m-d');
        $data['lines'] = $this->lines->map(fn (InvoiceLine $l) => $l->only(InvoiceLine::FIELDS))->all();

        return $data;
    }

    public function fillFromData(array $data): void
    {
        $this->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        $this->currency = $this->currency ?: 'VND';
        $this->save();

        $this->lines()->delete();
        foreach (array_values($data['lines'] ?? []) as $i => $line) {
            $this->lines()->create(['position' => $i + 1] + array_intersect_key($line, array_flip(InvoiceLine::FIELDS)));
        }
        $this->unsetRelation('lines');
    }
}
