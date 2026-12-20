<?php

namespace App;

use Generator;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Reader;

class ImportFile
{
    public const MIME_TYPES = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

    public static function csvRows(string $path): Generator
    {
        $stream = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
        if ($stream === false) {
            throw ValidationException::withMessages(['csv' => 'File CSV tidak dapat dibaca.']);
        }

        try {
            $line = 0;
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $line++;
                if ($line === 1 && isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
                }
                yield $line => $row;
            }
        } finally {
            fclose($stream);
        }
    }

    public static function excelRows(string $path): Generator
    {
        $reader = new Reader;
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    yield $line => array_map(static fn (mixed $value): string => is_string($value) || is_int($value) || is_float($value) ? (string) $value : '', $row->toArray());
                }

                break;
            }
        } catch (IOException|ReaderException) {
            throw ValidationException::withMessages(['csv' => 'File Excel tidak dapat dibaca.']);
        } finally {
            $reader->close();
        }
    }
}
