<?php

namespace App\Services\Knowledge;

/**
 * Splits a document into overlapping passages, breaking on paragraph boundaries where possible
 * so a rule and its conditions tend to stay in the same chunk.
 */
class Chunker
{
    /** @return string[] */
    public function split(string $text, ?int $size = null, ?int $overlap = null): array
    {
        $size ??= config('llm.rag.chunk_size');
        $overlap ??= config('llm.rag.chunk_overlap');

        $paragraphs = array_values(array_filter(array_map('trim', preg_split("/\n\s*\n/u", $text))));
        $chunks = [];
        $current = '';

        foreach ($paragraphs as $paragraph) {
            // A single oversized paragraph is cut hard; everything else is packed whole.
            foreach ($this->hardSplit($paragraph, $size) as $piece) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 2 > $size) {
                    $chunks[] = $current;
                    $current = $this->tail($current, $overlap);
                }
                $current = $current === '' ? $piece : $current."\n\n".$piece;
            }
        }
        if (trim($current) !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /** @return string[] */
    private function hardSplit(string $paragraph, int $size): array
    {
        return mb_strlen($paragraph) <= $size ? [$paragraph] : mb_str_split($paragraph, $size);
    }

    /** Last $length characters, starting at a word boundary. */
    private function tail(string $text, int $length): string
    {
        if ($length <= 0 || mb_strlen($text) <= $length) {
            return '';
        }
        $tail = mb_substr($text, -$length);
        $space = mb_strpos($tail, ' ');

        return $space === false ? $tail : mb_substr($tail, $space + 1);
    }
}
