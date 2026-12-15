<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\CatalogCreator;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Adds the attribute families a file names but the catalog lacks, each a copy of the family chosen for the import.
 */
class FamilyCreator implements CatalogCreator
{
    public const string PERMISSION = 'catalog.families.create';

    /**
     * More families than this means the column does not hold families.
     */
    protected const int MAX_FAMILIES = 100;

    /**
     * Use the selected family as the template for missing families named in the file.
     */
    public function __construct(
        protected AttributeFamilyRepository $families,
        protected Catalog $catalog,
    ) {}

    /**
     * Create every missing family the rows of the run name; how many were made.
     *
     * The columns are mapped to the attributes of the chosen family, so a new family starts with the same attributes.
     * A value that cannot be a family code is left as a problem.
     */
    public function create(SmartImportRun $run): int
    {
        $source = $this->families->findOneByField('code', (string) ($run->definition['defaults']['family'] ?? ''));

        if ($source === null) {
            return 0;
        }

        $made = 0;

        foreach ($this->missing($run) as $code) {
            if ($this->families->findOneByField('code', $code) !== null) {
                continue;
            }

            Event::dispatch('catalog.attribute_family.create.before');

            try {
                $family = $this->families->createScaffolded($code, (int) $source->id, [
                    $run->definition['defaults']['locale'] => ['name' => $code],
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->families->getModel()->newQuery()->useWritePdo()->where('code', $code)->exists()) {
                    throw $exception;
                }

                continue;
            }

            Event::dispatch('catalog.attribute_family.create.after', $family);

            $made++;
        }

        $this->catalog->forget();

        return $made;
    }

    /**
     * @return list<string>
     */
    protected function missing(SmartImportRun $run): array
    {
        $codes = [];

        foreach ($run->rows()->whereJsonLength('problems', '>', 0)->select(['id', 'problems'])->lazyById(500) as $row) {
            foreach ($row->problems as $problem) {
                $code = trim((string) ($problem['value'] ?? ''));

                if ($problem['code'] === 'family_unknown' && preg_match('/^\w{1,191}$/', $code) === 1) {
                    $codes[$code] = true;

                    if (count($codes) === self::MAX_FAMILIES) {
                        break 2;
                    }
                }
            }
        }

        return array_map(strval(...), array_keys($codes));
    }
}
