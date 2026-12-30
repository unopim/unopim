<?php

namespace Webkul\Core\Repositories;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Core\Contracts\CoreConfig;
use Webkul\Core\Eloquent\Repository;
use Webkul\Core\Traits\CoreConfigField;

class CoreConfigRepository extends Repository
{
    use CoreConfigField;

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return CoreConfig::class;
    }

    public function create(array $data): void
    {
        Event::dispatch('core.configuration.save.before');

        $channel = $locale = null;

        // Strip scope keys even when null, else a null channel/locale reaches array-typed recursiveArray() and fatals.
        if (array_key_exists('locale', $data) || array_key_exists('channel', $data)) {
            $locale = ($data['locale'] ?? null) ?: null;
            $channel = ($data['channel'] ?? null) ?: null;

            unset($data['locale'], $data['channel']);
        }

        foreach ($data as $method => $fieldData) {
            $recursiveData = $this->recursiveArray($fieldData, $method);

            foreach ($recursiveData as $fieldName => $value) {
                $field = core()->getConfigField($fieldName);

                if ($field && $this->isLocked($field)) {
                    continue;
                }

                // Fall back to default_value, else empty string so explicitly cleared fields are persisted.
                if ($value === null) {
                    $value = isset($field['default_value']) && $field['default_value'] !== '' ? $field['default_value'] : '';
                }

                if (($field['type'] ?? null) === 'password' && is_string($value) && preg_match('/^\*+$/', $value)) {
                    $original = core()->getConfigData($fieldName);

                    if ($original !== null) {
                        $value = $original;
                    }
                }

                if (is_array($value) && ! isset($value['delete'])) {
                    $value = implode(',', $value);
                }

                if (($field['type'] ?? null) === 'password' && is_string($value)) {
                    $stored = (string) $this->model->where('code', $fieldName)->value('value');

                    $value = $value !== '' && $this->isEncryptedPayload($stored) && $this->decryptSecret($stored) === $value
                        ? $stored
                        : $this->encryptSecret($value);
                }

                $coreConfigValue = $this->model->where('code', $fieldName)->get();

                if (request()->hasFile($fieldName)) {
                    $value = request()->file($fieldName)->store('configuration');
                }

                if (count($coreConfigValue) === 0) {
                    parent::create([
                        'code'         => $fieldName,
                        'value'        => $value,
                        'locale_code'  => $locale,
                        'channel_code' => $channel,
                    ]);
                } else {
                    foreach ($coreConfigValue as $coreConfig) {
                        if (request()->hasFile($fieldName)) {
                            Storage::delete($coreConfig['value']);
                        }

                        if (isset($value['delete'])) {
                            parent::delete($coreConfig['id']);
                        } else {
                            parent::update([
                                'code'         => $fieldName,
                                'value'        => $value,
                                'locale_code'  => $locale,
                                'channel_code' => $channel,
                            ], $coreConfig->id);
                        }
                    }
                }
            }
        }

        Event::dispatch('core.configuration.save.after');
    }

    /**
     * Encrypt a password-type value for storage; an empty value stays empty.
     */
    public function encryptSecret(string $value): string
    {
        return $value === '' ? '' : Crypt::encryptString($value);
    }

    /**
     * Plain value of a stored password-type setting. A value saved before
     * secrets were encrypted is returned as is, and a payload that no longer
     * decrypts, for example after an APP_KEY change, reads as empty instead of
     * handing the ciphertext on as the secret.
     */
    public function decryptSecret(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return $stored;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return $this->isEncryptedPayload($stored) ? '' : $stored;
        }
    }

    /**
     * Whether the value has the shape of a Laravel encryption payload.
     */
    public function isEncryptedPayload(string $value): bool
    {
        $payload = json_decode((string) base64_decode($value, true), true);

        return is_array($payload) && isset($payload['iv'], $payload['value'], $payload['mac']);
    }

    /**
     * Codes of every password-type field declared in config('core').
     *
     * @return array<int, string>
     */
    public function passwordFieldCodes(): array
    {
        $codes = [];

        foreach ((array) config('core') as $section) {
            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (($field['type'] ?? null) === 'password' && isset($section['key'], $field['name'])) {
                    $codes[] = $section['key'].'.'.$field['name'];
                }
            }
        }

        return $codes;
    }

    /**
     * Search configuration.
     *
     * @param  array  $items
     * @param  string  $searchTerm
     */
    public function search($items, $searchTerm, $path = []): array
    {
        $results = [];

        foreach ($items as $configuration) {
            $title = trans($configuration['title'] ?? ($configuration['name'] ?? ''));

            if (
                stripos($title, $searchTerm) !== false
                && count($path)
            ) {
                $queryParam = isset($path[1]) ? $path[1]['key'] : $configuration['key'];

                $results[] = [
                    'title' => implode(' > ', [...Arr::pluck($path, 'title'), $title]),
                    'url'   => route('admin.configuration.edit', Str::replace('.', '/', $queryParam)),
                ];
            }

            if (
                ! empty($configuration['children'])
                || ! empty($configuration['fields'])
            ) {
                $children = empty($configuration['children'])
                    ? $configuration['fields']
                    : $configuration['children'];

                $tempPath = array_merge($path, [[
                    'key'   => $configuration['key'] ?? null,
                    'title' => trans($configuration['name'] ?? ''),
                ]]);

                $results = array_merge($results, $this->search($children, $searchTerm, $tempPath));
            }
        }

        return $results;
    }

    /**
     * Flatten submitted fields while preserving values declared as arrays.
     *
     * @param  string  $method
     * @return array
     */
    public function recursiveArray(array $formData, $method)
    {
        $fields = [];

        foreach (['core', 'system_settings'] as $registry) {
            foreach (config($registry, []) as $group) {
                foreach ($group['fields'] ?? [] as $field) {
                    $fields[$group['key'].'.'.$field['name']] = true;
                }
            }
        }

        return $this->flattenFields($formData, $method, $fields);
    }

    /**
     * Stop at declared fields so list values retain their configuration key.
     */
    private function flattenFields(array $formData, string $method, array $fields): array
    {
        $data = [];

        foreach ($formData as $name => $value) {
            $path = $method.'.'.$name;

            if (is_array($value) && ! isset($fields[$path])) {
                $data += $this->flattenFields($value, $path, $fields);
            } elseif (str_contains($method, '.') || isset($fields[$path])) {
                $data[$path] = $value;
            }
        }

        return $data;
    }

    /**
     * Return dimension of the array.
     *
     * @param  array  $array
     * @return int
     */
    public function countDim($array): int|float
    {
        if (is_array(reset($array))) {
            return $this->countDim(reset($array)) + 1;
        }

        return 1;
    }
}
