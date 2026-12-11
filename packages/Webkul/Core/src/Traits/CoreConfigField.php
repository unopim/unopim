<?php

namespace Webkul\Core\Traits;

use Illuminate\Support\Str;

trait CoreConfigField
{
    /**
     * Laravel to Vee Validation mappings.
     *
     * @var array
     */
    protected $veeValidateMappings = [
        'min'    => 'min_value',
        'in'     => 'one_of',
        'not_in' => 'not_one_of',
    ];

    /**
     * Get name field for forms in configuration page.
     *
     * @param  string  $key
     */
    public function getNameField($key): string
    {
        $nameField = '';

        foreach (explode('.', $key) as $key => $field) {
            $nameField .= $key === 0 ? $field : '['.$field.']';
        }

        return $nameField;
    }

    /**
     * Get validations for forms in configuration page.
     *
     * `nullable` is a Laravel-only modifier with no vee-validate rule registered
     * for it, so it is dropped here rather than forwarded to the frontend. Rule names
     * are mapped one by one to their vee-validate names; `max` on a number field becomes
     * `max_value`, since vee-validate's `max` checks length; `in` and `not_in` stay
     * server-side on select fields, whose client value is the option object.
     *
     * @return string
     */
    public function getValidations(array $field)
    {
        $field['validation'] ??= '';

        if (is_array($field['validation'])) {
            $field['validation'] = implode('|', array_filter(
                $field['validation'],
                fn ($rule): bool => is_string($rule) && $rule !== 'nullable' && ! class_exists($rule)
            ));
        }

        $optionField = in_array($field['type'] ?? null, ['select', 'multiselect'], true);

        $numberField = ($field['type'] ?? null) === 'number';

        return collect(explode('|', (string) $field['validation']))
            ->reject(fn (string $rule): bool => $optionField && in_array(explode(':', $rule, 2)[0], ['in', 'not_in'], true))
            ->map(function (string $rule) use ($numberField): string {
                [$name, $parameters] = array_pad(explode(':', $rule, 2), 2, null);

                $name = $numberField && $name === 'max' ? 'max_value' : ($this->veeValidateMappings[$name] ?? $name);

                return $parameters === null ? $name : $name.':'.$parameters;
            })
            ->implode('|');
    }

    /**
     * Get value from repositories, if developer wants to do.
     *
     * @return mixed
     */
    public function getValueByRepository(array $field)
    {
        if (isset($field['repository'])) {
            [$class, $method] = Str::parseCallback($field['repository']);

            return resolve($class)->$method();
        }

        return null;
    }

    /**
     * Whether a config field should render. A field may carry a `visible`
     * callback (a `Class@method` string returning bool) to gate itself on
     * runtime state; fields without one always render. Kept a string rather
     * than a closure so `config:cache` can still serialize the config.
     */
    public function isFieldVisible(array $field): bool
    {
        if (! isset($field['visible'])) {
            return true;
        }

        [$class, $method] = Str::parseCallback($field['visible']);

        return (bool) resolve($class)->$method();
    }

    /**
     * The field's default value, resolved from its `default_repository` callback when it has one.
     */
    public function getDefaultValue(array $field): mixed
    {
        if (isset($field['default_repository'])) {
            [$class, $method] = Str::parseCallback($field['default_repository']);

            return resolve($class)->$method();
        }

        return $field['default_value'] ?? null;
    }

    /**
     * The value that overrides the field from outside the database, read from the
     * config key named by the field's `locked_by` option (typically mapped from an
     * environment variable), or null when nothing overrides it.
     */
    public function getLockedValue(array $field): mixed
    {
        if (empty($field['locked_by'])) {
            return null;
        }

        $value = config((string) $field['locked_by']);

        return $value === null || $value === '' ? null : $value;
    }

    /**
     * Whether the field is overridden from outside the database, so it is shown
     * read-only and a save never overwrites it.
     */
    public function isLocked(array $field): bool
    {
        return $this->getLockedValue($field) !== null;
    }

    /**
     * Get dependent field or value based on arguments.
     *
     * @param  string  $fieldOrValue
     * @return string
     */
    public function getDependentFieldOrValue(array $field, $fieldOrValue = 'field')
    {
        $depends = explode(':', $field['depends']);

        return $fieldOrValue === 'field'
            ? current($depends) : end($depends);
    }

    /**
     * Get dependent field options.
     *
     * @param  array  $dependentValues
     */
    public function getDependentFieldOptions(array $field, $dependentValues): string|array
    {
        if (
            empty($field['options'])
            || ! $dependentValues
        ) {
            return '';
        }

        $options = [];

        foreach ($dependentValues as $key => $result) {
            $options[] = [
                'title' => $result,
                'value' => $key,
            ];
        }

        return $options;
    }

    /**
     * Get channel/locale indicator for form fields. So, that form fields can be detected,
     * whether it is channel based or locale based or both.
     *
     * @param  string  $channel
     * @param  string  $locale
     */
    public function getChannelLocaleInfo(array $field, $channel, $locale): string
    {
        $info = [];

        if (! empty($field['channel_based'])) {
            $info[] = $channel;
        }

        if (! empty($field['locale_based'])) {
            $info[] = $locale;
        }

        return empty($info) ? '' : '['.implode(' - ', $info).']';
    }
}
