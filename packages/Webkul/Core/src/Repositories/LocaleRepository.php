<?php

namespace Webkul\Core\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Prettus\Repository\Events\RepositoryEntityDeleted;
use Webkul\Core\Contracts\Locale;
use Webkul\Core\Eloquent\Repository;

class LocaleRepository extends Repository
{
    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return Locale::class;
    }

    /**
     * Create.
     *
     * @return mixed
     */
    public function create(array $attributes)
    {
        Event::dispatch('core.locale.create.before');

        $locale = parent::create($attributes);

        Event::dispatch('core.locale.create.after', $locale);

        return $locale;
    }

    /**
     * Update.
     *
     * @return mixed
     */
    public function update(array $attributes, $id)
    {
        Event::dispatch('core.locale.update.before', $id);

        $locale = parent::update($attributes, $id);

        Event::dispatch('core.locale.update.after', $locale);

        return $locale;
    }

    /**
     * Delete.
     *
     * @param  int  $id
     */
    public function delete($id): void
    {
        Event::dispatch('core.locale.delete.before', $id);

        $locale = parent::find($id);

        $locale->delete($id);

        event(new RepositoryEntityDeleted($this, $locale));

        Storage::delete((string) $locale->logo_path);

        Event::dispatch('core.locale.delete.after', $id);
    }

    /**
     * Fetchs All active locales
     */
    public function getActiveLocales()
    {
        return $this->where('status', 1)->orderBy('code')->get();
    }

    /**
     * Check whether the locale is linked to any channel or user
     */
    public function checkLocaleBeingUsed(int $localeId): bool
    {
        return $this->find($localeId)->isLocaleBeingUsed() ?? false;
    }

    /**
     * This function returns a query builder instance for further manipulation of the Locale model.
     */
    public function queryBuilder(): static
    {
        return $this;
    }
}
