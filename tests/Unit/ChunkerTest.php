<?php

namespace Tests\Unit;

use App\Services\Knowledge\Chunker;
use App\Services\Knowledge\KnowledgeBase;
use PHPUnit\Framework\TestCase;

class ChunkerTest extends TestCase
{
    public function test_short_text_is_one_chunk(): void
    {
        $this->assertSame(['One paragraph.'], (new Chunker)->split("One paragraph.\n", 900, 150));
        $this->assertSame([], (new Chunker)->split("  \n\n ", 900, 150));
    }

    public function test_paragraphs_are_packed_whole_and_chunks_overlap(): void
    {
        $paragraphs = [];
        foreach (range(1, 6) as $n) {
            $paragraphs[] = "Paragraph {$n}: ".str_repeat("word{$n} ", 20);
        }
        $chunks = (new Chunker)->split(implode("\n\n", $paragraphs), 400, 60);

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(400 + 60, mb_strlen($chunk));
        }
        // Nothing is lost: every paragraph heading is in some chunk.
        foreach (range(1, 6) as $n) {
            $this->assertStringContainsString("Paragraph {$n}:", implode("\n", $chunks));
        }
        // The second chunk starts with the tail of the first.
        $this->assertStringContainsString('word', strtok($chunks[1], "\n"));
    }

    public function test_an_oversized_paragraph_is_cut(): void
    {
        $chunks = (new Chunker)->split(str_repeat('x', 1000), 300, 0);

        $this->assertSame([300, 300, 300, 100], array_map('mb_strlen', $chunks));
    }

    public function test_cosine_similarity(): void
    {
        $this->assertEqualsWithDelta(1.0, KnowledgeBase::cosine([1, 2, 3], [2, 4, 6]), 1e-9);
        $this->assertEqualsWithDelta(0.0, KnowledgeBase::cosine([1, 0], [0, 1]), 1e-9);
        $this->assertSame(0.0, KnowledgeBase::cosine([0, 0], [1, 1]));
    }
}
