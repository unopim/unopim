<?php

namespace Webkul\SmartImport\Readers;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Exceptions\UnreadableFileException;

class XlsxReader implements TableReader
{
    use NormalisesCells;

    protected string $path = '';

    public function __construct(
        protected WorkbookGuard $guard,
        protected CellFormats $formats,
    ) {}

    public static function supports(string $extension): bool
    {
        return $extension === 'xlsx';
    }

    public function open(string $path): static
    {
        throw_unless(is_file($path) && $this->guard->isSafe($path), UnreadableFileException::corrupt());

        $this->path = $path;

        return $this;
    }

    public function sheets(): array
    {
        $names = [];

        foreach ($this->visibleSheets() as $sheet) {
            $names[] = $sheet->getName();
        }

        return $names;
    }

    /**
     * Values of vertically merged cells repeat on every row they cover.
     */
    public function rows(string $sheet): iterable
    {
        foreach ($this->visibleSheets() as $candidate) {
            if ($candidate->getName() !== $sheet) {
                continue;
            }

            $merges = $this->verticalMerges($candidate->getMergeCells());
            $formats = $this->formats->rows($this->path, $sheet);
            $number = 0;

            foreach ($candidate->getRowIterator() as $row) {
                $number++;

                [$cells, $problems, $numbers] = $this->normaliseRow(array_values($row->getCells()), $merges, $number, $this->formatsOf($formats, $number));

                $raw = new RawRow($number, $cells, $problems, $numbers);

                if ($raw->filledCount() > 0) {
                    yield $raw;
                }
            }

            return;
        }
    }

    /**
     * @param  \Generator<int, array<int, string>>  $formats
     * @return array<int, string>
     */
    protected function formatsOf(\Generator $formats, int $number): array
    {
        while ($formats->valid() && $formats->key() < $number) {
            $formats->next();
        }

        return $formats->valid() && $formats->key() === $number ? $formats->current() : [];
    }

    /**
     * @return iterable<Sheet>
     */
    protected function visibleSheets(): iterable
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $options->SHOULD_LOAD_MERGE_CELLS = true;

        $reader = new Reader($options);

        try {
            $reader->open($this->path);

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->isVisible()) {
                    yield $sheet;
                }
            }
        } catch (OpenSpoutException) {
            throw UnreadableFileException::corrupt();
        } finally {
            $reader->close();
        }
    }

    /**
     * Index merged ranges spanning several rows by their first row and column.
     *
     * @param  list<string>  $ranges
     * @return list<array{column: int, from: int, to: int, value: string|null}>
     */
    protected function verticalMerges(array $ranges): array
    {
        $merges = [];

        foreach ($ranges as $range) {
            [[$column, $from], [, $to]] = Coordinate::rangeBoundaries($range);

            if ($to > $from) {
                $merges[] = ['column' => (int) $column - 1, 'from' => (int) $from, 'to' => (int) $to, 'value' => null];
            }
        }

        return $merges;
    }

    /**
     * @param  list<Cell>  $cells
     * @param  list<array{column: int, from: int, to: int, value: string|null}>  $merges
     * @param  array<int, string>  $formats
     * @return array{0: list<string|null>, 1: array<int, string>, 2: list<int>}
     */
    protected function normaliseRow(array $cells, array &$merges, int $number, array $formats): array
    {
        $values = [];
        $problems = [];
        $numbers = [];

        foreach ($cells as $index => $cell) {
            $value = match (true) {
                $cell instanceof ErrorCell   => null,
                $cell instanceof FormulaCell => $cell->getComputedValue(),
                default                      => $cell->getValue(),
            };

            [$values[$index], $problem] = $this->normaliseValue(
                $value,
                $cell instanceof ErrorCell,
                $cell instanceof FormulaCell,
            );

            if ((is_int($value) || is_float($value)) && ! isset($formats[$index])) {
                $numbers[] = $index;
            }

            if (isset($formats[$index]) && (is_int($value) || is_float($value))) {
                $values[$index] = $formats[$index] === CellFormats::PERCENT
                    ? $this->normaliseNumber(round($value * 100, 8))[0]
                    : str_pad((string) $values[$index], strlen($formats[$index]), '0', STR_PAD_LEFT);
            }

            if ($problem !== null) {
                $problems[$index] = $problem;
            }
        }

        foreach ($merges as $key => $merge) {
            if ($number === $merge['from']) {
                $merges[$key]['value'] = $values[$merge['column']] ?? null;
            } elseif ($number > $merge['from'] && $number <= $merge['to']) {
                $values = array_pad($values, $merge['column'] + 1, null);
                $values[$merge['column']] = $merge['value'];
            }
        }

        return [$values, $problems, $numbers];
    }
}
