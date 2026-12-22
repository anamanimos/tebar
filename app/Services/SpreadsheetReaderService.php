<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class SpreadsheetReaderService
{
    /**
     * Parse an uploaded .xlsx or .csv/.txt file into rows of strings.
     *
     * @return array{
     *   columns_count: int,
     *   raw_rows: array<int, array<int, string>>,
     *   total_rows: int
     * }
     */
    public function parseFile(string $path, string $extension): array
    {
        $ext = strtolower(trim($extension));

        $rawRows = match ($ext) {
            'xlsx' => $this->parseXlsx($path),
            'csv' => $this->parseCsv($path),
            'txt' => $this->parseTxt($path),
            default => throw new RuntimeException('Format file harus .xlsx, .csv, atau .txt.'),
        };

        // Filter out completely blank rows
        $filtered = [];
        $maxCols = 0;
        foreach ($rawRows as $row) {
            $trimmed = array_map(fn ($v) => trim((string) $v), $row);
            $hasContent = false;
            foreach ($trimmed as $cell) {
                if ($cell !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if (! $hasContent) {
                continue;
            }
            $maxCols = max($maxCols, count($trimmed));
            $filtered[] = $trimmed;
        }

        // Pad every row to uniform column width
        $normalized = array_map(function (array $row) use ($maxCols) {
            return array_pad($row, $maxCols, '');
        }, $filtered);

        return [
            'columns_count' => $maxCols,
            'raw_rows' => $normalized,
            'total_rows' => count($normalized),
        ];
    }

    /**
     * Parse plain .txt file line by line (ideal for single-column keyword lists without splitting commas).
     *
     * @return array<int, array<int, string>>
     */
    private function parseTxt(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Gagal membaca file TXT.');
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];

        $rows = [];
        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed !== '') {
                $rows[] = [$trimmed];
            }
        }

        return $rows;
    }

    /**
     * Parse CSV with delimiter auto-detection (comma, semicolon, or tab).
     *
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Gagal membaca file CSV.');
        }

        // Strip UTF-8 BOM if present
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $sample = '';
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $sample = $line;
                break;
            }
        }

        $delimiter = ',';
        $counts = [
            ';' => substr_count($sample, ';'),
            ',' => substr_count($sample, ','),
            "\t" => substr_count($sample, "\t"),
        ];
        arsort($counts);
        $top = array_key_first($counts);
        if ($top !== null && $counts[$top] > 0) {
            $delimiter = $top;
        }

        $rows = [];
        $handle = fopen('php://memory', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Gagal membuka stream CSV.');
        }
        fwrite($handle, $content);
        rewind($handle);

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $rows[] = array_map(fn ($v) => (string) ($v ?? ''), $row);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Parse the first worksheet of an .xlsx archive using PHP's built-in ZipArchive + SimpleXML.
     *
     * @return array<int, array<int, string>>
     */
    private function parseXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia untuk membaca .xlsx.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File .xlsx tidak valid atau rusak.');
        }

        try {
            $sharedStrings = [];
            $sharedXmlRaw = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXmlRaw !== false) {
                $sst = @simplexml_load_string($sharedXmlRaw);
                if ($sst !== false && isset($sst->si)) {
                    foreach ($sst->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } elseif (isset($si->r)) {
                            $buf = '';
                            foreach ($si->r as $run) {
                                $buf .= (string) ($run->t ?? '');
                            }
                            $sharedStrings[] = $buf;
                        } else {
                            $sharedStrings[] = '';
                        }
                    }
                }
            }

            $sheetXmlRaw = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXmlRaw === false) {
                // Fallback: locate the first worksheet XML inside xl/worksheets/
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                        $sheetXmlRaw = $zip->getFromIndex($i);
                        break;
                    }
                }
            }

            if ($sheetXmlRaw === false) {
                throw new RuntimeException('Worksheet tidak ditemukan di dalam file .xlsx.');
            }

            $sheet = @simplexml_load_string($sheetXmlRaw);
            if ($sheet === false) {
                throw new RuntimeException('XML worksheet pada .xlsx gagal dibaca.');
            }

            $rows = [];
            if (! isset($sheet->sheetData->row)) {
                return $rows;
            }

            foreach ($sheet->sheetData->row as $xmlRow) {
                $rowArr = [];
                $colCursor = 0;

                foreach ($xmlRow->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    if ($ref !== '' && preg_match('/^([A-Z]+)\d+$/i', $ref, $m)) {
                        $colIdx = $this->columnLettersToIndex(strtoupper($m[1]));
                    } else {
                        $colIdx = $colCursor;
                    }

                    while ($colCursor < $colIdx) {
                        $rowArr[] = '';
                        $colCursor++;
                    }

                    $type = (string) ($cell['t'] ?? '');
                    $val = '';
                    if ($type === 's') {
                        $idx = (int) ((string) ($cell->v ?? 0));
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $val = (string) ($cell->is->t ?? '');
                    } elseif ($type === 'b') {
                        $val = ((string) ($cell->v ?? '0')) === '1' ? 'TRUE' : 'FALSE';
                    } else {
                        $val = (string) ($cell->v ?? '');
                    }

                    $rowArr[$colIdx] = $val;
                    $colCursor = $colIdx + 1;
                }

                $rows[] = $rowArr;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }
}
