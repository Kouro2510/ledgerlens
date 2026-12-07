<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\LlmCall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvoiceFlowTest extends TestCase
{
    use RefreshDatabase;

    private string $text;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->text = file_get_contents(database_path('samples/invoices/01-office-supplies-vi.txt'));
        $this->actingAs(User::factory()->create());
    }

    /** What a well-behaved model returns for sample invoice 01. */
    private function extraction(array $overrides = []): array
    {
        return array_replace([
            'seller_name' => 'CÔNG TY TNHH THIẾT BỊ VĂN PHÒNG SAO MAI',
            'seller_tax_code' => '0312456782',
            'buyer_name' => 'CÔNG TY CỔ PHẦN TƯ VẤN PHƯƠNG NAM',
            'buyer_tax_code' => '0109988772',
            'invoice_number' => '0000127',
            'invoice_date' => '2026-11-15',
            'currency' => 'VND',
            'lines' => [
                ['description' => 'Giấy A4 Double A 80gsm', 'quantity' => 20, 'unit_price' => 85000, 'amount' => 1700000, 'vat_rate' => 10],
                ['description' => 'Mực in HP 107A', 'quantity' => 3, 'unit_price' => 1250000, 'amount' => 3750000, 'vat_rate' => 10],
                ['description' => 'Bìa hồ sơ nhựa', 'quantity' => 50, 'unit_price' => 12000, 'amount' => 600000, 'vat_rate' => 10],
            ],
            'subtotal' => 6050000,
            'vat_amount' => 605000,
            'total' => 6655000,
        ], $overrides);
    }

    private function fakeModel(array ...$answers): void
    {
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            $sequence->push(['message' => ['content' => json_encode($answer)], 'prompt_eval_count' => 900, 'eval_count' => 250]);
        }
        Http::fake(['ollama:11434/api/chat' => $sequence]);
    }

    /** The reviewer's form, pre-filled the way the page renders it. */
    private function form(Invoice $invoice, array $overrides = []): array
    {
        $invoice = $invoice->fresh();
        $header = array_map(fn ($v) => $v === null ? null : (string) $v, $invoice->only(Invoice::FIELDS));

        return array_replace($header, [
            'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
            'lines' => $invoice->lines->map(fn ($l) => array_map('strval', $l->only(['description', 'quantity', 'unit_price', 'amount', 'vat_rate'])))->all(),
        ], $overrides);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        auth()->logout();

        $this->get('/invoices')->assertRedirect('/login');
        $this->post('/invoices', ['text' => $this->text])->assertRedirect('/login');
        $this->assertSame(0, Invoice::count());
    }

    public function test_upload_extract_check_and_approve(): void
    {
        $this->fakeModel($this->extraction());

        $this->post('/invoices', ['text' => $this->text])->assertRedirect();

        $invoice = Invoice::sole();
        $this->assertSame(Invoice::NEEDS_REVIEW, $invoice->status);
        $this->assertSame('0000127', $invoice->invoice_number);
        $this->assertSame(6655000.0, $invoice->total);
        $this->assertCount(3, $invoice->lines);
        $this->assertSame([], array_filter($invoice->checks, fn ($c) => ! $c['passed']), 'every check passes');

        // The invoice text was processed locally and the call was logged without its content.
        $call = LlmCall::sole();
        $this->assertSame(['invoice_extraction', 'local', 'confidential', 900], [$call->feature, $call->provider, $call->sensitivity, $call->prompt_tokens]);

        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Approve')->assertSee('SAO MAI');

        $this->post(route('invoices.approve', $invoice))->assertRedirect()->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::APPROVED, $invoice->status);
        $this->assertSame(auth()->id(), $invoice->reviewed_by);

        // Approved invoices are final.
        $this->put(route('invoices.update', $invoice), $this->form($invoice, ['total' => '1']))->assertStatus(409);
        $this->post(route('invoices.reject', $invoice))->assertStatus(409);
    }

    public function test_the_same_invoice_uploaded_twice_is_processed_once(): void
    {
        $this->fakeModel($this->extraction());

        $this->post('/invoices', ['text' => $this->text]);
        $this->post('/invoices', ['text' => '  '.str_replace("\n", "\r\n", $this->text)."\n\n"])
            ->assertRedirect(route('invoices.show', Invoice::sole()));

        $this->assertSame(1, Invoice::count());
        Http::assertSentCount(1);
    }

    public function test_a_misread_total_blocks_approval_until_the_reviewer_corrects_it(): void
    {
        $this->fakeModel($this->extraction(['total' => 6565000])); // the model swapped two digits

        $this->post('/invoices', ['text' => $this->text]);
        $invoice = Invoice::sole();

        $failed = array_column(array_filter($invoice->checks, fn ($c) => ! $c['passed']), 'code');
        $this->assertEqualsCanonicalizing(['total', 'grounding'], $failed);

        $this->post(route('invoices.approve', $invoice))->assertSessionHasErrors('approve');
        $this->assertSame(Invoice::NEEDS_REVIEW, $invoice->fresh()->status);

        // Vietnamese formatting typed by a person is accepted.
        $this->put(route('invoices.update', $invoice), $this->form($invoice, ['total' => '6.655.000']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(6655000.0, $invoice->total);
        $this->assertSame([], $invoice->blockingChecks());
        $this->assertCount(3, $invoice->lines);

        $this->post(route('invoices.approve', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(Invoice::APPROVED, $invoice->fresh()->status);
    }

    public function test_an_invoice_whose_own_arithmetic_is_wrong_can_only_be_rejected(): void
    {
        $text = file_get_contents(database_path('samples/invoices/03-transport-wrong-total-vi.txt'));
        $this->fakeModel([
            'seller_name' => 'CÔNG TY TNHH VẬN TẢI BÌNH MINH XANH', 'seller_tax_code' => '3107778888',
            'buyer_name' => 'CÔNG TY CỔ PHẦN TƯ VẤN PHƯƠNG NAM', 'buyer_tax_code' => '0109988772',
            'invoice_number' => '0003391', 'invoice_date' => '2026-12-02', 'currency' => 'VND',
            'lines' => [
                ['description' => 'Cước vận chuyển', 'quantity' => 4, 'unit_price' => 2800000, 'amount' => 11200000, 'vat_rate' => 8],
                ['description' => 'Phí bốc xếp', 'quantity' => 4, 'unit_price' => 350000, 'amount' => 1400000, 'vat_rate' => 8],
            ],
            'subtotal' => 12600000, 'vat_amount' => 1008000, 'total' => 13680000,
        ]);

        $this->travelTo('2026-12-07');
        $this->post('/invoices', ['text' => $text]);
        $invoice = Invoice::sole();

        $this->assertSame(['total'], array_column($invoice->blockingChecks(), 'code'));
        $this->post(route('invoices.approve', $invoice))->assertSessionHasErrors('approve');

        $this->post(route('invoices.reject', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(Invoice::REJECTED, $invoice->fresh()->status);
    }

    public function test_a_second_invoice_with_the_same_seller_and_number_is_flagged_as_duplicate(): void
    {
        $this->fakeModel($this->extraction(), $this->extraction());

        $this->post('/invoices', ['text' => $this->text]);
        $this->post('/invoices', ['text' => $this->text."\nBản sao gửi lại ngày 20/11/2026."]);

        [$first, $second] = Invoice::orderBy('id')->get()->all();
        $this->assertSame([], $first->blockingChecks());
        $this->assertSame(['duplicate'], array_column($second->blockingChecks(), 'code'));
    }

    public function test_an_unusable_model_answer_fails_visibly_and_can_be_retried(): void
    {
        Http::fake(['ollama:11434/api/chat' => Http::sequence()
            ->push(['message' => ['content' => 'Sorry, I cannot read this.']])
            ->push(['message' => ['content' => json_encode($this->extraction())]])]);

        $this->post('/invoices', ['text' => $this->text])->assertStatus(500); // the sync test queue rethrows; a real worker does not

        $invoice = Invoice::sole();
        $this->assertSame(Invoice::FAILED, $invoice->status);
        $this->assertStringContainsString('valid JSON', $invoice->error);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Try again');

        $this->post(route('invoices.retry', $invoice))->assertRedirect();
        $this->assertSame(Invoice::NEEDS_REVIEW, $invoice->fresh()->status);
    }

    public function test_upload_is_validated(): void
    {
        $this->post('/invoices', ['text' => 'too short'])->assertSessionHasErrors('file');
        $this->post('/invoices', [])->assertSessionHasErrors('file');
        $this->assertSame(0, Invoice::count());
        Http::assertNothingSent();
    }

    public function test_csv_export_lists_approved_invoices_and_neutralises_formulas(): void
    {
        $this->fakeModel($this->extraction(['seller_name' => '=HYPERLINK("http://evil.test")']));
        $this->post('/invoices', ['text' => $this->text]);
        $this->post(route('invoices.approve', Invoice::sole()))->assertSessionHasNoErrors();

        $csv = $this->get('/invoices/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('0000127,2026-11-15', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK", $csv);
        $this->assertStringContainsString('6655000', $csv);
    }

    public function test_pages_render(): void
    {
        Http::fake(['ollama:11434/api/tags' => Http::response(['models' => [['name' => 'qwen2.5:3b']]])]);

        $this->get('/')->assertOk()->assertSee('bge-m3'); // reported as not downloaded
        $this->get('/invoices')->assertOk();
        $this->get('/documents')->assertOk();
        $this->get('/ask')->assertOk();
        $this->get('/usage')->assertOk()->assertSee('External model is disabled');
    }
}
