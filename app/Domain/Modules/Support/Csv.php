<?php

namespace App\Domain\Modules\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Reads a spreadsheet saved as CSV: UTF-8 or Windows-1252, separated by
 * commas, semicolons or tabs, with the titles in the first row.
 */
final class Csv
{
    /**
     * @param  array<string, list<string>>  $columns  column => names its title may have (lowercase, only letters and digits)
     * @return array{0: array<string, int>, 1: array<int, list<string|null>>} column => index, file line => cells (without the titles)
     *
     * @throws InvalidArgumentException
     */
    public static function read(string $contents, array $columns, int $maxRows): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? '';
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($contents, "\r\n");
        if ($firstLine === false || trim($firstLine) === '') {
            throw new InvalidArgumentException('El archivo está vacío.');
        }

        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d) => substr_count($firstLine, $d))->first();
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new InvalidArgumentException('No se pudo leer el archivo.');
        }
        fwrite($stream, $contents);
        rewind($stream);

        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells !== [null] && implode('', array_map('strval', $cells)) !== '') {
                $rows[$line] = $cells;
            }
        }
        fclose($stream);

        $headerLine = (int) array_key_first($rows);
        $found = [];
        foreach ($rows[$headerLine] as $index => $cell) {
            $key = preg_replace('/[^a-z0-9]/', '', Str::ascii(mb_strtolower((string) $cell))) ?? '';
            foreach ($columns as $column => $names) {
                if (! isset($found[$column]) && in_array($key, $names, true)) {
                    $found[$column] = $index;
                }
            }
        }
        unset($rows[$headerLine]);

        if (count($rows) > $maxRows) {
            throw new InvalidArgumentException('El archivo tiene '.count($rows)." filas y se pueden importar hasta {$maxRows} por vez: dividilo en varios archivos.");
        }

        return [$found, $rows];
    }
}
