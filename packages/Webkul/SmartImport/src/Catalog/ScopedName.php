<?php

namespace Webkul\SmartImport\Catalog;

/**
 * Reads the locale, channel and currency a column name ends in, such as "Name (de_DE)", "name-de_DE-ecommerce" or "Price EUR".
 */
class ScopedName
{
    public const array KINDS = ['locale', 'channel', 'currency'];

    public function __construct(protected Catalog $catalog) {}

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
                if (isset($scope[$kind]) || preg_match('/^(.*?\S)[\s_.:|\/(\[-]+'.preg_quote($spelling, '/').'[)\]]?$/iu', $name, $match) !== 1) {
                    continue;
                }

                $name = $match[1];
                $scope[$kind] = $code;
                $found = true;

                break;
            }
        } while ($found);

        return [$name, $scope];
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
