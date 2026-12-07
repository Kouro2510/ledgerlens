@extends('layouts.app')

@section('title', 'Overview')

@section('content')
    <h1>Overview</h1>
    <p class="lead">The model reads documents. Rules check the numbers. A person approves.</p>

    @if (! $health['reachable'])
        <div class="alert alert-bad">
            The local model server is not reachable at <span class="mono">{{ config('llm.ollama.base_url') }}</span>.
            Uploads will be queued and fail until it is running.
        </div>
    @elseif ($missingModels !== [])
        <div class="alert alert-warn">
            The model server is running, but these models are not downloaded yet:
            <span class="mono">{{ implode(', ', $missingModels) }}</span>.
            Run <span class="mono">ollama pull &lt;model&gt;</span> on the server.
        </div>
    @endif

    <div class="grid grid-4">
        <div class="card">
            <div class="stat-label">Invoices to review</div>
            <div class="stat-value">{{ $invoiceCounts['needs_review'] ?? 0 }}</div>
            <div class="stat-note"><a href="{{ route('invoices.index', ['status' => 'needs_review']) }}">Open the queue</a></div>
        </div>
        <div class="card">
            <div class="stat-label">Invoices approved</div>
            <div class="stat-value">{{ $invoiceCounts['approved'] ?? 0 }}</div>
            <div class="stat-note"><a href="{{ route('invoices.export') }}">Download CSV</a></div>
        </div>
        <div class="card">
            <div class="stat-label">Documents indexed</div>
            <div class="stat-value">{{ $documentCount }}</div>
            <div class="stat-note"><a href="{{ route('documents.index') }}">Manage documents</a></div>
        </div>
        <div class="card">
            <div class="stat-label">Questions asked</div>
            <div class="stat-value">{{ $questionCount }}</div>
            <div class="stat-note"><a href="{{ route('questions.index') }}">Ask a question</a></div>
        </div>
    </div>

    <div class="card">
        <h2>Waiting for review</h2>
        @if ($toReview->isEmpty())
            <p class="empty">Nothing is waiting. <a href="{{ route('invoices.index') }}">Upload an invoice</a>.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Invoice</th><th>Seller</th><th class="num">Total</th><th>Checks</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($toReview as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number ?? 'No number' }}</a></td>
                            <td>{{ $invoice->seller_name ?? '-' }}</td>
                            <td class="num">{{ $invoice->total !== null ? number_format($invoice->total) : '-' }} {{ $invoice->currency }}</td>
                            <td>
                                @if ($invoice->blockingChecks() === [])
                                    <span class="badge badge-ok">All passed</span>
                                @else
                                    <span class="badge badge-bad">{{ count($invoice->blockingChecks()) }} failed</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
