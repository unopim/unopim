<?php

namespace Webkul\SmartImport\Steps;

use Webkul\SmartImport\Contracts\RowStep;

/**
 * Adds a column for every "Label: value" pair in a text or HTML list, named "column › label" unless named otherwise.
 * Given separators, it reads packed cells such as "color=Red,size=M" or "Shape~Robusto~~False|Ring~50~~False" instead.
 */
class ExtractPairsStep implements RowStep
{
    /**
     * Validation rules for the options this step accepts.
     */
    public function rules(): array
    {
        return [
            'column'   => ['required', 'string'],
            'labels'   => ['required', 'list'],
            'labels.*' => ['string'],
            'items'    => ['sometimes', 'filled', 'string', 'max:5'],
            'between'  => ['sometimes', 'filled', 'string', 'max:5'],
            'names'    => ['sometimes', 'array'],
            'names.*'  => ['string'],
        ];
    }

    /**
     * Reshape a stream of source rows.
     */
    public function apply(iterable $rows, array $options): iterable
    {
        foreach ($rows as $row) {
            $text = (string) ($row->values[$options['column']] ?? '');
            $pairs = isset($options['items'], $options['between']) ? $this->packed($text, $options['items'], $options['between']) : $this->pairs($text);

            $values = $row->values;

            foreach ($options['labels'] as $label) {
                $values[$options['names'][$label] ?? $options['column'].' › '.$label] = $pairs[mb_strtolower($label)] ?? null;
            }

            yield $row->withValues($values);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function pairs(string $text): array
    {
        $lines = explode("\n", preg_replace('/<\/(?:li|p|div|tr)>|<br\s*\/?>/i', "\n", $text));
        $pairs = [];

        foreach ($lines as $line) {
            [$label, $value] = array_pad(explode(':', html_entity_decode(strip_tags($line)), 2), 2, '');

            if (trim($label) !== '' && trim($value) !== '') {
                $pairs[mb_strtolower(trim($label))] ??= trim($value);
            }
        }

        return $pairs;
    }

    /**
     * Pairs of a packed cell; a pair's value ends at the next separator, so trailing flags are left out.
     *
     * @return array<string, string>
     */
    protected function packed(string $text, string $items, string $between): array
    {
        $pairs = [];

        foreach (explode($items, $text) as $item) {
            $parts = explode($between, $item);

            if (count($parts) > 1 && trim($parts[0]) !== '') {
                $pairs[mb_strtolower(trim($parts[0]))] ??= trim($parts[1]);
            }
        }

        return $pairs;
    }
}
