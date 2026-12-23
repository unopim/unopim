<?php

namespace Webkul\Product\Models;

use Exception;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Shetabit\Visitor\Traits\Visitable;
use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Completeness\Models\CompletenessSetting;
use Webkul\Completeness\Models\ProductCompletenessScore;
use Webkul\Core\RequestMemo;
use Webkul\HistoryControl\Contracts\HistoryAuditable;
use Webkul\HistoryControl\Interfaces\PresentableHistoryInterface;
use Webkul\HistoryControl\Presenters\BooleanPresenter;
use Webkul\HistoryControl\Traits\HistoryTrait;
use Webkul\Product\Contracts\DisplayImageResolver;
use Webkul\Product\Contracts\Product as ProductContract;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Contracts\VariantStructurePlanner;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Contracts\VariantWalker;
use Webkul\Product\Database\Eloquent\Builder;
use Webkul\Product\Database\Factories\ProductFactory;
use Webkul\Product\Presenters\ProductValuesPresenter;
use Webkul\Product\Services\ProductOptionReferences;
use Webkul\Product\Type\AbstractType;

#[Fillable([
    'type',
    'attribute_family_id',
    'sku',
    'parent_id',
    'status',
    'variant_structure_id',
])]
class Product extends Model implements HistoryAuditable, PresentableHistoryInterface, ProductContract
{
    use HasFactory, Visitable;
    use HistoryTrait;

    protected $historyTags = ['product'];

    /**
     * The type of product.
     *
     * @var AbstractType
     */
    protected $typeInstance;

    /**
     * Whether the last update actually mutated the product. Transient (not persisted,
     * not serialized) so update pipelines can gate `catalog.product.update.after` and
     * completeness recomputation on a real change instead of a no-op save.
     */
    public bool $wasDirtyOnUpdate = false;

    public function save(array $options = []): bool
    {
        if (! $this->isDirty('values')) {
            return parent::save($options);
        }

        return app(ProductOptionReferences::class)->write(
            $this->getConnection(),
            [['id' => $this->exists ? (int) $this->getKey() : null, 'values' => $this->values]],
            fn (): bool => parent::save($options),
        );
    }

    /**
     * Get the product that owns the product.
     *
     * @return BelongsTo<Product, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    /**
     * Get the product attribute family that owns the product.
     */
    public function attribute_family(): BelongsTo
    {
        return $this->belongsTo(AttributeFamilyProxy::modelClass());
    }

    /**
     * Get the variant structure that owns the product.
     */
    public function variantStructure(): BelongsTo
    {
        return $this->belongsTo(VariantStructureProxy::modelClass(), 'variant_structure_id');
    }

    /**
     * The super attributes that belong to the product.
     */
    public function super_attributes(): BelongsToMany
    {
        return $this->belongsToMany(AttributeProxy::modelClass(), 'product_super_attributes')
            ->with('translations');
    }

    /**
     * The images that belong to the product.
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImageProxy::modelClass(), 'product_id')
            ->orderBy('position');
    }

    /**
     * Get the product variants that owns the product.
     *
     * @return HasMany<Product, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    /**
     * Get type instance.
     *
     *
     * @throws Exception
     */
    public function getTypeInstance(): AbstractType
    {
        if ($this->typeInstance) {
            return $this->typeInstance;
        }

        $this->typeInstance = resolve(config('product_types.'.$this->type.'.class'));

        if (! $this->typeInstance instanceof AbstractType) {
            throw new Exception("Please ensure the product type '{$this->type}' is configured in your application.");
        }

        $this->typeInstance->setProduct($this);

        return $this->typeInstance;
    }

    /**
     * The images that belong to the product.
     */
    protected function baseImageUrl(): Attribute
    {
        return Attribute::make(get: function () {
            $image = $this->images->first();

            return $image->url ?? null;
        });
    }

    /**
     * Retrieve product attributes.
     *
     * @param  Group  $group
     * @param  bool  $skipSuperAttribute
     *
     * @throws Exception
     */
    public function getEditableAttributes($group = null, $skipSuperAttribute = true): Collection
    {
        return $this->getTypeInstance()
            ->getEditableAttributes($group, $skipSuperAttribute);
    }

    /**
     * Retrieve the product's editable attributes for a single attribute group.
     */
    public function getEditableAttributesForGroup(int $groupId, bool $skipSuperAttribute = true): Collection
    {
        return $this->getTypeInstance()
            ->getEditableAttributesForGroup($groupId, $skipSuperAttribute);
    }

    public function completenessScores()
    {
        return $this->hasMany(ProductCompletenessScore::class, 'product_id');
    }

    public function getCompletenessScore($channelId = null, $select = ['locale_id', 'score', 'missing_count']): array
    {
        $channelId = $channelId ?: core()->getRequestedChannel()?->id;

        if (! $channelId) {
            return [];
        }

        $scores = [];

        foreach ($this->completenessScores()->where('channel_id', $channelId)->select($select)->get() as $score) {
            $scores[$score->locale_id] = $score->toArray();
        }

        return $scores;
    }

    public function getCompletenessAttributes($channelId = null)
    {
        $channelId = $channelId ?: core()->getRequestedChannel()?->id;

        if (! $channelId || ! $this->attribute_family_id) {
            return [];
        }

        $planner = resolve(VariantStructurePlanner::class);

        return CompletenessSetting::where('family_id', $this->attribute_family_id)
            ->where('channel_id', $channelId)
            ->with('attribute:id,code')
            ->get()
            ->filter(fn ($setting): bool => ! $setting->attribute
                || $planner->ownsAttribute($this, $setting->attribute->code))
            ->values();
    }

    /**
     * Resolve this product's `values` across its ancestor chain (read-time
     * variant inheritance). Returns the effective values array: the product's
     * own values overlaid on every ancestor's, root -> leaf.
     */
    public function resolvedValues(): array
    {
        return resolve(VariantValueResolver::class)->resolve($this);
    }

    /**
     * Get the resolved values with their template sources rendered, in every scope when no channel or locale is given.
     */
    public function renderedValues(?string $channel = null, ?string $locale = null): array
    {
        $renderer = resolve(ProductValuesRenderer::class);

        return $channel === null && $locale === null
            ? $renderer->renderAllScopes($this->resolvedValues())
            : $renderer->renderScope($this->resolvedValues(), $channel, $locale);
    }

    /**
     * Overrides the default Eloquent query builder.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return Builder
     */
    public function newEloquentBuilder($query)
    {
        return new Builder($query);
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): Factory
    {
        return ProductFactory::new();
    }

    /**
     * {@inheritdoc}
     */
    public static function getPresenters(): array
    {
        return [
            'values' => ProductValuesPresenter::class,
            'status' => BooleanPresenter::class,
        ];
    }

    /**
     * Get all image attributes for the product.
     *
     * Image attributes are family-level, so the result is memoised per family for the
     * request to avoid one join per product in normalizeWithImage() loops.
     */
    public function getImageAttributes()
    {
        $memoKey = 'product_image_attributes.'.$this->attribute_family_id;

        $memo = app(RequestMemo::class);

        if ($memo->has($memoKey)) {
            return $memo->get($memoKey);
        }

        $imageAttributes = $this->attribute_family->customAttributes()
            ->where('attributes.type', 'image')
            ->orderBy('attribute_family_group_mappings.position')
            ->orderBy('attribute_group_mappings.position')
            ->orderBy('attributes.id')
            ->get();

        $memo->set($memoKey, $imageAttributes);

        return $imageAttributes;
    }

    /**
     * Find the first image which has value in the product to be displayed as display image
     * This will be the image to be displayed as product thumbnail from product values
     */
    public function getProductDisplayImage(?string $currentChannelCode = null, ?string $currentLocaleCode = null, mixed $imageAttributes = null): ?string
    {
        $imageAttributes ??= $this->getImageAttributes();

        $productImage = null;

        $productValues = $this->values ?? [];

        $currentChannelCode ??= core()->getRequestedChannelCode();

        $currentLocaleCode ??= core()->getRequestedLocaleCode();

        foreach ($imageAttributes as $attribute) {
            if ($productImage = $attribute->getValueFromProductValues($productValues, $currentChannelCode, $currentLocaleCode)) {
                break;
            }
        }

        return $productImage ?: $this->getVariantDisplayImage($currentChannelCode, $currentLocaleCode, $imageAttributes);
    }

    /**
     * Return the first image attribute path found on the product's variants.
     *
     * Reads variants through the bound VariantWalker, so it shares the depth cap, scan limit and
     * cycle guard of the edit page header. Only image attributes count, since callers expect a storage path.
     */
    public function getVariantDisplayImage(?string $currentChannelCode = null, ?string $currentLocaleCode = null, mixed $imageAttributes = null): ?string
    {
        if (! $this->id) {
            return null;
        }

        $imageAttributes ??= $this->getImageAttributes();

        $currentChannelCode ??= core()->getRequestedChannelCode();

        $currentLocaleCode ??= core()->getRequestedLocaleCode();

        return app(VariantWalker::class)->first($this, function (self $variant) use ($imageAttributes, $currentChannelCode, $currentLocaleCode): ?string {
            foreach ($imageAttributes as $attribute) {
                if ($image = $attribute->getValueFromProductValues($variant->values ?? [], $currentChannelCode, $currentLocaleCode)) {
                    return $image;
                }
            }

            return null;
        });
    }

    /**
     * Normalize product data with the URL of the image that stands for the product.
     *
     * The image is picked by the bound DisplayImageResolver, as on the product edit page header; $imageAttributes
     * is kept for existing callers and no longer narrows the pick to image attributes.
     */
    public function normalizeWithImage(?string $currentChannelCode = null, ?string $currentLocaleCode = null, mixed $imageAttributes = null): array
    {
        $image = app(DisplayImageResolver::class)->url(
            $this,
            $currentChannelCode ?? core()->getRequestedChannelCode(),
            $currentLocaleCode ?? core()->getRequestedLocaleCode(),
        );

        return [
            'id'              => $this->id,
            'sku'             => $this->sku,
            'parent'          => $this->parent,
            'values'          => $this->values,
            'additional_data' => $this->additional_data,
            'image'           => $image,
        ];
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'additional' => 'array',
            'values'     => 'array',
            'status'     => 'boolean',
        ];
    }
}
