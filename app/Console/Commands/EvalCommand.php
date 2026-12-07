<?php

namespace App\Console\Commands;

use App\Services\Invoices\InvoiceExtractor;
use App\Services\Invoices\InvoiceNormalizer;
use Illuminate\Console\Command;
use Throwable;

/**
 * "Does it work?" as a number. Runs the real extraction on invoices whose correct values are known
 * and reports field-level accuracy, so a change of model or prompt can be judged on evidence.
 */
class EvalCommand extends Command
{
    protected $signature = 'ledgerlens:eval {--dir= : Folder with <name>.txt and <name>.json pairs}';

    protected $description = 'Measure invoice extraction accuracy against labelled samples';

    public function handle(InvoiceExtractor $extractor, InvoiceNormalizer $normalizer): int
    {
        $dir = $this->option('dir') ?: database_path('samples/invoices');
        $rows = [];
        $correct = $total = 0;

        foreach (glob($dir.'/*.txt') as $path) {
            $expectedPath = preg_replace('/\.txt$/', '.json', $path);
            if (! is_file($expectedPath)) {
                continue;
            }
            $expected = json_decode(file_get_contents($expectedPath), true);
            $name = basename($path, '.txt');
            $startedAt = microtime(true);

            try {
                $actual = $normalizer->normalize($extractor->extract(file_get_contents($path)));
            } catch (Throwable $e) {
                $this->error("{$name}: {$e->getMessage()}");
                $total += count($expected);
                $rows[] = [$name, '0/'.count($expected), 'extraction failed', '-'];

                continue;
            }
            $actual['line_count'] = count($actual['lines']);

            $wrong = [];
            foreach ($expected as $field => $want) {
                $got = $actual[$field] ?? null;
                $total++;
                if (self::same($want, $got)) {
                    $correct++;
                } else {
                    $wrong[] = "{$field}: got ".json_encode($got, JSON_UNESCAPED_UNICODE);
                }
            }
            $rows[] = [$name, (count($expected) - count($wrong)).'/'.count($expected), implode("\n", $wrong) ?: '-',
                number_format(microtime(true) - $startedAt, 1).' s'];
        }

        if ($total === 0) {
            $this->error("No labelled samples found in {$dir}.");

            return self::FAILURE;
        }

        $this->table(['Sample', 'Fields correct', 'Differences', 'Time'], $rows);
        $this->info(sprintf('Field accuracy: %d/%d (%.1f%%) with %s', $correct, $total, 100 * $correct / $total, config('llm.ollama.chat_model')));

        return $correct === $total ? self::SUCCESS : self::FAILURE;
    }

    private static function same(mixed $want, mixed $got): bool
    {
        if (is_int($want) || is_float($want)) {
            return is_numeric($got) && abs($want - $got) < 0.005;
        }
        $squash = fn ($v) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $v)));

        return $squash($want) === $squash($got);
    }
}
