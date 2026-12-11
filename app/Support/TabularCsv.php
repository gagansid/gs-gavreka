<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hardened CSV export and import utility for the Core System.
 *
 * - Neutralizes OWASP CSV Formula Injection (`=`, `+`, `-`, `@`, `\t`, `\r`, NUL bytes).
 * - Emits UTF-8 BOM (`\xEF\xBB\xBF`) so Excel opens localized Indonesian/English files cleanly.
 * - Auto-detects comma (`,`) vs semicolon (`;`) delimiters on import.
 * - Isolates uploaded CSV files inside `storage/app/private/imports` (`0700`/`0600`) referenced
 *   strictly by UUID basename to prevent path traversal and public web exposure.
 */
final class TabularCsv
{
    public const DEFAULT_MAX_ROWS = 5000;

    public const DEFAULT_MAX_BYTES = 5242880; // 5 MB

    public const MAX_COLUMNS = 64;

    /**
     * Neutralizes spreadsheet formula injection (OWASP CSV Injection) on arbitrary text cells.
     */
    public static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $text = str_replace("\0", '', (string) $value);
        if ($text === '') {
            return '';
        }

        $trimmedLeading = ltrim($text, " \x0B");
        $first = $trimmedLeading[0] ?? '';

        if (
            in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)
            || in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)
        ) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * Streams an RFC-4180 UTF-8 (with BOM) CSV download response with formula-injection protection.
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<mixed>>|\Closure(): iterable<int, list<mixed>>  $rows
     */
    public static function streamDownload(
        string $filename,
        array $headers,
        iterable|\Closure $rows,
        string $delimiter = ',',
    ): StreamedResponse {
        $safeFilename = self::normalizeFilename($filename);
        $sep = $delimiter === ';' ? ';' : ',';

        return response()->streamDownload(function () use ($headers, $rows, $sep): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM ensures Excel Windows/macOS renders UTF-8 characters properly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(static fn (string $h): string => self::sanitizeCell($h), $headers), $sep);

            $iterable = $rows instanceof \Closure ? $rows() : $rows;
            foreach ($iterable as $row) {
                $sanitized = array_map(static fn (mixed $cell): string => self::sanitizeCell($cell), array_values((array) $row));
                fputcsv($out, $sanitized, $sep);
            }

            fclose($out);
        }, $safeFilename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Parses and validates a local CSV file into normalized associative rows.
     *
     * @return array{
     *   headers: list<string>,
     *   delimiter: string,
     *   rows: list<array{line: int, data: array<string, string>}>
     * }
     */
    public static function parseFile(
        string $filePath,
        int $maxRows = self::DEFAULT_MAX_ROWS,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
    ): array {
        if (! is_file($filePath) || is_link($filePath) || ! is_readable($filePath)) {
            throw ValidationException::withMessages([
                'csv_file' => __('queues.csv.file_unreadable'),
            ]);
        }

        $size = filesize($filePath);
        if ($size === false || $size <= 0) {
            throw ValidationException::withMessages([
                'csv_file' => __('queues.csv.file_empty'),
            ]);
        }

        if ($size > $maxBytes) {
            throw ValidationException::withMessages([
                'csv_file' => __('queues.csv.file_too_large', ['max_mb' => round($maxBytes / 1048576, 1)]),
            ]);
        }

        $sample = (string) file_get_contents($filePath, false, null, 0, 8192);
        if (str_contains($sample, "\0")) {
            throw ValidationException::withMessages([
                'csv_file' => __('queues.csv.binary_rejected'),
            ]);
        }

        $delimiter = self::detectDelimiter($sample);
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'csv_file' => __('queues.csv.file_unreadable'),
            ]);
        }

        try {
            $rawHeaders = null;
            $lineNumber = 0;

            while (($fields = fgetcsv($handle, 0, $delimiter)) !== false) {
                $lineNumber++;
                if ($fields === [null] || self::isBlankRow($fields)) {
                    continue;
                }
                $rawHeaders = $fields;
                break;
            }

            if ($rawHeaders === null) {
                throw ValidationException::withMessages([
                    'csv_file' => __('queues.csv.file_empty'),
                ]);
            }

            if (count($rawHeaders) > self::MAX_COLUMNS) {
                throw ValidationException::withMessages([
                    'csv_file' => __('queues.csv.too_many_columns', ['max' => self::MAX_COLUMNS]),
                ]);
            }

            $headers = [];
            foreach ($rawHeaders as $index => $headerCell) {
                $clean = (string) $headerCell;
                if ($index === 0 && str_starts_with($clean, "\xEF\xBB\xBF")) {
                    $clean = substr($clean, 3);
                }
                $normalized = strtolower((string) preg_replace('/[^a-zA-Z0-9_]+/', '_', trim($clean)));
                $normalized = trim($normalized, '_');
                $headers[] = $normalized !== '' ? $normalized : 'col_'.$index;
            }

            $rows = [];
            $headerCount = count($headers);

            while (($fields = fgetcsv($handle, 0, $delimiter)) !== false) {
                $lineNumber++;
                if ($fields === [null] || self::isBlankRow($fields)) {
                    continue;
                }

                if (count($rows) >= $maxRows) {
                    throw ValidationException::withMessages([
                        'csv_file' => __('queues.csv.too_many_rows', ['max' => $maxRows]),
                    ]);
                }

                $assoc = [];
                for ($i = 0; $i < $headerCount; $i++) {
                    $cell = isset($fields[$i]) ? trim(str_replace("\0", '', (string) $fields[$i])) : '';
                    $assoc[$headers[$i]] = $cell;
                }

                $rows[] = [
                    'line' => $lineNumber,
                    'data' => $assoc,
                ];
            }

            return [
                'headers' => $headers,
                'delimiter' => $delimiter,
                'rows' => $rows,
            ];
        } finally {
            fclose($handle);
        }
    }

    public static function privateImportsDirectory(): string
    {
        $dir = storage_path('app/private/imports');
        if (is_link($dir)) {
            throw new RuntimeException('Private CSV import directory must not be a symlink.');
        }
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        chmod($dir, 0700);

        return $dir;
    }

    /**
     * Copies an uploaded CSV file into isolated 0600 private storage and returns only its UUID basename.
     */
    public static function storePrivateImportUpload(string $sourcePath): string
    {
        if (! is_file($sourcePath) || is_link($sourcePath)) {
            throw new RuntimeException('Invalid CSV upload source file.');
        }

        $dir = self::privateImportsDirectory();
        $basename = strtolower((string) Str::uuid7()).'.csv';
        $target = $dir.DIRECTORY_SEPARATOR.$basename;

        if (! copy($sourcePath, $target)) {
            throw new RuntimeException('Unable to stage CSV file into private import storage.');
        }
        chmod($target, 0600);

        return $basename;
    }

    /**
     * Resolves a staged UUID CSV basename back to its verified path inside private storage.
     */
    public static function resolvePrivateImportPath(string $storedBasename): string
    {
        if (preg_match('/^[0-9a-f-]{36}\.csv$/i', $storedBasename) !== 1) {
            throw new RuntimeException('Rejected invalid CSV storage identifier.');
        }

        $dir = realpath(self::privateImportsDirectory());
        $full = $dir ? realpath($dir.DIRECTORY_SEPARATOR.$storedBasename) : false;

        if (! $dir || ! $full || ! str_starts_with($full, $dir.DIRECTORY_SEPARATOR) || is_link($full)) {
            throw new RuntimeException('Staged CSV import file could not be located.');
        }

        return $full;
    }

    private static function normalizeFilename(string $filename): string
    {
        $clean = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename), '-');
        if ($clean === '') {
            $clean = 'export.csv';
        }
        if (! str_ends_with(strtolower($clean), '.csv')) {
            $clean .= '.csv';
        }

        return $clean;
    }

    private static function detectDelimiter(string $sample): string
    {
        $firstLine = strtok($sample, "\r\n");
        if (! is_string($firstLine) || $firstLine === '') {
            return ',';
        }

        $commas = substr_count($firstLine, ',');
        $semicolons = substr_count($firstLine, ';');

        return $semicolons > $commas ? ';' : ',';
    }

    /**
     * @param  array<int, ?string>  $fields
     */
    private static function isBlankRow(array $fields): bool
    {
        foreach ($fields as $field) {
            if (trim((string) $field) !== '') {
                return false;
            }
        }

        return true;
    }
}
