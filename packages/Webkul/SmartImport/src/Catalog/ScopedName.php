<?php

namespace Webkul\SmartImport\Catalog;

/**
 * Reads the locale, channel and currency a column name ends in, such as "Name (de_DE)", "name-de_DE-ecommerce" or "Price EUR".
 */
class ScopedName
{
    public const array KINDS = ['locale', 'channel', 'currency'];

    /**
     * Recognise scope suffixes using the channels, currencies and locales in the catalog.
     */
    public function __construct(
        protected Catalog $catalog
    ) {}

    /**
     * The name without the scope it ends in, and that scope; a bare language such as "DE" counts when one enabled locale speaks it.
     *
     * @return array{0: string, 1: array{locale?: string, channel?: string, currency?: string}}
     */
    public function split(string $column): array
    {
        $codes = $this->codes();
        $name = trim($column);
        $scope = [];

        do {
            $found = false;

            foreach ($codes as $spelling => [$kind, $code]) {
                $rest = isset($scope[$kind]) ? null : $this->before($name, (string) $spelling);

                if ($rest === null) {
                    continue;
                }

                $name = $rest;
                $scope[$kind] = $code;
                $found = true;

                break;
            }
        } while ($found);

        return [$name, $scope];
    }

    /**
     * The name before a code it ends in, apart from one closing bracket, and the separators between them; null when
     * it does not end so. A scan rather than a pattern, so a long header costs time in proportion to its length.
     */
    protected function before(string $name, string $spelling): ?string
    {
        $body = str_ends_with($name, ')') || str_ends_with($name, ']') ? substr($name, 0, -1) : $name;
        $length = strlen($spelling);

        if (strlen($body) <= $length || strcasecmp(substr($body, -$length), $spelling) !== 0) {
            return null;
        }

        $head = substr($body, 0, -$length);
        $rest = rtrim($head, " \t\n\r\f\v_.:|/([-");

        return $rest === '' || $rest === $head ? null : $rest;
    }

    /**
     * Scope a column name states for a field, or none when the field cannot take all of it.
     *
     * @return array{locale?: string, channel?: string, currency?: string}
     */
    public function of(string $column, string $family, string $target): array
    {
        [, $scope] = $this->split($column);

        return $this->fits($family, $target, $scope) ? $scope : [];
    }

    /**
     * Whether the field takes values per each part of the scope, and the scope's locale is one of its channel.
     *
     * @param  array{locale?: string, channel?: string, currency?: string}  $scope
     */
    public function fits(string $family, string $target, array $scope): bool
    {
        $attribute = $this->catalog->attributes($family)[$target] ?? null;

        if ($scope === [] || $attribute === null) {
            return false;
        }

        $channels = $this->catalog->channels();

        return (! isset($scope['locale']) || $attribute->value_per_locale)
            && (! isset($scope['channel']) || $attribute->value_per_channel)
            && (! isset($scope['currency']) || $attribute->type === 'price')
            && (! isset($scope['locale'], $scope['channel']) || in_array($scope['locale'], $channels[$scope['channel']]['locales'] ?? [], true));
    }

    /**
     * Ways a name may end in a scope, longest first so "de_DE" wins over "de".
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function codes(): array
    {
        $channels = $this->catalog->channels();
        $locales = array_values(array_unique(array_merge(...array_values(array_column($channels, 'locales')) ?: [[]])));
        $codes = [];

        foreach (array_keys($channels) as $channel) {
            $codes[mb_strtolower((string) $channel)] = ['channel', (string) $channel];
        }

        foreach (array_unique(array_merge(...array_values(array_column($channels, 'currencies')) ?: [[]])) as $currency) {
            $codes[mb_strtolower($currency)] = ['currency', $currency];
        }

        $language = fn (string $locale): string => mb_strtolower(explode('_', str_replace('-', '_', $locale))[0]);
        $speakers = array_count_values(array_map($language, $locales));

        foreach ($locales as $locale) {
            $codes[mb_strtolower($locale)] = ['locale', $locale];
            $codes[mb_strtolower(str_replace('_', '-', $locale))] = ['locale', $locale];

            if ($speakers[$language($locale)] === 1) {
                $codes[$language($locale)] ??= ['locale', $locale];
            }
        }

        uksort($codes, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $codes;
    }
}
