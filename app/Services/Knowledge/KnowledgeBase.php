<?php

namespace App\Services\Knowledge;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\Llm\LlmGateway;
use Illuminate\Support\Facades\DB;

class KnowledgeBase
{
    public const FEATURE = 'knowledge_base';

    private const EMBED_BATCH = 16;

    public function __construct(
        private readonly LlmGateway $llm,
        private readonly Chunker $chunker,
    ) {}

    public function index(Document $document): void
    {
        $chunks = $this->chunker->split($document->content);

        $rows = [];
        foreach (array_chunk($chunks, self::EMBED_BATCH) as $batch) {
            // The title is embedded with each passage so "leave policy" matches a chunk that only says "12 days".
            $vectors = $this->llm->embed(self::FEATURE, array_map(fn ($c) => $document->title."\n".$c, $batch));
            foreach ($batch as $i => $content) {
                $rows[] = [
                    'document_id' => $document->id,
                    'position' => count($rows) + 1,
                    'content' => $content,
                    'embedding' => json_encode(array_map(fn ($v) => round($v, 6), $vectors[$i])),
                ];
            }
        }

        DB::transaction(function () use ($document, $rows) {
            $document->chunks()->delete();
            DocumentChunk::insert($rows);
            $document->update(['status' => Document::READY, 'chunk_count' => count($rows), 'error' => null]);
        });
    }

    /**
     * Brute-force cosine similarity in PHP. Fine for a company handbook (thousands of chunks);
     * the upgrade path when it stops being fine is pgvector, with no change to callers.
     *
     * @return array<int, array{chunk: DocumentChunk, score: float}> best first
     */
    public function search(string $query, ?int $limit = null): array
    {
        $limit ??= config('llm.rag.top_k');
        [$queryVector] = $this->llm->embed(self::FEATURE, [$query]);

        $scored = [];
        DocumentChunk::query()
            ->whereHas('document', fn ($q) => $q->where('status', Document::READY))
            ->select(['id', 'embedding'])
            ->chunkById(500, function ($chunks) use (&$scored, $queryVector) {
                foreach ($chunks as $chunk) {
                    $scored[$chunk->id] = self::cosine($queryVector, $chunk->embedding);
                }
            });

        arsort($scored);
        $top = array_slice($scored, 0, $limit, true);
        $chunks = DocumentChunk::with('document')->findMany(array_keys($top))->keyBy('id');

        $results = [];
        foreach ($top as $id => $score) {
            $results[] = ['chunk' => $chunks[$id], 'score' => $score];
        }

        return $results;
    }

    public static function cosine(array $a, array $b): float
    {
        $dot = $normA = $normB = 0.0;
        foreach ($a as $i => $value) {
            $other = $b[$i] ?? 0.0;
            $dot += $value * $other;
            $normA += $value * $value;
            $normB += $other * $other;
        }

        return $normA > 0 && $normB > 0 ? $dot / (sqrt($normA) * sqrt($normB)) : 0.0;
    }
}
