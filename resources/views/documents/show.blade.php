@extends('layouts.app')

@section('title', $document->title)

@section('content')
    <p class="small"><a href="{{ route('documents.index') }}">&larr; All documents</a></p>

    <h1>{{ $document->title }}</h1>
    <p class="lead">
        @include('partials.status', ['status' => $document->status])
        <span class="badge">{{ ucfirst($document->sensitivity->value) }}</span>
        <span class="muted">· {{ $document->chunk_count }} passage(s)
            @if ($document->source_filename) · {{ $document->source_filename }} @endif
        </span>
    </p>

    @if ($document->error)
        <div class="alert alert-bad">{{ $document->error }}</div>
    @endif

    <div class="card">
        <pre class="source-text">{{ $document->content }}</pre>
    </div>
@endsection
