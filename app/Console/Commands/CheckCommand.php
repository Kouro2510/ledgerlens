<?php

namespace App\Console\Commands;

use App\Services\Llm\ExternalClient;
use App\Services\Llm\OllamaClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Throwable;

class CheckCommand extends Command
{
    protected $signature = 'ledgerlens:check';

    protected $description = 'Check everything the app depends on: database, model server, models, PDF tool';

    public function handle(OllamaClient $ollama, ExternalClient $external): int
    {
        $ok = true;
        $report = function (string $label, bool $passed, string $detail = '') use (&$ok) {
            $ok = $ok && $passed;
            $this->line(sprintf('  %s  %-22s %s', $passed ? '<info>OK  </info>' : '<error>FAIL</error>', $label, $detail));
        };

        try {
            DB::table('llm_calls')->count();
            $report('Database', true, config('database.default'));
        } catch (Throwable $e) {
            $report('Database', false, 'run "php artisan migrate" - '.$e->getMessage());
        }

        $health = $ollama->health();
        $report('Model server', $health['reachable'], config('llm.ollama.base_url').($health['error'] ? ' - '.$health['error'] : ''));

        foreach (['Chat model' => $ollama->model(), 'Embedding model' => $ollama->embedModel()] as $label => $model) {
            $installed = in_array($model, $health['models'], true) || in_array($model.':latest', $health['models'], true);
            $report($label, $installed, $installed ? $model : "{$model} is missing - run \"ollama pull {$model}\"");
        }

        try {
            $pdf = Process::timeout(10)->run(['pdftotext', '-v'])->successful();
        } catch (Throwable) {
            $pdf = false;
        }
        $report('pdftotext', $pdf, $pdf ? '' : 'install poppler-utils to accept PDF uploads (text uploads still work)');

        $this->line(sprintf('  INFO  %-22s %s', 'External model', $external->isConfigured()
            ? 'enabled for public data without identifiers: '.$external->model()
            : 'disabled - nothing leaves this server'));

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
