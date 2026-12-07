<?php

namespace App\Console\Commands;

use App\Jobs\IndexDocument;
use App\Jobs\ProcessInvoice;
use App\Models\Document;
use App\Models\Invoice;
use App\Services\Llm\Sensitivity;
use App\Services\TextExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class DemoCommand extends Command
{
    protected $signature = 'ledgerlens:demo';

    protected $description = 'Queue the sample invoices and documents from database/samples (fictional companies)';

    public function handle(TextExtractor $extractor): int
    {
        foreach (glob(database_path('samples/invoices/*.txt')) as $path) {
            $text = $extractor->clean(file_get_contents($path));
            $invoice = Invoice::firstOrCreate(
                ['content_hash' => Invoice::hashText($text)],
                ['source_filename' => basename($path), 'raw_text' => $text, 'status' => Invoice::QUEUED],
            );
            if ($invoice->wasRecentlyCreated) {
                ProcessInvoice::dispatch($invoice->id);
            }
            $this->line(($invoice->wasRecentlyCreated ? 'queued   ' : 'exists   ').basename($path));
        }

        foreach (glob(database_path('samples/documents/*.md')) as $path) {
            $content = $extractor->clean(file_get_contents($path));
            $title = Str::of($content)->before("\n")->ltrim('# ')->toString();
            $document = Document::firstOrCreate(
                ['source_filename' => basename($path)],
                ['title' => $title, 'sensitivity' => Sensitivity::Internal, 'content' => $content, 'status' => Document::QUEUED],
            );
            if ($document->wasRecentlyCreated) {
                IndexDocument::dispatch($document->id);
            }
            $this->line(($document->wasRecentlyCreated ? 'queued   ' : 'exists   ').basename($path));
        }

        $this->info('Done. Keep "php artisan queue:work" running to process them.');

        return self::SUCCESS;
    }
}
