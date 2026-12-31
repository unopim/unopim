<?php

namespace Webkul\Admin\Helpers;

use Collator;

class JobTypeOptions
{
    /**
     * Sort visible job types by their translated labels while keeping the registry keys as option IDs.
     *
     * @param  array<array-key, array{title: string}>  $types
     * @return list<array{id: int|string, label: string}>
     */
    public static function from(array $types): array
    {
        $options = [];

        foreach ($types as $id => $type) {
            $label = trans($type['title']);

            $options[] = [
                'id'    => $id,
                'label' => is_string($label) ? $label : $type['title'],
            ];
        }

        $collator = new Collator(app()->getLocale());

        usort($options, static function (array $left, array $right) use ($collator): int {
            $order = $collator->compare($left['label'], $right['label']);

            return $order === false ? strcmp($left['label'], $right['label']) : $order;
        });

        return $options;
    }
}
