<?php

namespace Webkul\SmartImport\Sources;

use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Contracts\RecipeSource;
use Webkul\SmartImport\Models\SmartImportRecipeProxy;

/**
 * The latest mapping whose columns a file still has, though others were added or left out; columns it never saw are matched by name.
 */
class SimilarRecipeSource implements RecipeSource
{
    public const int RECENT = 50;

    public const int MIN_COLUMNS = 3;

    /**
     * Map additional columns by name when adapting a previously saved recipe.
     */
    public function __construct(
        protected NameSource $names
    ) {}

    /**
     * Propose a recipe definition for a file, or null to leave it to the next source.
     */
    public function propose(DetectedTable $table, array $profiles): ?array
    {
        $columns = array_map(fn (ColumnProfile $profile): string => $profile->column, $profiles);

        foreach (SmartImportRecipeProxy::query()->ownedBySignedIn()->latest('updated_at')->limit(self::RECENT)->get() as $recipe) {
            $used = array_unique(array_column($recipe->definition['targets'], 'from'));

            if (count($used) >= self::MIN_COLUMNS && array_diff($used, $columns) === []) {
                return $this->withNamed($recipe->definition, $this->names->propose($table, $profiles) ?? []);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $named
     * @return array<string, mixed>
     */
    protected function withNamed(array $definition, array $named): array
    {
        $slot = fn (array $target): string => implode('|', [$target['to'], $target['locale'] ?? '', $target['channel'] ?? '', $target['currency'] ?? '']);
        $used = array_column($definition['targets'], 'from');
        $reasons = array_fill_keys($used, 'similar');
        $filled = array_map($slot, $definition['targets']);

        foreach ($named['targets'] ?? [] as $target) {
            if (! in_array($target['from'], $used, true) && ! in_array($slot($target), $filled, true)) {
                $definition['targets'][] = $target;
                $reasons[$target['from']] = $named['reasons'][$target['from']] ?? 'name';
                $filled[] = $slot($target);
            }
        }

        if (($definition['variants']['axes'] ?? []) === [] && ($named['variants']['axes'] ?? []) !== []) {
            $definition['variants']['axes'] = $named['variants']['axes'];
        }

        return [...$definition, 'reasons' => $reasons];
    }
}
