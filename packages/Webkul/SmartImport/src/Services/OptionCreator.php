<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Adds the options a file uses but the catalog lacks.
 */
class OptionCreator
{
    /**
     * More than this for one attribute means it is not a list of choices.
     */
    protected const int MAX_NEW_OPTIONS = 1000;

    /**
     * Use review answers and staged problems to determine which option labels need creating.
     */
    public function __construct(
        protected AttributeOptionRepository $options,
        protected RunPresenter $presenter,
    ) {}

    /**
     * A cell listing several known options of a single choice gets no option made of them all.
     *
     * @param  list<array{column: string, value?: string|null, option?: string|null}>  $fixes  Answers given; a value answered with an option needs no new one
     */
    public function create(SmartImportRun $run, array $fixes): void
    {
        $answered = [];

        foreach ($fixes as $fix) {
            if ((string) ($fix['option'] ?? '') !== '') {
                $answered[$fix['column']][$fix['value'] ?? ''] = true;
            }
        }

        foreach ($this->presenter->problems($run) as $problem) {
            if ($problem['code'] === 'unknown_option' && $problem['solution'] === 'option' && (string) $problem['value'] !== '' && ! isset($answered[$problem['column']][$problem['value']])) {
                $this->add((int) $problem['attribute_id'], (string) $problem['value'], $run->definition['defaults']['locale']);
            }
        }
    }

    /**
     * Add every option the file uses but its attributes lack, if the user wants what is missing created, or the attribute was made from the file; whether there were any.
     */
    public function createMissing(SmartImportRun $run): bool
    {
        $isAll = (bool) ($run->definition['options']['create_attributes'] ?? false);
        $created = $run->definition['options']['created_attributes'] ?? [];

        if ((! $isAll && $created === []) || ! bouncer()->hasPermission('catalog.attributes.edit')) {
            return false;
        }

        $ids = array_column($this->presenter->targets($run), 'key', 'id');

        if (! $isAll) {
            $ids = array_intersect_key($ids, array_flip($created));
        }
        $wanted = [];

        foreach ($run->rows()->whereJsonLength('problems', '>', 0)->select(['id', 'problems'])->lazyById(500) as $row) {
            foreach ($row->problems as $problem) {
                if ($problem['code'] !== 'unknown_option' || ! isset($ids[$problem['column']]) || mb_strlen($problem['value']) > 191) {
                    continue;
                }

                $id = $ids[$problem['column']];

                if (count($wanted[$id] ?? []) < self::MAX_NEW_OPTIONS) {
                    $wanted[$id][Catalog::looseKey($problem['value']) ?? mb_strtolower($problem['value'])] ??= $problem['value'];
                }
            }
        }

        foreach ($wanted as $attributeId => $labels) {
            foreach ($labels as $label) {
                $this->add($attributeId, $label, $run->definition['defaults']['locale']);
            }
        }

        return $wanted !== [];
    }

    protected function add(int $attributeId, string $label, string $locale): void
    {
        $data = [
            'attribute_id' => $attributeId,
            'code'         => $this->code($attributeId, $label),
            $locale        => ['label' => $label],
        ];

        Event::dispatch('catalog.attribute.option.create.before', $data);

        Event::dispatch('catalog.attribute.option.create.after', $this->options->create($data));
    }

    /**
     * Every separator becomes an underscore, so 7.5 never gets the code of 75.
     */
    protected function code(int $attributeId, string $label): string
    {
        $words = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($label))), '_');
        $base = substr($words, 0, 180) ?: 'option_'.substr(md5($label), 0, 8);
        $code = $base;

        for ($number = 2; $this->options->findOneWhere(['attribute_id' => $attributeId, 'code' => $code]); $number++) {
            $code = "{$base}_{$number}";
        }

        return $code;
    }
}
