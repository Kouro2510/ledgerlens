@extends('layouts.app')

@section('title', 'Invoices')

@section('content')
    <div class="page-head">
        <div>
            <h1>Invoices</h1>
            <p class="lead">Upload an invoice. The local model reads it, the rules check it, you approve it.</p>
        </div>
        <a class="btn" href="{{ route('invoices.export') }}">Download approved (CSV)</a>
    </div>

    <form class="card" method="POST" action="{{ route('invoices.store') }}" enctype="multipart/form-data">
        @csrf
        <h2>New invoice</h2>
        <div class="field">
            <label for="file">PDF or text file</label>
            <input id="file" type="file" name="file" accept=".pdf,.txt">
            <div class="hint">PDFs need a text layer (e-invoices have one). Scanned images are not supported yet.</div>
        </div>
        <div class="or">or paste the invoice text</div>
        <div class="field">
            <label for="text">Invoice text</label>
            <textarea id="text" name="text" rows="6">{{ old('text') }}</textarea>
        </div>
        <button class="btn btn-primary" type="submit">Read invoice</button>
    </form>

    <div class="tabs">
        <a href="{{ route('invoices.index') }}" @class(['active' => ! $status])>All ({{ $counts->sum() }})</a>
        @foreach (['needs_review' => 'Needs review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'failed' => 'Failed'] as $key => $label)
            <a href="{{ route('invoices.index', ['status' => $key]) }}" @class(['active' => $status === $key])>{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
        @endforeach
    </div>

    <div class="card">
        @if ($invoices->isEmpty())
            <p class="empty">No invoices here yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Invoice</th><th>Date</th><th>Seller</th><th class="num">Total</th><th>Status</th><th>Checks</th><th>Uploaded</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number ?? $invoice->source_filename ?? 'Invoice #'.$invoice->id }}</a></td>
                            <td class="nowrap">{{ $invoice->invoice_date?->format('d/m/Y') ?? '-' }}</td>
                            <td>{{ $invoice->seller_name ?? '-' }}</td>
                            <td class="num">{{ $invoice->total !== null ? number_format($invoice->total).' '.$invoice->currency : '-' }}</td>
                            <td>@include('partials.status', ['status' => $invoice->status])</td>
                            <td>
                                @if ($invoice->checks === null)
                                    <span class="muted">-</span>
                                @elseif ($invoice->blockingChecks() === [])
                                    <span class="badge badge-ok">Passed</span>
                                @else
                                    <span class="badge badge-bad">{{ count($invoice->blockingChecks()) }} failed</span>
                                @endif
                            </td>
                            <td class="nowrap muted small">{{ $invoice->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pagination', ['paginator' => $invoices])
        @endif
    </div>
@endsection
