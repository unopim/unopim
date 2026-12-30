<?php

namespace Webkul\AdminApi\ApiDataSource\Catalog;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Webkul\AdminApi\ApiDataSource;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeGroupRepository;
use Webkul\Attribute\Repositories\AttributeRepository;

class AttributeFamilyDataSource extends ApiDataSource
{
    protected ?string $structureCacheGroup = 'families';

    /**
     * Create a new DataSource instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeFamilyRepository $attributeFamilyRepository,
        protected AttributeGroupRepository $attributeGroupRepository
    ) {}

    /**
     * Prepares the query builder for API requests.
     *
     * @return Builder The query builder for the attribute  familyrepository.
     */
    public function prepareApiQueryBuilder()
    {
        $this->addFilter('code', [
            '=',
            'IN',
            'NOT IN',
        ]);

        return $this->attributeFamilyRepository->queryBuilder()
            ->with([
                'attributeFamilyGroupMappings.attributeGroup:id,code',
                'attributeFamilyGroupMappings.attributeGroup.translations',
                'attributeFamilyGroupMappings.customAttributes.translations',
            ]);
    }

    /**
     * Format data for API response.
     *
     * @return array An array of formatted attribute family data.
     *
     * @throws \Exception If the paginator data is not in the expected format.
     */
    public function formatData(): array
    {
        $paginator = $this->paginator->toArray();

        $codes = $this->displayAttributeCodes($paginator['data'] ?? []);

        return array_map(function (array $data) use ($codes): array {
            return [
                'code'             => $data['code'],
                'labels'           => $this->getTranslations($data),
                'attribute_groups' => $this->getFamilyGroups($data),
                'title_attribute'  => $codes[$data['title_attribute_id'] ?? 0] ?? null,
                'image_attribute'  => $codes[$data['image_attribute_id'] ?? 0] ?? null,
            ];
        }, $paginator['data'] ?? []);
    }

    /**
     * Get attribute family by its code.
     *
     * @param  string  $code  The unique code of the attribute family.
     * @return array An associative array containing the attribute family's code, status, and label.
     *
     * @throws ModelNotFoundException If a attribute family with the given code is not found.
     */
    public function getByCode(string $code)
    {
        $this->prepareForSingleData();

        $requestedFilters = [
            'code' => [
                [
                    'operator' => '=',
                    'value'    => $code,
                ],
            ],
        ];

        $this->queryBuilder = $this->processRequestedFilters($requestedFilters);

        $attributeFamily = $this->queryBuilder->first()?->toArray();

        if (! $attributeFamily) {
            throw new ModelNotFoundException(
                sprintf('Attribute Family with code %s could not be found.', (string) $code)
            );
        }

        $codes = $this->displayAttributeCodes([$attributeFamily]);

        return [
            'code'             => $attributeFamily['code'],
            'labels'           => $this->getTranslations($attributeFamily),
            'attribute_groups' => $this->getFamilyGroups($attributeFamily),
            'title_attribute'  => $codes[$attributeFamily['title_attribute_id'] ?? 0] ?? null,
            'image_attribute'  => $codes[$attributeFamily['image_attribute_id'] ?? 0] ?? null,
        ];
    }

    /**
     * Map the title and image attribute ids of the given families to their codes in one query.
     *
     * @param  array<int, array<string, mixed>>  $families
     * @return array<int, string>
     */
    protected function displayAttributeCodes(array $families): array
    {
        $ids = collect($families)
            ->flatMap(fn (array $family): array => [$family['title_attribute_id'] ?? null, $family['image_attribute_id'] ?? null])
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $ids === [] ? [] : app(AttributeRepository::class)->findWhereIn('id', $ids, ['id', 'code'])->pluck('code', 'id')->all();
    }

    /**
     * Format groups in mapping order, using the loaded group when available.
     *
     * @param  array<string, mixed>  $family
     * @return array<int, array{code: string, position: int, custom_attributes: array}>
     */
    public function getFamilyGroups(array $family)
    {
        $mappings = $family['attribute_family_group_mappings'] ?? [];

        return array_map(function (array $groupMapping): array {
            $group = $groupMapping['attribute_group'] ?? $this->getGroup($groupMapping['attribute_group_id']);

            return [
                'code'              => $group['code'],
                'position'          => $groupMapping['position'],
                'custom_attributes' => $this->getAttributes($groupMapping['custom_attributes'] ?? []),
            ];
        }, $mappings);
    }

    /**
     * Retrieves an attribute group by its ID.
     *
     * @param  int  $id  The unique identifier of the attribute group.
     * @return array
     */
    public function getGroup(int $id)
    {
        return $this->attributeGroupRepository->find($id)->toArray();
    }

    /**
     * Retrieves a list of custom attributes for an attribute group.
     *
     *
     * @return array
     */
    public function getAttributes(array $attributes)
    {
        return array_map(function ($attribute) {
            return [
                'code'     => $attribute['code'],
                'position' => $attribute['pivot']['position'],
            ];
        }, $attributes);
    }
}
