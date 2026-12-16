<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\SmartImport\Recipe\StatedCurrency;
use Webkul\SmartImport\Recipe\Text;

/**
 * The currency a file's column names state, and the language its text is written in.
 */
class ScopeDetector
{
    /**
     * Share of the letters a script must hold to name the language of a file.
     */
    protected const float SCRIPT_SHARE = 0.3;

    /**
     * Limit currency and locale suggestions to values available in the installation.
     */
    public function __construct(
        protected CurrencyRepository $currencies,
        protected LocaleRepository $locales,
    ) {}

    /**
     * The currency of the column names, the currencies amounts in the cells state, and the language of the text.
     *
     * @param  list<ColumnProfile>  $profiles
     * @return array{currency?: string, stated?: list<string>, locale?: string}
     */
    public function detect(array $profiles): array
    {
        $filled = array_filter($profiles, fn (ColumnProfile $profile): bool => ! $profile->isEmpty());
        $stated = $this->known(array_values(array_unique(array_merge([], ...array_map(fn (ColumnProfile $profile): array => array_map(strval(...), array_keys($profile->currencies)), $filled)))));

        return array_filter([
            'currency' => $this->currency($filled) ?? $this->known($this->mostCells($filled))[0] ?? null,
            'stated'   => $stated,
            'locale'   => $this->locale($filled),
        ]);
    }

    /**
     * The currency most column names state, such as "Price (EUR)", "Cost [€]" or "INR Price".
     *
     * @param  array<int, ColumnProfile>  $profiles
     */
    protected function currency(array $profiles): ?string
    {
        $counts = [];

        foreach ($profiles as $profile) {
            $currency = StatedCurrency::ofName($profile->column, anyCase: Text::isPriceName($profile->column));

            if ($currency !== null) {
                $counts[$currency] = ($counts[$currency] ?? 0) + 1;
            }
        }

        arsort($counts);

        return $this->known(array_map(strval(...), array_keys($counts)))[0] ?? null;
    }

    /**
     * Currencies most filled cells of a column state, so one "€20" among plain prices does not set the currency of a file.
     *
     * @param  array<int, ColumnProfile>  $profiles
     * @return list<string>
     */
    protected function mostCells(array $profiles): array
    {
        $codes = [];

        foreach ($profiles as $profile) {
            $counts = $profile->currencies;

            arsort($counts);

            $code = array_key_first($counts);

            if ($code !== null && $profile->filled < $counts[$code] * 2) {
                $codes[] = (string) $code;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * The codes UnoPim has a currency for, in the order given.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    protected function known(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        $known = $this->currencies->getModel()->newQuery()->whereIn('code', $codes)->pluck('code')->all();

        return array_values(array_intersect($codes, $known));
    }

    /**
     * The locale of the script most letters of the text are written in, for scripts that name one language.
     *
     * @param  array<int, ColumnProfile>  $profiles
     */
    protected function locale(array $profiles): ?string
    {
        $scripts = config('smart_import.scripts', []);
        $letters = 0;
        $counts = array_fill_keys(array_keys($scripts), 0);

        foreach ($profiles as $profile) {
            foreach ($profile->samples as $sample) {
                if (preg_match('~^(https?:)?//~i', $sample) === 1) {
                    continue;
                }

                $letters += (int) preg_match_all('/\p{L}/u', $sample);

                foreach (array_keys($scripts) as $script) {
                    $counts[$script] += (int) preg_match_all('/\p{'.$script.'}/u', $sample);
                }
            }
        }

        arsort($counts);

        $script = array_key_first($counts);

        if ($script === null || $letters === 0 || $counts[$script] / $letters < self::SCRIPT_SHARE) {
            return null;
        }

        $locale = (string) $scripts[$script];

        return $this->locales->findOneByField('code', $locale) !== null ? $locale : null;
    }
}
