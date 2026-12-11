<?php

namespace Webkul\SmartImport\Readers;

use Webkul\SmartImport\Exceptions\UnreadableFileException;

trait NormalisesCells
{
    protected ?int $cellBytes = null;

    /**
     * Turn a spreadsheet value into text, flagging values that cannot be trusted.
     *
     * Excel keeps 15 significant digits, so a longer number has already lost digits.
     *
     * @return array{0: string|null, 1: string|null} The text and a problem code
     *
     * @throws UnreadableFileException
     */
    protected function normaliseValue(mixed $value, bool $isError = false, bool $isFormula = false): array
    {
        $this->cellBytes ??= (int) config('smart_import.limits.record_kilobytes') * 1024;

        throw_if(is_string($value) && strlen($value) > $this->cellBytes, UnreadableFileException::rowTooLong());

        if ($isError || (is_string($value) && preg_match('/^#(N\/A|REF!|VALUE!|DIV\/0!|NAME\?|NUM!|NULL!)$/', $value))) {
            return [null, 'cell_error'];
        }

        if ($value === null || $value === '') {
            return [null, $isFormula ? 'formula_without_value' : null];
        }

        return match (true) {
            is_bool($value)                      => [$value ? 'true' : 'false', null],
            $value instanceof \DateTimeInterface => [$value->format($value->format('His') === '000000' ? 'Y-m-d' : 'Y-m-d H:i:s'), null],
            $value instanceof \DateInterval      => [$value->format('%H:%I:%S'), null],
            is_int($value), is_float($value)     => $this->normaliseNumber($value),
            default                              => [(string) $value, null],
        };
    }

    /**
     * A number as its format shows it: percentages as the percent figure, zero-padded formats padded to their zeros.
     *
     * @param  string  $rule  A rule from CellFormats::rule()
     * @param  string|null  $text  The number as already normalised
     */
    protected function applyFormat(int|float $value, string $rule, ?string $text): ?string
    {
        if ($rule === CellFormats::PERCENT) {
            return $this->normaliseNumber(round($value * 100, 8))[0];
        }

        return str_pad((string) $text, min(strlen($rule), CellFormats::MAX_ZEROS), '0', STR_PAD_LEFT);
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    protected function normaliseNumber(int|float $value): array
    {
        $isWhole = floor($value) === (float) $value;

        $text = $isWhole ? number_format((float) $value, 0, '.', '') : rtrim(rtrim(sprintf('%.15G', $value), '0'), '.');

        if (! $isWhole && str_contains($text, 'E')) {
            $text = rtrim(number_format((float) $value, 15, '.', ''), '0');
        }

        return [$text, $isWhole && abs($value) >= 1e15 ? 'lost_digits' : null];
    }
}
