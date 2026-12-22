<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Logs\LogFiles;
use App\Support\Redactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * admin → Sistem → Log Sistem: the files in storage/logs, newest entry first.
 * Owner only. Credentials are masked when written (RedactSecrets tap) and
 * again when shown.
 */
class LogController extends Controller
{
    /** Only the tail of a large file is read; older entries stay in the download. */
    private const TAIL_BYTES = 2 * 1024 * 1024;

    private const PER_PAGE = 100;

    public const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    public function index(Request $request): View
    {
        $files = $this->files();
        $file = $this->pick($request->query('file'), $files);
        $level = in_array($request->query('level'), self::LEVELS, true) ? $request->query('level') : null;
        $q = trim((string) $request->query('q'));

        $entries = $file ? $this->entries($files[$file]) : [];
        $entries = array_values(array_filter($entries, fn ($e) => (! $level || $e['level'] === $level)
            && ($q === '' || stripos($e['message'].$e['detail'], $q) !== false)));

        $page = max(1, (int) $request->query('page', 1));

        return view('admin.logs.index', [
            'files' => array_map(fn ($path) => ['size' => self::bytes(filesize($path)), 'modified' => filemtime($path)], $files),
            'file' => $file,
            'level' => $level,
            'q' => $q,
            'total' => count($entries),
            'entries' => array_slice($entries, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'page' => $page,
            'pages' => max(1, (int) ceil(count($entries) / self::PER_PAGE)),
            'truncated' => $file && filesize($files[$file]) > self::TAIL_BYTES,
        ]);
    }

    public function download(Request $request): BinaryFileResponse
    {
        $files = $this->files();
        $file = $this->pick($request->query('file'), $files) ?? abort(404);

        return response()->download($files[$file], $file, ['Content-Type' => 'text/plain']);
    }

    public function clear(Request $request): RedirectResponse
    {
        $files = $this->files();
        if ($request->boolean('all')) {
            array_map(LogFiles::clear(...), $files);

            return redirect()->route('admin.logs.index')->with('ok', 'Semua file log dikosongkan.');
        }
        $file = $this->pick($request->input('file'), $files) ?? abort(404);
        LogFiles::clear($files[$file]);

        return redirect()->route('admin.logs.index', ['file' => $file])->with('ok', "{$file} dikosongkan.");
    }

    private static function bytes(int $n): string
    {
        return $n >= 1048576 ? round($n / 1048576, 1).' MB' : ($n >= 1024 ? round($n / 1024).' KB' : $n.' B');
    }

    private function files(): array
    {
        return LogFiles::all();
    }

    /** A name from the list only: never a path from the request. */
    private function pick(mixed $name, array $files): ?string
    {
        if (is_string($name) && isset($files[$name])) {
            return $name;
        }

        return array_key_first($files);
    }

    /** @return list<array{time: string, level: string, message: string, detail: string}> newest first */
    private function entries(string $path): array
    {
        $size = filesize($path);
        $handle = fopen($path, 'rb');
        if (! $handle) {
            return [];
        }
        if ($size > self::TAIL_BYTES) {
            fseek($handle, $size - self::TAIL_BYTES);
        }
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        // Each entry starts with "[2026-12-18 12:50:31] production.ERROR: ".
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[T ][\d:.+\-]+\] [\w-]+\.[A-Z]+:)/m', $text);
        $entries = [];
        foreach ($parts as $part) {
            if (! preg_match('/^\[([^\]]+)\] [\w-]+\.([A-Z]+): (.*)$/s', $part, $m)) {
                continue; // the cut-off start of the tail
            }
            $body = Redactor::text(rtrim($m[3])) ?? '';
            $firstLine = strtok($body, "\n");
            // "message {json context}": show the context one field per line.
            // The context JSON may span lines (multi-line values); a stack trace may follow it.
            if (preg_match('/^(.*?) (\{.*\})(?: \[\])?(\s*(?:\n\[stacktrace\]|\n#\d|$).*)$/s', $body, $parts2)
                // Monolog writes line breaks inside values as they are: escape them to decode.
                && is_array($context = json_decode(str_replace(["\r", "\n", "\t"], ['\r', '\n', '\t'], $parts2[2]), true))) {
                // Multi-line text (a raw request/response) is shown as is.
                $lines = [];
                foreach ($context as $key => $value) {
                    $lines[] = is_string($value) && str_contains($value, "\n")
                        ? "{$key}:\n".rtrim($value)
                        : "{$key}: ".json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
                $body = $parts2[1]."\n\n".implode("\n\n", $lines).rtrim($parts2[3]);
            }
            $entries[] = [
                'time' => $m[1],
                'level' => strtolower($m[2]),
                'message' => mb_strimwidth(preg_replace('/ \{.*$/s', '', $firstLine) ?: $firstLine, 0, 300, '…'),
                'detail' => $body,
            ];
        }

        return array_reverse($entries);
    }
}
