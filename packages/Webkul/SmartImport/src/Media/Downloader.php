<?php

namespace Webkul\SmartImport\Media;

use CurlHandle;
use CurlMultiHandle;
use Webkul\Webhook\Validators\SafeWebhookUrl;

/**
 * Downloads files from public addresses only.
 */
class Downloader
{
    protected const int REDIRECTS = 3;

    protected const int HOST_FAILURES = 5;

    /**
     * Files fetched at once, and the most kept in memory before they are stored.
     */
    public const int PARALLEL = 6;

    /**
     * Failed connections in a row, by host.
     *
     * @var array<string, int>
     */
    protected array $failures = [];

    /**
     * Answers fetched ahead, by address: status, redirect and content.
     *
     * @var array<string, array{0: int, 1: string, 2: string}>
     */
    protected array $fetched = [];

    /**
     * Kept between requests so a host is connected to once, not once per file.
     */
    protected ?CurlHandle $curl = null;

    protected ?CurlMultiHandle $multi = null;

    /**
     * Content at an address, or null. Every redirect is checked like the first address.
     */
    public function get(string $url): ?string
    {
        for ($hop = 0; $hop <= self::REDIRECTS; $hop++) {
            $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

            if (! $this->isPlain($url) || ($this->failures[$host] ?? 0) >= self::HOST_FAILURES) {
                return null;
            }

            $options = SafeWebhookUrl::pinnedHttpOptions($url);

            if ($options === null) {
                return null;
            }

            [$status, $redirect, $contents] = $this->fetched[$url] ?? $this->request($url, $options['curl']);

            unset($this->fetched[$url]);

            $this->failures[$host] = $status === 0 ? ($this->failures[$host] ?? 0) + 1 : 0;

            if ($status === 200) {
                return $contents === '' ? null : $contents;
            }

            if ($status < 300 || $status >= 400 || $redirect === '') {
                return null;
            }

            $url = $redirect;
        }

        return null;
    }

    /**
     * Addresses that cURL and PHP could read differently would escape the check of the host.
     */
    protected function isPlain(string $url): bool
    {
        return preg_match('~^https?://(?:[a-z0-9._-]+|\[[0-9a-f:.]+\])(?::\d+)?(?:[/?#][\x21-\x7E]*)?$~i', $url) === 1
            && ! str_contains($url, '\\');
    }

    /**
     * The pinned address only holds for a direct connection, so a proxy of the environment is never used:
     * it would resolve the host again by itself.
     *
     * @return array<int, string>
     */
    protected function direct(): array
    {
        return [CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*'];
    }

    /**
     * Fetch several addresses at once, so that get() answers from what was fetched. Each address is checked as get() checks it.
     *
     * @param  list<string>  $urls
     */
    public function prefetch(array $urls): void
    {
        $this->multi ??= curl_multi_init();
        curl_multi_setopt($this->multi, CURLMOPT_MAX_HOST_CONNECTIONS, self::PARALLEL);

        $handles = [];
        $contents = [];

        foreach (array_slice(array_unique($urls), 0, self::PARALLEL) as $url) {
            $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

            if (isset($this->fetched[$url]) || ! $this->isPlain($url) || ($this->failures[$host] ?? 0) >= self::HOST_FAILURES) {
                continue;
            }

            $options = SafeWebhookUrl::pinnedHttpOptions($url);

            if ($options === null) {
                continue;
            }

            $contents[$url] = '';
            $handles[$url] = curl_init();

            curl_setopt_array($handles[$url], $this->options($url, $options['curl'], $contents[$url]));
            curl_multi_add_handle($this->multi, $handles[$url]);
        }

        do {
            $state = curl_multi_exec($this->multi, $running);

            if ($running > 0) {
                curl_multi_select($this->multi, 1.0);
            }
        } while ($running > 0 && $state === CURLM_OK);

        foreach ($handles as $url => $handle) {
            $this->fetched[$url] = [
                (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL),
                curl_errno($handle) === 0 ? $contents[$url] : '',
            ];

            curl_multi_remove_handle($this->multi, $handle);
        }
    }

    /**
     * @param  array<int, mixed>  $pin
     * @return array{0: int, 1: string, 2: string}
     */
    protected function request(string $url, array $pin): array
    {
        $contents = '';

        $this->curl ??= curl_init();

        curl_reset($this->curl);
        curl_setopt_array($this->curl, $this->options($url, $pin, $contents));

        $isComplete = curl_exec($this->curl) !== false;
        $status = (int) curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);

        return [$status, (string) curl_getinfo($this->curl, CURLINFO_REDIRECT_URL), $isComplete ? $contents : ''];
    }

    /**
     * @param  array<int, mixed>  $pin
     * @return array<int, mixed>
     */
    protected function options(string $url, array $pin, string &$contents): array
    {
        $limit = (int) config('smart_import.limits.media_kilobytes') * 1024;

        return $pin + $this->direct() + [
            CURLOPT_URL            => $url,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => (int) config('smart_import.limits.media_seconds'),
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; UnoPim)',
            CURLOPT_WRITEFUNCTION  => function (CurlHandle $curl, string $chunk) use (&$contents, $limit): int {
                $contents .= $chunk;

                return strlen($contents) > $limit ? 0 : strlen($chunk);
            },
        ];
    }
}
