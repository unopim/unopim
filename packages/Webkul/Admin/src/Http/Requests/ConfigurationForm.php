<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Webkul\Admin\SystemSettings;

class ConfigurationForm extends FormRequest
{
    /**
     * Determine if the Configuration is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request: those declared on the
     * posted fields of the section being saved. As in the browser, a field without
     * `required` may be left empty and the limits of a number field apply to its value.
     *
     * @return array
     */
    public function rules()
    {
        $data = $this->validationData();

        return $this->declaredFields()
            ->filter(fn (array $field, string $code): bool => ! empty($field['validation'])
                && Arr::has($data, $code)
                && ! $this->keepsOrRemovesStoredValue($field, Arr::get($data, $code)))
            ->map(fn (array $field): array => [
                'nullable',
                ...$this->resolveRules($field['validation']),
                ...(($field['type'] ?? null) === 'number' ? ['numeric'] : []),
            ])
            ->all();
    }

    /**
     * Human-readable names for the declared fields, so the generated message reads
     * naturally instead of showing the raw dot-path. A title may end in a hint in
     * brackets, which is left out.
     *
     * @return array<string, string>
     */
    public function attributes()
    {
        return $this->declaredFields()
            ->map(fn (array $field): string => Str::before(trans($field['title'] ?? $field['name']), ' ('))
            ->all();
    }

    /**
     * The declared part of the input, expanded from dotted codes the way the
     * controllers build the payload they save, so both see the same values.
     *
     * @return array<string, mixed>
     */
    public function validationData()
    {
        $declared = $this->declaredFields()->keys();

        return Arr::undot(Arr::where(
            Arr::dot($this->all()),
            fn (mixed $value, string $code): bool => $declared->contains(
                fn (string $declaredCode): bool => str_starts_with($code.'.', $declaredCode.'.')
            )
        ));
    }

    /**
     * Fields declared for the section being saved, keyed by their config code: the
     * group of the system settings row, or the `config('core')` sections at or below
     * the configuration slugs (all of them when the route names none).
     *
     * @return Collection<string, array<string, mixed>>
     */
    protected function declaredFields(): Collection
    {
        if ($key = $this->route('key')) {
            $settings = app(SystemSettings::class);

            $sections = array_filter([$settings->formGroup($settings->find($key) ?? [])]);
        } else {
            $groupKey = implode('.', array_filter([
                $this->route('slug'),
                $this->route('slug2'),
                $this->route('section'),
            ]));

            $sections = array_filter((array) config('core'), fn (array $section): bool => isset($section['key'])
                && ($groupKey === '' || str_starts_with($section['key'].'.', $groupKey.'.')));
        }

        return collect($sections)->flatMap(
            fn (array $section): array => collect((array) ($section['fields'] ?? []))
                ->keyBy(fn (array $field): string => $section['key'].'.'.$field['name'])
                ->all()
        );
    }

    /**
     * Whether the posted value is no new value: the `delete` flag of a file or image,
     * or the mask an unchanged password field sends back.
     */
    protected function keepsOrRemovesStoredValue(array $field, mixed $value): bool
    {
        if (is_array($value)) {
            return isset($value['delete']);
        }

        return ($field['type'] ?? null) === 'password' && Str::isMatch('/^\*+$/', (string) $value);
    }

    /**
     * The declared rules as a list, with `ValidationRule` class names resolved.
     *
     * @return array<int, mixed>
     */
    protected function resolveRules(mixed $validation): array
    {
        return collect(is_array($validation) ? $validation : explode('|', (string) $validation))
            ->map(fn (mixed $rule): mixed => is_string($rule) && is_a($rule, ValidationRule::class, true) ? app($rule) : $rule)
            ->filter($this->runsOnServer(...))
            ->values()
            ->all();
    }

    /**
     * Whether Laravel can run the rule. An extension may declare one only the browser
     * knows, such as `max_value:10` or a bare `decimal`; it is reported and skipped
     * instead of failing every save of the section.
     */
    protected function runsOnServer(mixed $rule): bool
    {
        return ! is_string($rule) || rescue(function () use ($rule): bool {
            Validator::make(['value' => '1'], ['value' => [$rule]])->passes();

            return true;
        }, false);
    }
}
