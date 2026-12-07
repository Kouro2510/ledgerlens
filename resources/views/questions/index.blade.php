@extends('layouts.app')

@section('title', 'Ask')

@section('content')
    <h1>Ask the documents</h1>
    <p class="lead">Answers come only from the indexed documents, with the passages they were taken from.</p>

    @if ($readyDocuments === 0)
        <div class="alert alert-warn">No document is indexed yet. <a href="{{ route('documents.index') }}">Add one</a> first.</div>
    @endif

    <form class="card" method="POST" action="{{ route('questions.store') }}">
        @csrf
        <div class="field">
            <label for="question">Your question</label>
            <textarea id="question" name="question" rows="3" required maxlength="1000"
                      placeholder="How many days of annual leave does a new employee get?">{{ old('question') }}</textarea>
            <div class="hint">Vietnamese or English. {{ $readyDocuments }} document(s) available.</div>
        </div>
        <button class="btn btn-primary" type="submit">Ask</button>
    </form>

    <div class="card">
        <h2>Recent questions</h2>
        @if ($questions->isEmpty())
            <p class="empty">No questions yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Question</th><th>Status</th><th>Asked</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($questions as $question)
                        <tr>
                            <td><a href="{{ route('questions.show', $question) }}">{{ \Illuminate\Support\Str::limit($question->question, 110) }}</a></td>
                            <td>@include('partials.status', ['status' => $question->status])</td>
                            <td class="nowrap muted small">{{ $question->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pagination', ['paginator' => $questions])
        @endif
    </div>
@endsection
