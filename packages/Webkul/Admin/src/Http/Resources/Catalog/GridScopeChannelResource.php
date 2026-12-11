<?php

namespace Webkul\Admin\Http\Resources\Catalog;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Webkul\Core\Contracts\Locale;

class GridScopeChannelResource extends JsonResource
{
    /**
     * One channel with its locales, as the product grid's channel and locale picker lists it.
     *
     * @return array{code: string, name: string, locales: list<array{code: string, name: string}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'code'    => $this->code,
            'name'    => $this->name ?: "[{$this->code}]",
            'locales' => $this->locales->sortBy('name')->map(fn (Locale $locale): array => [
                'code' => $locale->code,
                'name' => $locale->name,
            ])->values()->all(),
        ];
    }
}
