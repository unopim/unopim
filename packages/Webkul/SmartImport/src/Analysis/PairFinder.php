<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\SmartImport\Recipe\SourceRow;

/**
 * Finds values a file keeps in pairs or spreads over numbered columns, so each can be mapped as a column of its own:
 * a name column beside a value column ("Option1 Name", "Option1 Value"), cells packed as "color=Red,size=M",
 * or category levels in columns of their own.
 */
class PairFinder
{
    /**
     * Most names one pair may give, so free text never turns into hundreds of columns.
     */
    protected const int NAMES = 40;

    /**
     * Most pairs read from one cell; a cell holding more is text, not packed values.
     */
    protected const int PARTS = 80;

    /**
     * Filled cells of a column read to judge whether it is packed.
     */
    protected const int SAMPLE = 300;

    /**
     * Share of the sampled cells that must be packed alike.
     */
    protected const float SHARE = 0.9;

    /**
     * Separators between pairs and inside a pair, tried in order.
     */
    protected const array PACKED = [['|', '~'], ['|', '='], ['|', ':'], [',', '='], [';', '='], [';', ':']];

    /**
     * A cell that already holds a whole category path rather than one level of it.
     */
    protected const string PATH = '/\s(?:>|@|\/|»|›)\s/u';

    /**
     * Steps that add a column for every pair found.
     *
     * @param  list<string>  $columns
     * @param  iterable<SourceRow>  $rows
     * @return list<array<string, mixed>>
     */
    public function find(array $columns, iterable $rows): array
    {
        $pairs = $this->namedColumns($columns);
        $paired = array_merge(...array_map(array_values(...), $pairs ?: [[]]));
        $free = array_values(array_diff($columns, $paired));

        $names = array_fill_keys(array_keys($pairs), []);
        $sampled = array_fill_keys($free, 0);
        $hits = array_fill_keys($free, array_fill_keys(array_keys(self::PACKED), 0));
        $labels = array_fill_keys($free, array_fill_keys(array_keys(self::PACKED), []));
        $paths = array_fill_keys($free, 0);

        foreach ($rows as $row) {
            foreach ($pairs as $index => $pair) {
                $name = trim((string) ($row->values[$pair['name']] ?? ''));

                if ($name !== '' && count($names[$index]) <= self::NAMES) {
                    $names[$index][mb_strtolower($name)] ??= $name;
                }
            }

            foreach ($free as $column) {
                $value = trim((string) ($row->values[$column] ?? ''));

                if ($value === '' || $sampled[$column] >= self::SAMPLE) {
                    continue;
                }

                $sampled[$column]++;

                if (preg_match(self::PATH, $value) === 1) {
                    $paths[$column]++;
                }

                foreach (self::PACKED as $candidate => [$items, $between]) {
                    $found = $this->packedLabels($value, $items, $between);

                    if ($found !== null) {
                        $hits[$column][$candidate]++;
                        $labels[$column][$candidate] += $found;
                    }
                }
            }
        }

        $taken = array_fill_keys(array_map(mb_strtolower(...), $columns), true);
        $steps = [];

        $named = array_filter(array_keys($pairs), fn (int $index): bool => $names[$index] !== [] && count($names[$index]) <= self::NAMES);

        if ($named !== []) {
            $outputs = [];

            foreach ($named as $index) {
                foreach ($names[$index] as $key => $name) {
                    $outputs[$key] ??= $this->output($pairs[$index]['value'], $name, $taken);
                }
            }

            $steps[] = ['name' => 'named_pairs', 'pairs' => array_values(array_intersect_key($pairs, array_flip($named))), 'names' => $outputs];
        }

        foreach ($free as $column) {
            $candidate = $this->bestCandidate($hits[$column], $labels[$column], $sampled[$column]);
            $found = $candidate === null ? [] : $labels[$column][$candidate];

            if ($found === [] || count($found) > self::NAMES) {
                continue;
            }

            [$items, $between] = self::PACKED[$candidate];
            $names = [];

            foreach ($found as $label) {
                $names[$label] = $this->output($column, $label, $taken);
            }

            $steps[] = ['name' => 'extract_pairs', 'column' => $column, 'labels' => array_values($found), 'items' => $items, 'between' => $between, 'names' => $names];
        }

        $whole = array_keys(array_filter($paths, fn (int $count, int|string $column): bool => $count > 0 && $count >= $sampled[$column] * self::SHARE, ARRAY_FILTER_USE_BOTH));

        return [...$this->levels(array_values(array_diff($columns, $whole)), $taken), ...$steps];
    }

    /**
     * Numbered columns of a category tree, such as "Category Level 1" to "Category Level 3", joined into one path.
     * Columns whose cells already hold whole paths are alternatives, not levels, and are left out by the caller.
     *
     * @param  list<string>  $columns
     * @param  array<string, true>  $taken
     * @return list<array<string, mixed>>
     */
    protected function levels(array $columns, array &$taken): array
    {
        $groups = [];

        foreach ($columns as $column) {
            if (preg_match('/^(.*?\bcateg\w*)(?:[\s_-]*level)?[\s_#-]*(\d{1,2})$/iu', trim($column), $match) === 1) {
                $groups[mb_strtolower(trim($match[1]))][(int) $match[2]] = ['base' => trim($match[1]), 'column' => $column];
            }
        }

        $steps = [];

        foreach ($groups as $levels) {
            if (count($levels) < 2) {
                continue;
            }

            ksort($levels);

            $steps[] = [
                'name'      => 'join_columns',
                'columns'   => array_values(array_column($levels, 'column')),
                'separator' => ' > ',
                'into'      => $this->output(array_first($levels)['base'], array_first($levels)['base'].' path', $taken),
            ];
        }

        return $steps;
    }

    /**
     * Columns new to the table once the steps run.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<string>
     */
    public function outputs(array $steps): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (array $step): array => isset($step['into']) && is_string($step['into']) ? [$step['into']] : array_values($step['names'] ?? []), $steps ?: [[]]))));
    }

    /**
     * Name and value columns told apart only by those words, such as "Attribute 1 name" and "Attribute 1 value(s)".
     *
     * @param  list<string>  $columns
     * @return list<array{name: string, value: string}>
     */
    protected function namedColumns(array $columns): array
    {
        $names = [];
        $values = [];

        foreach ($columns as $column) {
            if (preg_match('/^(.*?)\bnames?\b(.*)$/iu', $column, $match) === 1 && trim($match[1].$match[2]) !== '') {
                $names[mb_strtolower(trim($match[1]).'#'.trim($match[2]))] = $column;
            } elseif (preg_match('/^(.*?)\bvalues?(?:\s*\(s\))?(?=\s|$)(.*)$/iu', $column, $match) === 1 && trim($match[1].$match[2]) !== '') {
                $values[mb_strtolower(trim($match[1]).'#'.trim($match[2]))] = $column;
            }
        }

        $pairs = [];

        foreach (array_intersect_key($names, $values) as $key => $name) {
            $pairs[] = ['name' => $name, 'value' => $values[$key]];
        }

        return $pairs;
    }

    /**
     * Labels of a cell packed with these separators, or null when any part of it is not a pair.
     *
     * @return array<string, string>|null
     */
    protected function packedLabels(string $value, string $items, string $between): ?array
    {
        $parts = array_values(array_filter(array_map(trim(...), explode($items, $value, self::PARTS + 1)), fn (string $part): bool => $part !== ''));

        if ($parts === [] || count($parts) > self::PARTS || ! array_all($parts, fn (string $part): bool => str_contains($part, $between))) {
            return null;
        }

        $labels = [];

        foreach ($parts as $part) {
            [$label, $value] = array_map(trim(...), explode($between, $part, 2));

            if (mb_strlen($label) > 40 || str_starts_with($value, '//') || preg_match('/^\p{L}[\p{L} _\-\/()]*$/u', $label) !== 1) {
                return null;
            }

            $labels[mb_strtolower($label)] ??= $label;
        }

        return $labels;
    }

    /**
     * Separators most cells fit, splitting them into the most labels.
     *
     * @param  array<int, int>  $hits
     * @param  array<int, array<string, string>>  $labels
     */
    protected function bestCandidate(array $hits, array $labels, int $sampled): ?int
    {
        if ($sampled === 0) {
            return null;
        }

        $fitting = array_keys(array_filter($hits, fn (int $count): bool => $count / $sampled >= self::SHARE));

        usort($fitting, fn (int $a, int $b): int => count($labels[$b]) <=> count($labels[$a]) ?: $a <=> $b);

        return $fitting[0] ?? null;
    }

    /**
     * The label itself, or prefixed with its column when the file already has a column of that name.
     *
     * @param  array<string, true>  $taken
     */
    protected function output(string $column, string $label, array &$taken): string
    {
        $name = isset($taken[mb_strtolower($label)]) ? $column.' › '.$label : $label;

        $taken[mb_strtolower($name)] = true;

        return $name;
    }
}
