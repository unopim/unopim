<?php

namespace Webkul\SmartImport\Completers;

use Throwable;
use Webkul\MagicAI\Facades\MagicAI;
use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Contracts\RecipeCompleter;
use Webkul\SmartImport\Services\RunDefaults;
use Webkul\SmartImport\Sources\NameSource;

/**
 * Asks MagicAI where columns nothing else mapped belong, when the install turns it on; columns the user skipped stay skipped.
 */
class AiCompleter implements RecipeCompleter
{
    protected const int SAMPLE_LENGTH = 80;

    protected const int HEADER_LENGTH = 120;

    /**
     * Use known targets and detected defaults to constrain mapping suggestions.
     */
    public function __construct(
        protected Targets $targets,
        protected NameSource $names,
        protected RunDefaults $defaults,
    ) {}

    /**
     * Map columns the sources left unmapped, never changing a column they mapped.
     */
    public function complete(DetectedTable $table, array $profiles, array $definition, array $reasons): array
    {
        $unchanged = ['definition' => $definition, 'reasons' => []];

        if (
            ! config('smart_import.ai.enabled')
            || ! core()->getConfigData('general.magic_ai.settings.enabled')
            || ! bouncer()->hasPermission('ai-agent')
        ) {
            return $unchanged;
        }

        $closed = [...array_column($definition['targets'] ?? [], 'from'), ...$definition['options']['skipped'] ?? []];
        $open = array_slice(array_filter($profiles, fn (ColumnProfile $profile): bool => ! $profile->isEmpty() && ! in_array($profile->column, $closed, true)), 0, max(0, (int) config('smart_import.ai.max_columns', 100)));

        if ($open === []) {
            return $unchanged;
        }

        $family = (string) ($definition['defaults']['family'] ?? $this->defaults->make([], [])['family']);

        try {
            $answer = $this->ask($family, $open);
        } catch (Throwable $exception) {
            report($exception);

            return $unchanged;
        }

        return $this->accept($answer, $family, array_column($open, null, 'column'), $definition);
    }

    /**
     * @param  list<ColumnProfile>  $columns
     */
    protected function ask(string $family, array $columns): string
    {
        $limit = max(0, (int) config('smart_import.ai.samples', 3));
        $fields = array_map(fn (array $target): array => ['id' => $target['id'], 'label' => $target['label']], $this->targets->all($family));
        $headers = array_map(fn (ColumnProfile $profile): array => [
            'column'  => mb_substr($profile->column, 0, self::HEADER_LENGTH),
            ...$limit > 0 ? ['samples' => array_map(fn (string $sample): string => mb_substr($sample, 0, self::SAMPLE_LENGTH), array_slice($profile->samples, 0, $limit))] : [],
        ], $columns);

        $prompt = "Fields:\n".json_encode($fields, JSON_UNESCAPED_UNICODE)."\n\nColumns:\n".json_encode($headers, JSON_UNESCAPED_UNICODE)
            ."\n\nReturn one JSON object mapping each column you are confident about to the id of the field it belongs to. Leave out the others.";

        return (string) MagicAI::useDefault()
            ->setSystemPrompt('You map spreadsheet columns of a product file to the fields of a product catalog. Answer with a JSON object only.')
            ->setPrompt($prompt, 'text')
            ->ask();
    }

    /**
     * @param  array<string, ColumnProfile>  $open
     * @param  array<string, mixed>  $definition
     * @return array{definition: array<string, mixed>, reasons: array<string, string>}
     */
    protected function accept(string $answer, string $family, array $open, array $definition): array
    {
        $suggested = $this->decode($answer);
        $known = array_column($this->targets->all($family), 'id');
        $taken = array_map($this->slot(...), $definition['targets'] ?? []);
        $reasons = [];

        foreach ($suggested as $column => $target) {
            $column = (string) $column;

            if (! is_string($target) || ! isset($open[$column]) || ! in_array($target, $known, true) || ! $this->names->fits($target, $open[$column]->samples)) {
                continue;
            }

            $entry = $this->names->entry($family, $column, $target, $open[$column]);
            $slot = $this->slot($entry);

            if (in_array($slot, $taken, true) && ! ($entry['join'] ?? false)) {
                continue;
            }

            $definition['targets'][] = $entry;
            $taken[] = $slot;
            $reasons[$column] = 'ai';
        }

        return ['definition' => $definition, 'reasons' => $reasons];
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function decode(string $answer): array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');

        if ($start === false || $end === false || $end < $start) {
            return [];
        }

        $decoded = json_decode(substr($answer, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $target
     */
    protected function slot(array $target): string
    {
        return $target['to'].'|'.($target['locale'] ?? '').'|'.($target['channel'] ?? '').'|'.($target['currency'] ?? '');
    }
}
