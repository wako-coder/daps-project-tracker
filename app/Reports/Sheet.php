<?php

namespace App\Reports;

use App\Support\Money;
use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Writes a spreadsheet file (Excel or CSV) one row at a time, so a long
 * report never has to be held in memory.
 *
 * Two rules live here for every report:
 *  - amounts are written as numbers in birr with two decimals, never as text,
 *    so they can be summed in the spreadsheet;
 *  - text that came from a user is made harmless before it is written (see text()).
 */
final class Sheet
{
    public const FORMATS = ['xlsx', 'csv'];

    private Style $bold;

    private Style $money;

    private Style $boldMoney;

    private function __construct(private readonly CsvWriter|XlsxWriter $writer)
    {
        $this->bold = (new Style)->setFontBold();
        $this->money = (new Style)->setFormat('#,##0.00');
        $this->boldMoney = (new Style)->setFontBold()->setFormat('#,##0.00');
    }

    /** Start a file at $path (a local path). $format is "xlsx" or "csv". */
    public static function create(string $path, string $format): self
    {
        $sheet = new self($format === 'csv' ? new CsvWriter : new XlsxWriter);
        $sheet->writer->openToFile($path);

        return $sheet;
    }

    /** Name the current sheet of an Excel file. CSV files have no sheets, so nothing happens there. */
    public function name(string $name): self
    {
        if ($this->writer instanceof XlsxWriter) {
            $this->writer->getCurrentSheet()->setName(self::sheetName($name));
        }

        return $this;
    }

    /** Continue on a new sheet (Excel); in a CSV file, after an empty line. */
    public function sheet(string $name): self
    {
        if ($this->writer instanceof XlsxWriter) {
            $this->writer->addNewSheetAndMakeItCurrent();

            return $this->name($name);
        }

        return $this->row([]);
    }

    /** A row of column titles (already translated, written by us: not user text). */
    public function heading(array $titles): self
    {
        return $this->row($titles, bold: true);
    }

    /**
     * One row. Each value is either a Cell made by money() or number(), or
     * plain text (strings, dates, null), which is always treated as user text.
     *
     * @param  array<int, Cell|CarbonInterface|string|null>  $values
     */
    public function row(array $values, bool $bold = false): self
    {
        $cells = [];

        foreach ($values as $value) {
            if ($value instanceof Cell) {
                if ($bold) {
                    $value->setStyle($value->getStyle()->getFormat() === null ? $this->bold : $this->boldMoney);
                }

                $cells[] = $value;
            } else {
                $text = $value instanceof CarbonInterface ? $value->format('Y-m-d') : self::text($value);
                $cells[] = new Cell\StringCell($text, $bold ? $this->bold : null);
            }
        }

        $this->writer->addRow(new Row($cells));

        return $this;
    }

    /** An amount of money: a number of birr with two decimals. */
    public function money(int $santim): Cell
    {
        // A CSV file has no cell types: "1500.50" unquoted is what a spreadsheet reads as a number.
        if ($this->writer instanceof CsvWriter) {
            return new Cell\StringCell(($santim < 0 ? '-' : '').Money::toInput(abs($santim)), null);
        }

        return new Cell\NumericCell($santim / 100, $this->money);
    }

    /** A whole number (a percentage, a count). */
    public function number(int $number): Cell
    {
        return new Cell\NumericCell($number, null);
    }

    public function close(): void
    {
        $this->writer->close();
    }

    /**
     * Spreadsheets run cells that start with = + - @ (or a tab or carriage
     * return) as formulas. Names, vendors and descriptions come from users,
     * so such a cell gets a leading apostrophe and stays plain text.
     */
    public static function text(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /** Excel allows 31 characters in a sheet name and none of \ / ? * : [ ]. */
    private static function sheetName(string $name): string
    {
        return mb_substr(trim(str_replace(['\\', '/', '?', '*', ':', '[', ']'], ' ', $name)), 0, 31) ?: 'Sheet';
    }
}
