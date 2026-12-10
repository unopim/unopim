<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\SmartImport\Recipe\StatedCurrency;

/**
 * The currency a file's column names state, and the language its text is written in.
 */
class ScopeDetector
{
    /**
     * Share of the letters a script must hold to name the language of a file.
     */
    protected const float SCRIPT_SHARE = 0.3;

    public function __construct(
        protected CurrencyRepository $currencies,
        protected LocaleRepository $locales,
    ) {}

    /**
     * @param  list<ColumnProfile>  $profiles
     * @return array{currency?: string, locale?: string}
     */
    public function detect(array $profiles): array
    {
        $filled = array_filter($profiles, fn (ColumnProfile $profile): bool => ! $profile->isEmpty());

        return array_filter([
            'currency' => $this->currency($filled),
            'locale'   => $this->locale($filled),
        ]);
    }

    /**
     * The currency most column names end in, such as "Price (EUR)" or "Cost [€]".
     *
     * @param  array<int, ColumnProfile>  $profiles
     */
    protected function currency(array $profiles): ?string
    {
        $counts = [];

        foreach ($profiles as $profile) {
            $currency = match (true) {
                preg_match('/[\s_(\[-]([A-Z]{3})[)\]]?$/u', trim($profile->column), $match) === 1      => $match[1],
                preg_match('/[\s_(\[-](\p{Sc})[)\]]?$/u', trim($profile->column), $match) === 1        => StatedCurrency::ofSymbol($match[1]),
                default                                                                                => null,
            };

            if ($currency !== null) {
                $counts[$currency] = ($counts[$currency] ?? 0) + 1;
            }
        }

        arsort($counts);

        return array_find(array_map(strval(...), array_keys($counts)), fn (string $code): bool => $this->currencies->findOneByField('code', $code) !== null);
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
