<?php

namespace Webkul\DataTransfer\Helpers\Importers\Product;

use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Type\AbstractType;

class AssociationTargets
{
    protected const int ASSOCIATION_WINDOW_BYTES = 65536;

    protected const int ASSOCIATED_SKUS_CHUNK = 1000;

    /**
     * Resolve related SKUs through the configured product model.
     */
    public function __construct(
        protected ProductRepository $productRepository
    ) {}

    /**
     * Read exact SKU tokens without copying a supplier's entire cell into a second array.
     *
     * @return \Generator<int, string>
     */
    public static function skus(string $cell, string $source): \Generator
    {
        $start = 0;
        do {
            $end = strpos($cell, ',', $start);
            $sku = trim(substr($cell, $start, $end === false ? null : $end - $start));
            if ($sku !== '' && $sku !== $source) {
                yield $sku;
            }
            $start = $end === false ? 0 : $end + 1;
        } while ($end !== false);
    }

    /**
     * Share lookups across short rows, and isolate a large row's targets from every other row.
     *
     * @return \Generator<int, array{array, array<string, true>}>
     */
    public function rows(array $rows): \Generator
    {
        $window = [];
        $bytes = 0;
        foreach ($rows as $offset => $row) {
            $size = 0;
            foreach (AbstractType::ASSOCIATION_SECTIONS as $section) {
                $size += strlen((string) ($row[$section] ?? ''));
            }
            if ($window !== [] && ($bytes + $size > self::ASSOCIATION_WINDOW_BYTES || count($window) >= self::ASSOCIATED_SKUS_CHUNK)) {
                yield from $this->resolveAssociationWindow($window);
                $window = [];
                $bytes = 0;
            }
            $window[$offset] = $row;
            $bytes += $size;
        }
        yield from $this->resolveAssociationWindow($window);
    }

    /**
     * Keep exact catalog codes only for the current window and cap SQL parameters per lookup.
     *
     * @return \Generator<int, array{array, array<string, true>}>
     */
    protected function resolveAssociationWindow(array $rows): \Generator
    {
        $pending = [];
        $known = [];
        foreach ($rows as $row) {
            foreach (AbstractType::ASSOCIATION_SECTIONS as $section) {
                foreach (static::skus((string) ($row[$section] ?? ''), (string) $row['sku']) as $sku) {
                    $pending[$sku] = true;
                    if (count($pending) >= self::ASSOCIATED_SKUS_CHUNK) {
                        $known += $this->catalogAssociationSkus($pending);
                        $pending = [];
                    }
                }
            }
        }
        if ($pending !== []) {
            $known += $this->catalogAssociationSkus($pending);
        }
        foreach ($rows as $offset => $row) {
            yield $offset => [$row, $known];
        }
    }

    /**
     * Read from the writer so references to products inserted by preceding jobs are visible.
     *
     * @param  array<string, true>  $pending
     * @return array<string, true>
     */
    protected function catalogAssociationSkus(array $pending): array
    {
        $codes = $this->productRepository->getModel()->newQuery()->useWritePdo()
            ->whereIn('sku', array_map(strval(...), array_keys($pending)))->pluck('sku');

        return array_fill_keys($codes->all(), true);
    }
}
