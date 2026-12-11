<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Webkul\Core\Rules\Sku;
use Webkul\Core\Traits\MergesUploadedFiles;
use Webkul\Product\Repositories\ProductRepository;

class ProductForm extends FormRequest
{
    use MergesUploadedFiles;

    /**
     * Rules.
     *
     * @var array
     */
    protected $rules;

    /**
     * Create a new form request instance.
     *
     * @return void
     */
    public function __construct(
        protected ProductRepository $productRepository
    ) {}

    /**
     * Determine if the product is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        /**
         * A product deleted while its edit page was still open would otherwise
         * fatal here on a null instance rather than reporting it as gone.
         */
        try {
            $product = $this->productRepository->findOrFail($this->id);
        } catch (ModelNotFoundException $e) {
            report($e);

            throw new HttpResponseException(
                redirect()->route('admin.catalog.products.index')->with('error', trans('admin::app.catalog.products.no-longer-exists'))
            );
        }

        $this->rules = $product->getTypeInstance()->getTypeValidationRules();

        $this->rules['sku'] = ['required', 'unique:products,sku,'.$this->id, new Sku];
        $this->rules['status'] = ['boolean'];

        return $this->rules;
    }

    /**
     * Get custom attribute names for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        $position = 0;

        foreach (array_keys((array) $this->input('variants', [])) as $variantKey) {
            $attributes["variants.{$variantKey}.sku"] = trans('admin::app.catalog.products.index.variant-sku-label', ['position' => ++$position]);
        }

        return $attributes;
    }

    public function prepareForValidation()
    {
        $this->mergeUploadedFilesIntoInput();

        if (isset($this->uniqueFields['values.common.sku']) || isset($this->values['common']['sku'])) {
            $this->merge([
                'sku' => $this->values['common']['sku'],
            ]);
        }

        $this->merge([
            'status' => (int) $this->status,
        ]);
    }
}
