<?php

namespace App\Http\Controllers;

use App\Jobs\IndexDocument;
use App\Models\Document;
use App\Services\Llm\Sensitivity;
use App\Services\TextExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class DocumentController extends Controller
{
    public function index(): View
    {
        return view('documents.index', [
            // The content column can be large; the list does not need it.
            'documents' => Document::query()
                ->select(['id', 'title', 'source_filename', 'sensitivity', 'status', 'chunk_count', 'error', 'created_at'])
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function store(Request $request, TextExtractor $extractor): RedirectResponse
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'sensitivity' => ['required', Rule::enum(Sensitivity::class)],
            'file' => ['nullable', 'file', 'max:10240', 'extensions:pdf,txt,md'],
            'text' => ['nullable', 'string', 'max:500000'],
        ]);

        try {
            $content = $request->hasFile('file')
                ? $extractor->fromUpload($request->file('file'))
                : $extractor->clean((string) $request->input('text'));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        if (mb_strlen($content) < 30) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, text or Markdown file, or paste the document text.']);
        }

        $document = Document::create([
            'user_id' => $request->user()->id,
            'title' => $input['title'],
            'source_filename' => $request->file('file')?->getClientOriginalName(),
            'sensitivity' => $input['sensitivity'],
            'content' => $content,
            'status' => Document::QUEUED,
        ]);
        IndexDocument::dispatch($document->id);

        return redirect()->route('documents.index')->with('status', "\"{$document->title}\" is being indexed.");
    }

    public function show(Document $document): View
    {
        return view('documents.show', ['document' => $document]);
    }

    public function status(Document $document): JsonResponse
    {
        return response()->json(['status' => $document->status, 'pending' => $document->status === Document::QUEUED]);
    }

    public function retry(Document $document): RedirectResponse
    {
        abort_unless($document->status === Document::FAILED, 409, 'Only failed documents can be retried.');

        $document->update(['status' => Document::QUEUED, 'error' => null]);
        IndexDocument::dispatch($document->id);

        return redirect()->route('documents.index');
    }

    public function destroy(Document $document): RedirectResponse
    {
        $document->delete(); // chunks go with it (ON DELETE CASCADE), so it stops being quoted in answers immediately

        return redirect()->route('documents.index')->with('status', "\"{$document->title}\" was removed from the knowledge base.");
    }
}
