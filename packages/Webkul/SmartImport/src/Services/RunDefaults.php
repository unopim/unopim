<?php

namespace Webkul\SmartImport\Services;

use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Models\SmartImportRecipeProxy;
use Webkul\SmartImport\Sources\SimilarRecipeSource;

class RunDefaults
{
    /**
     * Resolve initial family, channel and currency choices from the installation.
     */
    public function __construct(
        protected Catalog $catalog,
        protected AttributeFamilyRepository $families,
    ) {}

    /**
     * Scope and family for values a file does not assign itself; a locale or currency found in the file wins when the channel has it,
     * then the preferred one, so a file lands where the admin's related imports went.
     *
     * @param  array{currency?: string, locale?: string}  $detected
     * @param  array{channel?: string, currency?: string, locale?: string}  $preferred
     * @return array{family: string, channel: string, locale: string, currency: string, status: string}
     */
    public function make(array $detected = [], array $preferred = []): array
    {
        $channels = $this->catalog->channels();
        $channel = isset($channels[$preferred['channel'] ?? '']) ? (string) $preferred['channel'] : core()->getDefaultChannelCode() ?? (string) array_key_first($channels);
        $locales = $channels[$channel]['locales'] ?? [];
        $currencies = $channels[$channel]['currencies'] ?? [];

        return [
            'family'   => (string) ($this->families->findOneByField('code', 'default')?->code ?? $this->families->first()?->code),
            'channel'  => $channel,
            'locale'   => $this->pick([$detected['locale'] ?? null, $preferred['locale'] ?? null, app()->getLocale()], $locales),
            'currency' => $this->pick([$detected['currency'] ?? null, $preferred['currency'] ?? null], $currencies),
            'status'   => 'true',
        ];
    }

    /**
     * Channel, locale and currency of the signed-in admin's latest mapping that shares enough columns with a file, such as the
     * supplier import an update-only ERP file follows; empty when none does.
     *
     * @param  list<string>  $columns
     * @return array{channel?: string, currency?: string, locale?: string}
     */
    public function recent(array $columns): array
    {
        $recipes = SmartImportRecipeProxy::query()->ownedBySignedIn()->latest('updated_at')->limit(SimilarRecipeSource::RECENT)->get(['definition']);

        foreach ($recipes as $recipe) {
            $used = array_unique(array_column($recipe->definition['targets'] ?? [], 'from'));

            if (count(array_intersect($used, $columns)) >= SimilarRecipeSource::MIN_COLUMNS) {
                return array_intersect_key($recipe->definition['defaults'] ?? [], array_flip(['channel', 'locale', 'currency']));
            }
        }

        return [];
    }

    /**
     * @param  list<string|null>  $candidates
     * @param  list<string>  $allowed
     */
    protected function pick(array $candidates, array $allowed): string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $allowed, true)) {
                return (string) $candidate;
            }
        }

        return (string) ($allowed[0] ?? '');
    }
}
