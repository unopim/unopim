<?php

namespace Webkul\SmartImport\Recipe;

use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Rule;
use Webkul\SmartImport\Exceptions\InvalidRecipeException;

class RecipeFactory
{
    /**
     * Validate submitted definitions against the registered recipe operations.
     */
    public function __construct(
        protected OperationRegistry $operations,
        protected ValidationFactory $validation,
    ) {}

    /**
     * Build a recipe, rejecting anything but known operations with valid options.
     *
     * @param  array<string, mixed>  $definition
     *
     * @throws InvalidRecipeException
     */
    public function make(array $definition): Recipe
    {
        $this->check($definition, [
            'version'                      => ['required', Rule::in([Recipe::VERSION])],
            'targets'                      => ['present', 'list'],
            'targets.*'                    => ['array'],
            'targets.*.from'               => ['required', 'string'],
            'targets.*.to'                 => ['required', 'string'],
            'targets.*.locale'             => ['nullable', 'string'],
            'targets.*.channel'            => ['nullable', 'string'],
            'targets.*.currency'           => ['nullable', 'string'],
            'targets.*.join'               => ['sometimes', 'boolean'],
            'targets.*.transforms'         => ['sometimes', 'list'],
            'targets.*.transforms.*'       => ['array'],
            'targets.*.transforms.*.name'  => ['required', 'string'],
            'steps'                        => ['sometimes', 'list'],
            'steps.*'                      => ['array'],
            'steps.*.name'                 => ['required', 'string'],
            'values'                       => ['sometimes', 'array'],
            'values.*'                     => ['array'],
            'values.*.*'                   => ['nullable', 'string'],
            'defaults'                     => ['sometimes', 'array'],
            'defaults.family'              => ['nullable', 'string'],
            'defaults.channel'             => ['nullable', 'string'],
            'defaults.locale'              => ['nullable', 'string'],
            'defaults.currency'            => ['nullable', 'string'],
            'defaults.status'              => ['nullable', 'in:true,false'],
            'defaults.values'              => ['sometimes', 'array'],
            'defaults.values.*'            => ['nullable', 'string'],
            'variants'                     => ['sometimes', 'array'],
            'variants.axes'                => ['sometimes', 'list'],
            'variants.axes.*'              => ['string'],
            'options'                      => ['sometimes', 'array'],
            'options.include_warnings'     => ['sometimes', 'boolean'],
            'options.fill_group'           => ['sometimes', 'boolean'],
            'options.media'                => ['sometimes', 'boolean'],
            'options.create_attributes'    => ['sometimes', 'boolean'],
            'options.created_attributes'   => ['sometimes', 'list'],
            'options.created_attributes.*' => ['string'],
            'options.skipped'              => ['sometimes', 'list'],
            'options.skipped.*'            => ['string'],
            'options.only'                 => ['nullable', 'in:new,existing'],
            'source'                       => ['sometimes', 'array'],
            'source.sheet'                 => ['nullable', 'string'],
            'source.header_row'            => ['nullable', 'integer', 'min:1'],
        ]);

        foreach ($definition['targets'] as $target) {
            foreach ($target['transforms'] ?? [] as $transform) {
                $this->check($transform, $this->operations->transform($transform['name'])->rules());
            }
        }

        foreach ($definition['steps'] ?? [] as $step) {
            $this->check($step, $this->operations->step($step['name'])->rules());
        }

        return new Recipe(
            $definition['targets'],
            $definition['steps'] ?? [],
            $definition['values'] ?? [],
            $definition['defaults'] ?? [],
            $definition['source'] ?? [],
            $definition['variants'] ?? [],
            $definition['options'] ?? [],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     *
     * @throws InvalidRecipeException
     */
    protected function check(array $data, array $rules): void
    {
        $validator = $this->validation->make($data, $rules);

        throw_if($validator->fails(), InvalidRecipeException::class, $validator->errors()->first());
    }
}
