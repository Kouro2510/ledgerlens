@extends('layouts.app')

@section('title', 'AI usage')

@section('content')
    <div class="page-head">
        <div>
            <h1>AI usage</h1>
            <p class="lead">Every model call is logged: where it ran, why, and how many tokens it used. Prompts are not stored.</p>
        </div>
        <div class="tabs" style="margin:0">
            @foreach ($periods as $period)
                <a href="{{ route('usage', ['days' => $period]) }}" @class(['active' => $days === $period])>{{ $period }} days</a>
            @endforeach
        </div>
    </div>

    <div class="grid grid-4">
        <div class="card">
            <div class="stat-label">Model calls</div>
            <div class="stat-value">{{ number_format($totalCalls) }}</div>
            <div class="stat-note">last {{ $days }} days</div>
        </div>
        <div class="card">
            <div class="stat-label">Sent outside this server</div>
            <div class="stat-value">{{ number_format($externalCalls) }}</div>
            <div class="stat-note">{{ $externalConfigured ? 'External model enabled for public data' : 'External model is disabled' }}</div>
        </div>
        <div class="card">
            <div class="stat-label">Tokens (in / out)</div>
            <div class="stat-value" style="font-size:22px">{{ number_format($promptTokens) }} / {{ number_format($completionTokens) }}</div>
            <div class="stat-note">processed</div>
        </div>
        <div class="card">
            <div class="stat-label">Same workload on a hosted API</div>
            <div class="stat-value">${{ number_format($referenceCost, $referenceCost < 10 ? 4 : 2) }}</div>
            <div class="stat-note">at ${{ config('llm.reference_price.input_per_mtok') }} / ${{ config('llm.reference_price.output_per_mtok') }} per million tokens</div>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <h2>By feature</h2>
            @if ($byFeature->isEmpty())
                <p class="empty">No calls in this period.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr><th>Feature</th><th>Ran on</th><th class="num">Calls</th><th class="num">Failed</th><th class="num">Tokens</th><th class="num">Avg time</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($byFeature as $row)
                            <tr>
                                <td>{{ str_replace('_', ' ', $row->feature) }}</td>
                                <td><span class="badge badge-{{ $row->provider === 'local' ? 'ok' : 'warn' }}">{{ $row->provider }}</span></td>
                                <td class="num">{{ number_format($row->calls) }}</td>
                                <td class="num">{{ number_format($row->failed) }}</td>
                                <td class="num">{{ number_format($row->prompt_tokens + $row->completion_tokens) }}</td>
                                <td class="num">{{ number_format($row->avg_latency_ms / 1000, 1) }} s</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card">
            <h2>Why each call ran where it did</h2>
            @if ($byReason->isEmpty())
                <p class="empty">No calls in this period.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr><th>Routing reason</th><th>Ran on</th><th class="num">Calls</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($byReason as $row)
                            <tr>
                                <td class="mono">{{ $row->route_reason }}</td>
                                <td><span class="badge badge-{{ $row->provider === 'local' ? 'ok' : 'warn' }}">{{ $row->provider }}</span></td>
                                <td class="num">{{ number_format($row->calls) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <h2>Local model server</h2>
        <p>
            @if ($health['reachable'])
                <span class="badge badge-ok">Reachable</span>
            @else
                <span class="badge badge-bad">Not reachable</span>
            @endif
            <span class="mono">{{ config('llm.ollama.base_url') }}</span>
        </p>
        <p class="muted small">
            Chat model: <span class="mono">{{ $chatModel }}</span> · Embedding model: <span class="mono">{{ $embedModel }}</span><br>
            Installed: <span class="mono">{{ $health['models'] ? implode(', ', $health['models']) : 'none' }}</span>
            @if ($health['error']) <br>{{ $health['error'] }} @endif
        </p>
    </div>

    <div class="card">
        <h2>Latest calls</h2>
        @if ($recent->isEmpty())
            <p class="empty">No calls yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Time</th><th>Feature</th><th>Kind</th><th>Model</th><th>Data class</th><th>Routing reason</th><th>Identifiers found</th><th class="num">Tokens</th><th class="num">Time</th><th>Result</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($recent as $call)
                        <tr>
                            <td class="nowrap small">{{ $call->created_at->format('d/m H:i:s') }}</td>
                            <td>{{ str_replace('_', ' ', $call->feature) }}</td>
                            <td>{{ $call->kind }}</td>
                            <td class="mono">{{ $call->model }}</td>
                            <td>{{ $call->sensitivity }}</td>
                            <td class="mono">{{ $call->route_reason }}</td>
                            <td class="small">
                                @forelse ($call->pii_findings ?? [] as $type => $count)
                                    {{ str_replace('_', ' ', $type) }} ×{{ $count }}@if (! $loop->last), @endif
                                @empty
                                    <span class="muted">-</span>
                                @endforelse
                            </td>
                            <td class="num">{{ number_format($call->prompt_tokens + $call->completion_tokens) }}</td>
                            <td class="num">{{ number_format($call->latency_ms / 1000, 1) }} s</td>
                            <td>
                                <span class="badge badge-{{ $call->status === 'ok' ? 'ok' : 'bad' }}" @if ($call->error) title="{{ $call->error }}" @endif>{{ $call->status }}</span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
