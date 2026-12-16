<?php

namespace Webkul\AiAgent\Chat;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\AiAgent\Services\BulkEnrichmentEstimator;

/** Inert native result data only: never authorization or executable tool instructions. */
class MessageDisplay
{
    /**
     * Extract and validate the inert display fields of a widget message.
     *
     * @param  array<string, mixed>  $message
     * @return array{result?: array<array-key, mixed>, product_url?: string, download_url?: string, _confirmed?: bool, action?: string, token_estimate?: array<string, int|bool|string>, proposals?: list<array<string, mixed>>, mutated?: bool}
     *
     * @throws ValidationException
     */
    public function normalize(array $message): array
    {
        $data = array_intersect_key($message, array_flip(['result', 'product_url', 'download_url', '_confirmed', 'action', 'token_estimate', 'proposals', 'mutated']));

        if (isset($data['result'])) {
            if (! is_array($data['result']) || strlen(json_encode($data['result'])) > 65536) {
                $this->invalid();
            }

            $nodes = 0;
            $this->value($data['result'], 0, $nodes);
        }

        foreach (['product_url', 'download_url'] as $field) {
            if (isset($data[$field]) && ! $this->safeUrl($data[$field], $field === 'product_url')) {
                $this->invalid();
            }
        }

        if (isset($data['mutated']) && ! is_bool($data['mutated'])) {
            $this->invalid();
        }

        if (isset($data['_confirmed']) && ! is_bool($data['_confirmed'])) {
            $this->invalid();
        }

        if (isset($data['action']) && (! is_string($data['action']) || ! preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $data['action']))) {
            $this->invalid();
        }

        if (isset($data['token_estimate'])) {
            $data['token_estimate'] = BulkEnrichmentEstimator::normalize($data['token_estimate']) ?? $this->invalid();
        }

        if (isset($data['proposals'])) {
            $data['proposals'] = $this->proposals($data['proposals']);
        }

        return array_filter($data, fn (mixed $value): bool => $value !== null);
    }

    /**
     * Display copies of approval cards; deciding them always goes back to the stored proposal.
     *
     * @return list<array<string, mixed>>
     */
    private function proposals(mixed $proposals): array
    {
        if (! is_array($proposals) || ! array_is_list($proposals) || count($proposals) > 20) {
            $this->invalid();
        }

        $nodes = 0;

        return array_map(function (mixed $proposal) use (&$nodes): array {
            if (! is_array($proposal)
                || ! Str::isUuid($proposal['id'] ?? null)
                || ! is_string($proposal['tool'] ?? null) || ! preg_match('/^[a-z0-9_]{1,100}$/', $proposal['tool'])
                || ! is_string($proposal['label'] ?? null) || mb_strlen($proposal['label']) > 200
                || ! is_array($proposal['arguments'] ?? [])
                || (isset($proposal['status']) && ! in_array($proposal['status'], ['pending', 'applied', 'rejected', 'failed', 'expired'], true))
                || (isset($proposal['message']) && (! is_string($proposal['message']) || mb_strlen($proposal['message']) > 1000))) {
                $this->invalid();
            }

            $arguments = $proposal['arguments'] ?? [];

            $this->value($arguments, 0, $nodes);

            return array_filter([
                'id'        => $proposal['id'],
                'tool'      => $proposal['tool'],
                'label'     => $proposal['label'],
                'arguments' => $arguments,
                'status'    => $proposal['status'] ?? null,
                'message'   => $proposal['message'] ?? null,
            ], fn (string|array|null $value): bool => $value !== null);
        }, $proposals);
    }

    private function value(mixed $value, int $depth, int &$nodes): void
    {
        if (++$nodes > 2048 || $depth > 8) {
            $this->invalid();
        }

        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if (strlen((string) $key) > 128 || in_array($key, ['__proto__', 'prototype', 'constructor'], true)) {
                    $this->invalid();
                }

                $this->value($child, $depth + 1, $nodes);
            }
        } elseif ((! is_null($value) && ! is_scalar($value)) || (is_string($value) && strlen($value) > 16384)) {
            $this->invalid();
        }
    }

    private function safeUrl(mixed $url, bool $product): bool
    {
        if (! is_string($url) || strlen($url) > 8192 || (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || preg_match('/[\x00-\x1f\x7f\\\\]/', rawurldecode($url)))) {
            return false;
        }

        if (str_starts_with($url, '/') && ! str_starts_with(rawurldecode($url), '//')) {
            return true;
        }

        $parts = parse_url($url);

        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (! $product) {
            return true;
        }

        $origin = parse_url(config('app.url'));

        return strtolower($parts['host']) === strtolower($origin['host'] ?? '') && $parts['scheme'] === ($origin['scheme'] ?? '') && ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80)) === ($origin['port'] ?? (($origin['scheme'] ?? '') === 'https' ? 443 : 80));
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['messages' => trans('ai-agent::app.common.invalid-data')]);
    }
}
