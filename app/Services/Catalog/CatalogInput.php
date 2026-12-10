<?php

namespace App\Services\Catalog;

use Generator;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

class CatalogInput
{
    /** @return Generator<int, list<string|null>> */
    public function rows(string $path, bool $xlsx): Generator
    {
        yield from $xlsx ? $this->xlsx($path) : $this->csv($path);
    }

    /** @return Generator<int, list<string|null>> */
    private function csv(string $path): Generator
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'Không thể đọc tệp CSV.']);
        }

        try {
            if (fread($stream, 3) !== "\xEF\xBB\xBF") {
                rewind($stream);
            }

            $start = ftell($stream);
            $header = fgets($stream);
            if ($start === false || $header === false) {
                return;
            }

            $delimiter = substr_count($header, ';') > substr_count($header, ',') ? ';' : ',';
            fseek($stream, $start);
            $separator = preg_quote($delimiter, '/');
            $field = '(?:"(?:[^"]++|"")*+"|[^"'.$separator.'\r\n]*+)';
            $record = '/\A'.$field.'(?:'.$separator.$field.')*(?:\r?\n)?\z/D';

            for ($row = 1; ($start = ftell($stream)) !== false; $row++) {
                $values = fgetcsv($stream, null, $delimiter, '"', '');
                if ($values === false) {
                    return;
                }

                $end = ftell($stream);
                if ($end === false || ($length = $end - $start) <= 0) {
                    break;
                }

                fseek($stream, $start);
                $raw = fread($stream, $length);
                if ($raw === false || ! mb_check_encoding($raw, 'UTF-8') || str_contains($raw, "\0")
                    || preg_match($record, $raw) !== 1) {
                    throw ValidationException::withMessages(["rows.$row.csv" => 'Dữ liệu CSV không hợp lệ hoặc không dùng UTF-8.']);
                }

                yield $row => array_map(fn (?string $cell) => $cell === null ? null : CatalogSheet::unescapeCsvCell($cell), $values);
            }
        } finally {
            fclose($stream);
        }
    }

    /** @return Generator<int, list<string|null>> */
    private function xlsx(string $path): Generator
    {
        $this->checkArchive($path);

        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                // Read only the first worksheet; the template contains a single worksheet.
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $values = [];
                    foreach ($row->getCells() as $cell) {
                        $value = $cell->getValue();
                        if ($cell instanceof FormulaCell || $cell instanceof ErrorCell || is_bool($value) || is_object($value)) {
                            throw ValidationException::withMessages(["rows.$number.xlsx" => 'Chỉ chấp nhận ô văn bản hoặc số, không chấp nhận công thức, ô lỗi hoặc ngày giờ.']);
                        }

                        $values[] = $value === null ? null : (string) $value;
                    }

                    yield $number => $values;
                }

                break;
            }
        } catch (IOException|ReaderException|\ValueError) {
            throw ValidationException::withMessages(['file' => 'Không thể đọc tệp Excel XLSX.']);
        } finally {
            $reader->close();
        }
    }

    private function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['file' => 'Tệp không phải Excel XLSX hợp lệ.']);
        }

        try {
            $size = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);
                $size += $entry['size'] ?? 0;
            }

            if ($zip->numFiles > 256 || $size > 32 * 1024 * 1024 || $zip->locateName('xl/workbook.xml') === false) {
                throw ValidationException::withMessages(['file' => 'Tệp Excel không hợp lệ hoặc vượt giới hạn giải nén.']);
            }
        } finally {
            $zip->close();
        }
    }
}
