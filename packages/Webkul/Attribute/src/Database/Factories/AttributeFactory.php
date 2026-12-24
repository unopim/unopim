<?php

namespace Webkul\Attribute\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;

/**
 * @extends Factory<Attribute>
 */
class AttributeFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Attribute::class;

    /**
     * @var array
     */
    protected $states = [
        'validation_numeric',
        'validation_email',
        'validation_decimal',
        'validation_url',
        'required',
        'unique',
        'filterable',
        'configurable',
    ];

    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $types = [
            'text',
            'textarea',
            'price',
            'boolean',
            'select',
            'multiselect',
            'datetime',
            'date',
            'image',
            'file',
            'checkbox',
        ];

        return [
            'code'              => 'attr_'.fake()->unique()->regexify('[a-z]{5}[0-9]{3}'),
            'type'              => array_rand($types),
            'validation'        => '',
            'position'          => fake()->randomDigit,
            'is_required'       => false,
            'is_unique'         => false,
            'value_per_locale'  => false,
            'value_per_channel' => false,
            'swatch_type'       => null,
        ];
    }

    public function validation_numeric(): AttributeFactory
    {
        return $this->state(fn (array $attributes): array => [
            'validation' => 'numeric',
        ]);
    }

    public function validation_email(): AttributeFactory
    {
        return $this->state(fn (array $attributes): array => [
            'validation' => 'email',
        ]);
    }

    public function validation_decimal(): AttributeFactory
    {
        return $this->state(fn (array $attributes): array => [
            'validation' => 'decimal',
        ]);
    }

    public function validation_url(): AttributeFactory
    {
        return $this->state(fn (array $attributes): array => [
            'validation' => 'url',
        ]);
    }

    public function required(): AttributeFactory
    {
        return $this->state(fn (array $attributes): array => [
            'is_required' => true,
        ]);
    }

    public function unique(): AttributeFactory
    {
        return $this->state(fn (array $attributes): array => [
            'is_unique' => true,
        ]);
    }

    public function withOptionCodes(array $codes): AttributeFactory
    {
        return $this->afterCreating(function (Attribute $attribute) use ($codes): void {
            foreach ($codes as $index => $code) {
                $attribute->options()->firstOrCreate(['code' => $code], ['sort_order' => $index + 1]);
            }
        });
    }

    /**
     * Configure the model
     */
    public function configure()
    {
        return $this->afterCreating(function (Attribute $attribute): void {
            if (in_array($attribute->type, ['select', 'multiselect', 'checkbox'])) {
                AttributeOption::factory()->count(3)->create(['attribute_id' => $attribute->id]);
            }
        });
    }
}
