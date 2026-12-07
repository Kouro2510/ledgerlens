<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\Invoices\InvoiceExtractor;
use App\Services\Invoices\InvoiceNormalizer;
use App\Services\Invoices\InvoiceValidator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Model inference on CPU takes tens of seconds, so it runs on the queue, never inside a web request.
 * Pipeline: model reads -> normaliser cleans -> rules check -> a human approves.
 */
class ProcessInvoice implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1; // a failed extraction is shown to the user with a Retry button instead of looping silently

    public function __construct(public int $invoiceId) {}

    public function handle(InvoiceExtractor $extractor, InvoiceNormalizer $normalizer, InvoiceValidator $validator): void
    {
        $invoice = Invoice::find($this->invoiceId);
        if (! $invoice || ! $invoice->isPending()) {
            return;
        }
        $invoice->update(['status' => Invoice::PROCESSING, 'error' => null]);

        $raw = $extractor->extract($invoice->raw_text);

        DB::transaction(function () use ($invoice, $raw, $normalizer, $validator) {
            $invoice->extraction = $raw;
            $invoice->fillFromData($normalizer->normalize($raw));
            $invoice->update(['checks' => $validator->validateInvoice($invoice), 'status' => Invoice::NEEDS_REVIEW]);
        });
    }

    public function failed(?Throwable $e): void
    {
        Invoice::whereKey($this->invoiceId)->update([
            'status' => Invoice::FAILED,
            'error' => mb_substr($e?->getMessage() ?? 'Unknown error', 0, 1000),
        ]);
    }
}
