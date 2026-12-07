@extends('layouts.app')

@section('title', $invoice->invoice_number ?? 'Invoice #'.$invoice->id)

@php
    $editable = $invoice->isReviewable();
    $blocking = $invoice->blockingChecks();
    // Plain number for a form field: "1500000" or "0.5", never "1.5E+6".
    $num = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $lines = old('lines', $invoice->lines->map->only(\App\Models\InvoiceLine::FIELDS)->all());
@endphp

@section('content')
    <p class="small"><a href="{{ route('invoices.index') }}">&larr; All invoices</a></p>

    <div class="page-head">
        <div>
            <h1>{{ $invoice->invoice_number ?? 'Invoice #'.$invoice->id }}</h1>
            <p class="lead">
                @include('partials.status', ['status' => $invoice->status])
                @if ($invoice->source_filename) <span class="muted">· {{ $invoice->source_filename }}</span> @endif
                @if ($invoice->reviewed_at)
                    <span class="muted">· {{ $invoice->status }} by {{ $invoice->reviewer?->name ?? 'a deleted user' }} on {{ $invoice->reviewed_at->format('d/m/Y H:i') }}</span>
                @endif
            </p>
        </div>
    </div>

    @if ($invoice->isPending())
        <div class="alert alert-info">
            <span class="spinner"></span>
            The local model is reading this invoice. On a CPU-only server this takes up to a minute; the page updates by itself.
        </div>
        @include('partials.poll', ['url' => route('invoices.status', $invoice)])
    @elseif ($invoice->status === \App\Models\Invoice::FAILED)
        <div class="alert alert-bad">
            <strong>Reading failed.</strong> {{ $invoice->error }}
            <form method="POST" action="{{ route('invoices.retry', $invoice) }}" style="margin-top:10px">
                @csrf
                <button class="btn" type="submit">Try again</button>
            </form>
        </div>
    @endif

    <div class="grid grid-2">
        <div>
            @if (! $invoice->isPending() && $invoice->status !== \App\Models\Invoice::FAILED)
                <div class="card">
                    <h2>Checks</h2>
                    <ul class="checks">
                        @foreach ($invoice->checks ?? [] as $check)
                            <li class="{{ $check['passed'] ? 'check-pass' : 'check-'.$check['severity'] }}">
                                <span class="check-icon">{{ $check['passed'] ? '✓' : ($check['severity'] === 'error' ? '✕' : '!') }}</span>
                                <span>{{ $check['label'] }}
                                    @unless ($check['passed'])
                                        <span class="badge badge-{{ $check['severity'] === 'error' ? 'bad' : 'warn' }}">{{ $check['severity'] === 'error' ? 'Blocks approval' : 'Warning' }}</span>
                                    @endunless
                                </span>
                                <span class="check-detail">{{ $check['detail'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <form class="card" method="POST" action="{{ route('invoices.update', $invoice) }}">
                    @csrf
                    @method('PUT')
                    <h2>Extracted data</h2>
                    <fieldset @disabled(! $editable) style="border:0;padding:0;margin:0;min-width:0">
                        <div class="field-row">
                            <div class="field">
                                <label for="invoice_number">Invoice number</label>
                                <input id="invoice_number" type="text" name="invoice_number" value="{{ old('invoice_number', $invoice->invoice_number) }}">
                            </div>
                            <div class="field">
                                <label for="invoice_date">Invoice date</label>
                                <input id="invoice_date" type="date" name="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d')) }}">
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field">
                                <label for="seller_name">Seller</label>
                                <input id="seller_name" type="text" name="seller_name" value="{{ old('seller_name', $invoice->seller_name) }}">
                            </div>
                            <div class="field">
                                <label for="seller_tax_code">Seller tax code</label>
                                <input id="seller_tax_code" type="text" name="seller_tax_code" value="{{ old('seller_tax_code', $invoice->seller_tax_code) }}">
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field">
                                <label for="buyer_name">Buyer</label>
                                <input id="buyer_name" type="text" name="buyer_name" value="{{ old('buyer_name', $invoice->buyer_name) }}">
                            </div>
                            <div class="field">
                                <label for="buyer_tax_code">Buyer tax code</label>
                                <input id="buyer_tax_code" type="text" name="buyer_tax_code" value="{{ old('buyer_tax_code', $invoice->buyer_tax_code) }}">
                            </div>
                        </div>

                        <label>Lines</label>
                        <div class="table-wrap">
                            <table class="lines-table">
                                <thead>
                                <tr><th>Description</th><th>Qty</th><th>Unit price</th><th>Amount</th><th>VAT %</th></tr>
                                </thead>
                                <tbody>
                                @foreach ([...$lines, ...($editable ? [[]] : [])] as $i => $line)
                                    <tr>
                                        <td><input type="text" name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}" aria-label="Description, line {{ $i + 1 }}" @if (! $line) placeholder="Add a line" @endif></td>
                                        @foreach (['quantity', 'unit_price', 'amount', 'vat_rate'] as $field)
                                            <td><input type="text" inputmode="decimal" name="lines[{{ $i }}][{{ $field }}]"
                                                       value="{{ is_string($line[$field] ?? null) ? $line[$field] : $num($line[$field] ?? null) }}"
                                                       aria-label="{{ str_replace('_', ' ', $field) }}, line {{ $i + 1 }}"></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="hint">Clear every field of a line to remove it.</div>

                        <div class="field-row" style="margin-top:14px">
                            <div class="field">
                                <label for="subtotal">Subtotal</label>
                                <input id="subtotal" type="text" inputmode="decimal" name="subtotal" value="{{ old('subtotal', $num($invoice->subtotal)) }}">
                            </div>
                            <div class="field">
                                <label for="vat_amount">VAT</label>
                                <input id="vat_amount" type="text" inputmode="decimal" name="vat_amount" value="{{ old('vat_amount', $num($invoice->vat_amount)) }}">
                            </div>
                            <div class="field">
                                <label for="total">Total</label>
                                <input id="total" type="text" inputmode="decimal" name="total" value="{{ old('total', $num($invoice->total)) }}">
                            </div>
                            <div class="field">
                                <label for="currency">Currency</label>
                                <input id="currency" type="text" name="currency" maxlength="3" value="{{ old('currency', $invoice->currency) }}">
                            </div>
                        </div>

                        @if ($editable)
                            <button class="btn" type="submit">Save corrections and re-check</button>
                        @endif
                    </fieldset>
                </form>

                @if ($editable)
                    <div class="card">
                        <h2>Decision</h2>
                        @if ($blocking !== [])
                            <p class="muted">{{ count($blocking) }} check(s) block approval. Correct the data above, or reject the invoice.</p>
                        @else
                            <p class="muted">Every blocking check passed. Compare the data with the source text, then approve.</p>
                        @endif
                        <div class="actions">
                            <form method="POST" action="{{ route('invoices.approve', $invoice) }}">
                                @csrf
                                <button class="btn btn-primary" type="submit" @disabled($blocking !== [])>Approve</button>
                            </form>
                            <form method="POST" action="{{ route('invoices.reject', $invoice) }}">
                                @csrf
                                <button class="btn btn-danger" type="submit">Reject</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endif
        </div>

        <div class="card">
            <h2>Source text</h2>
            <pre class="source-text">{{ $invoice->raw_text }}</pre>
        </div>
    </div>
@endsection
