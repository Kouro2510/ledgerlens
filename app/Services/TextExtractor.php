<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Gets plain text out of an uploaded file. PDFs need a text layer (pdftotext from poppler-utils);
 * scanned images would need OCR, which is intentionally out of scope for this prototype.
 */
class TextExtractor
{
    public function fromUpload(UploadedFile $file): string
    {
        $text = strtolower($file->getClientOriginalExtension()) === 'pdf'
            ? $this->fromPdf($file->getRealPath())
            : (string) file_get_contents($file->getRealPath());

        return $this->clean($text);
    }

    public function clean(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1258, ISO-8859-1');
        }
        $text = str_replace(["\r\n", "\r", "\f"], "\n", $text);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private function fromPdf(string $path): string
    {
        $result = Process::timeout(30)->run(['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-']);
        if ($result->failed()) {
            throw new RuntimeException('Could not read the PDF: '.trim($result->errorOutput()));
        }
        if (trim($result->output()) === '') {
            throw new RuntimeException('This PDF has no text layer (it is probably a scan). OCR is not supported yet.');
        }

        return $result->output();
    }
}
