<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_filename')->nullable();
            $table->longText('raw_text');
            // SHA-256 of the normalised source text: the same file uploaded twice is caught before any LLM time is spent.
            $table->char('content_hash', 64)->unique();
            $table->string('status', 20)->default('queued')->index();

            $table->string('seller_name')->nullable();
            $table->string('seller_tax_code', 20)->nullable();
            $table->string('buyer_name')->nullable();
            $table->string('buyer_tax_code', 20)->nullable();
            $table->string('invoice_number', 50)->nullable();
            $table->date('invoice_date')->nullable();
            $table->char('currency', 3)->default('VND');
            $table->decimal('subtotal', 18, 2)->nullable();
            $table->decimal('vat_amount', 18, 2)->nullable();
            $table->decimal('total', 18, 2)->nullable();

            $table->json('checks')->nullable();      // rule-based validation results
            $table->json('extraction')->nullable();  // untouched model output, kept for audit
            $table->text('error')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['seller_tax_code', 'invoice_number']);
            $table->index(['status', 'invoice_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 500)->nullable();
            $table->decimal('quantity', 18, 3)->nullable();
            $table->decimal('unit_price', 18, 2)->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->decimal('vat_rate', 5, 2)->nullable();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('source_filename')->nullable();
            $table->string('sensitivity', 20)->default('internal');
            $table->longText('content');
            $table->string('status', 20)->default('queued')->index();
            $table->unsignedInteger('chunk_count')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('content');
            $table->longText('embedding'); // JSON array of floats; see docs/ARCHITECTURE.md for why not a vector DB
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('question');
            $table->text('answer')->nullable();
            $table->json('sources')->nullable();
            $table->float('top_score')->nullable();
            $table->string('status', 20)->default('queued')->index();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        // One row per model call. Prompts and completions are deliberately NOT stored here:
        // the audit log must not become a second copy of confidential data.
        Schema::create('llm_calls', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 40)->index();
            $table->string('kind', 10);            // chat | embed
            $table->string('provider', 20);        // local | external
            $table->string('model', 80);
            $table->string('sensitivity', 20);
            $table->string('route_reason', 60);
            $table->json('pii_findings')->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->string('status', 10);          // ok | failed
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['llm_calls', 'questions', 'document_chunks', 'documents', 'invoice_lines', 'invoices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
