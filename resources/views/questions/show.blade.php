@extends('layouts.app')

@section('title', 'Question')

@section('content')
    <p class="small"><a href="{{ route('questions.index') }}">&larr; Ask another question</a></p>

    <h1>{{ $question->question }}</h1>
    <p class="lead">
        @include('partials.status', ['status' => $question->status])
        <span class="muted">· asked {{ $question->created_at->format('d/m/Y H:i') }}</span>
    </p>

    @if ($question->isPending())
        <div class="alert alert-info">
            <span class="spinner"></span>
            Searching the documents and writing an answer on the local model. The page updates by itself.
        </div>
        @include('partials.poll', ['url' => route('questions.status', $question)])
    @elseif ($question->status === \App\Models\Question::FAILED)
        <div class="alert alert-bad"><strong>Could not answer.</strong> {{ $question->error }}</div>
    @else
        <div class="card">
            <h2>Answer</h2>
            <div class="answer">{{ $question->answer }}</div>
        </div>

        @if ($question->sources)
            <div class="card">
                <h2>Sources</h2>
                @foreach ($question->sources as $source)
                    <div class="source">
                        <div>
                            <strong>[{{ $source['n'] }}]</strong>
                            <a href="{{ route('documents.show', $source['document_id']) }}">{{ $source['title'] }}</a>
                            <span class="muted small">· similarity {{ number_format($source['score'], 2) }}</span>
                        </div>
                        <div class="source-excerpt">{{ $source['excerpt'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
@endsection
