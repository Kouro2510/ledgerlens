@extends('layouts.app')

@section('title', 'Documents')

@section('content')
    <h1>Documents</h1>
    <p class="lead">Policies and procedures that employees can ask questions about. Indexing happens on this server.</p>

    <form class="card" method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data">
        @csrf
        <h2>Add a document</h2>
        <div class="field-row">
            <div class="field">
                <label for="title">Title</label>
                <input id="title" type="text" name="title" value="{{ old('title') }}" required maxlength="255">
            </div>
            <div class="field">
                <label for="sensitivity">Sensitivity</label>
                <select id="sensitivity" name="sensitivity">
                    @foreach (['internal' => 'Internal - stays on this server', 'confidential' => 'Confidential - stays on this server', 'public' => 'Public - may use the external model if one is enabled'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('sensitivity', 'internal') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="field">
            <label for="file">PDF, text or Markdown file</label>
            <input id="file" type="file" name="file" accept=".pdf,.txt,.md">
        </div>
        <div class="or">or paste the text</div>
        <div class="field">
            <label for="text">Document text</label>
            <textarea id="text" name="text" rows="5">{{ old('text') }}</textarea>
        </div>
        <button class="btn btn-primary" type="submit">Add and index</button>
    </form>

    <div class="card">
        @if ($documents->isEmpty())
            <p class="empty">No documents yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Title</th><th>Sensitivity</th><th>Status</th><th class="num">Passages</th><th>Added</th><th></th></tr>
                    </thead>
                    <tbody>
                    @foreach ($documents as $document)
                        <tr>
                            <td>
                                <a href="{{ route('documents.show', $document) }}">{{ $document->title }}</a>
                                @if ($document->error) <div class="small" style="color:var(--bad)">{{ $document->error }}</div> @endif
                            </td>
                            <td><span class="badge">{{ ucfirst($document->sensitivity->value) }}</span></td>
                            <td>@include('partials.status', ['status' => $document->status])</td>
                            <td class="num">{{ $document->chunk_count }}</td>
                            <td class="nowrap muted small">{{ $document->created_at->format('d/m/Y H:i') }}</td>
                            <td class="right">
                                <div class="actions" style="justify-content:flex-end">
                                    @if ($document->status === \App\Models\Document::FAILED)
                                        <form method="POST" action="{{ route('documents.retry', $document) }}">
                                            @csrf
                                            <button class="btn-link" type="submit">Retry</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('documents.destroy', $document) }}"
                                          onsubmit="return confirm('Remove this document from the knowledge base?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn-link" type="submit" style="color:var(--bad)">Remove</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pagination', ['paginator' => $documents])
        @endif
    </div>

    @if ($pending = $documents->firstWhere('status', \App\Models\Document::QUEUED))
        @include('partials.poll', ['url' => route('documents.status', $pending)])
    @endif
@endsection
