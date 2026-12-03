<?php
declare(strict_types=1);

namespace App\Services;

final class Csv
{
    /**
     * Read a CSV file into [headers, rows]. Handles BOM, ; or tab delimiters, and non-UTF-8 files.
     * Headers are lower-cased with spaces turned into underscores.
     * @return array{0:string[], 1:array<int,array<string,string>>}
     */
    public static function read(string $path, int $maxRows = 50000): array
    {
        $h = fopen($path, 'rb');
        if (!$h) {
            return [[], []];
        }
        $first = (string) fgets($h);
        rewind($h);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = ',';
        $best = 0;
        foreach ([',', ';', "\t"] as $d) {
            $n = substr_count($first, $d);
            if ($n > $best) {
                $best = $n;
                $delim = $d;
            }
        }

        $headers = null;
        $rows = [];
        while (($line = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }
            $line = array_map(static fn($c) => self::utf8((string) $c), $line);
            if ($headers === null) {
                $line[0] = preg_replace('/^\xEF\xBB\xBF/', '', $line[0]);
                $headers = array_map(static fn($c) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($c)), '_'), $line);
                continue;
            }
            if (count($rows) >= $maxRows) {
                break;
            }
            $row = [];
            foreach ($headers as $i => $name) {
                if ($name !== '') {
                    $row[$name] = trim($line[$i] ?? '');
                }
            }
            $rows[] = $row;
        }
        fclose($h);
        return [$headers ?? [], $rows];
    }

    private static function utf8(string $s): string
    {
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        return (string) mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    /** Escape a cell so spreadsheet apps don't run it as a formula (CSV injection). */
    public static function safeCell(string $v): string
    {
        // Plain numbers and phone numbers such as +234 801 234 5678 are harmless, so leave them alone.
        if (preg_match('/^[+\-]?\d[\d\s().\-]*$/', $v)) {
            return $v;
        }
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }
}
