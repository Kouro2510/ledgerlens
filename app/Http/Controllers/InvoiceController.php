<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessInvoice;
use App\Models\Invoice;
use App\Services\Invoices\InvoiceNormalizer;
use App\Services\Invoices\InvoiceValidator;
use App\Services\TextExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        return view('invoices.index', [
            'invoices' => Invoice::query()
                ->when(in_array($status, Invoice::STATUSES, true), fn ($q) => $q->where('status', $status))
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'status' => $status,
            'counts' => Invoice::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function store(Request $request, TextExtractor $extractor): RedirectResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:5120', 'extensions:pdf,txt'],
            'text' => ['nullable', 'string', 'max:50000'],
        ]);

        try {
            $text = $request->hasFile('file')
                ? $extractor->fromUpload($request->file('file'))
                : $extractor->clean((string) $request->input('text'));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        if (mb_strlen($text) < 30) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF or text file, or paste the invoice text (at least 30 characters).']);
        }

        // Same content twice: reuse the existing record instead of paying for a second extraction.
        $hash = Invoice::hashText($text);
        if ($existing = Invoice::where('content_hash', $hash)->first()) {
            return redirect()->route('invoices.show', $existing)
                ->with('status', 'This invoice was already uploaded. Showing the existing record.');
        }

        $invoice = Invoice::create([
            'user_id' => $request->user()->id,
            'source_filename' => $request->file('file')?->getClientOriginalName(),
            'raw_text' => $text,
            'content_hash' => $hash,
            'status' => Invoice::QUEUED,
        ]);
        ProcessInvoice::dispatch($invoice->id);

        return redirect()->route('invoices.show', $invoice);
    }

    public function show(Invoice $invoice): View
    {
        return view('invoices.show', ['invoice' => $invoice->load('lines', 'reviewer')]);
    }

    /** Polled by the page while the model is working. */
    public function status(Invoice $invoice): JsonResponse
    {
        return response()->json(['status' => $invoice->status, 'pending' => $invoice->isPending()]);
    }

    /** The reviewer corrects fields; every rule is re-run on the corrected data. */
    public function update(Request $request, Invoice $invoice, InvoiceNormalizer $normalizer, InvoiceValidator $validator): RedirectResponse
    {
        abort_unless($invoice->isReviewable(), 409, 'Only invoices waiting for review can be edited.');

        $input = $request->validate([
            'seller_name' => ['nullable', 'string', 'max:255'],
            'seller_tax_code' => ['nullable', 'string', 'max:20'],
            'buyer_name' => ['nullable', 'string', 'max:255'],
            'buyer_tax_code' => ['nullable', 'string', 'max:20'],
            'invoice_number' => ['nullable', 'string', 'max:50'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3'],
            'subtotal' => ['nullable', 'string', 'max:30'],
            'vat_amount' => ['nullable', 'string', 'max:30'],
            'total' => ['nullable', 'string', 'max:30'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.quantity' => ['nullable', 'string', 'max:30'],
            'lines.*.unit_price' => ['nullable', 'string', 'max:30'],
            'lines.*.amount' => ['nullable', 'string', 'max:30'],
            'lines.*.vat_rate' => ['nullable', 'string', 'max:10'],
        ]);

        DB::transaction(function () use ($invoice, $input, $normalizer, $validator) {
            $invoice->fillFromData($normalizer->normalize($input));
            $invoice->update(['checks' => $validator->validateInvoice($invoice)]);
        });

        return redirect()->route('invoices.show', $invoice)->with('status', 'Saved. The checks were run again on your corrections.');
    }

    public function approve(Request $request, Invoice $invoice, InvoiceValidator $validator): RedirectResponse
    {
        abort_unless($invoice->isReviewable(), 409, 'This invoice is not waiting for review.');

        // Re-validate at the moment of approval: a duplicate may have been approved since the page was loaded.
        $invoice->update(['checks' => $validator->validateInvoice($invoice)]);
        if ($invoice->blockingChecks() !== []) {
            return redirect()->route('invoices.show', $invoice)
                ->withErrors(['approve' => 'Fix the failed checks before approving, or reject the invoice.']);
        }

        $invoice->update(['status' => Invoice::APPROVED, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return redirect()->route('invoices.show', $invoice)->with('status', 'Invoice approved.');
    }

    public function reject(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->isReviewable(), 409, 'This invoice is not waiting for review.');

        $invoice->update(['status' => Invoice::REJECTED, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return redirect()->route('invoices.show', $invoice)->with('status', 'Invoice rejected.');
    }

    public function retry(Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === Invoice::FAILED, 409, 'Only failed invoices can be retried.');

        $invoice->update(['status' => Invoice::QUEUED, 'error' => null]);
        ProcessInvoice::dispatch($invoice->id);

        return redirect()->route('invoices.show', $invoice);
    }

    /** Approved invoices as CSV, the format an accounting system can import. */
    public function export(): StreamedResponse
    {
        $columns = ['invoice_number', 'invoice_date', 'seller_name', 'seller_tax_code', 'buyer_name', 'buyer_tax_code',
            'currency', 'subtotal', 'vat_amount', 'total'];

        return response()->streamDownload(function () use ($columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens Vietnamese text correctly
            fputcsv($out, [...$columns, 'approved_at']);
            Invoice::where('status', Invoice::APPROVED)->orderBy('invoice_date')->orderBy('id')
                ->chunkById(500, function ($invoices) use ($out, $columns) {
                    foreach ($invoices as $invoice) {
                        $data = ['invoice_date' => $invoice->invoice_date?->format('Y-m-d')] + $invoice->only($columns);
                        $row = array_map(fn ($c) => self::csvSafe($data[$c]), $columns);
                        fputcsv($out, [...$row, $invoice->reviewed_at?->format('Y-m-d H:i')]);
                    }
                });
            fclose($out);
        }, 'approved-invoices-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A cell starting with = + - @ would run as a formula in Excel; the text came from an uploaded document. */
    private static function csvSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
