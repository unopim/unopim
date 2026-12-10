<?php

namespace Webkul\SmartImport\Media;

use Webkul\Webhook\Validators\SafeWebhookUrl;

/**
 * Downloads files from public addresses only.
 */
class Downloader
{
    protected const int REDIRECTS = 3;

    protected const int HOST_FAILURES = 5;

    /**
     * Failed connections in a row, by host.
     *
     * @var array<string, int>
     */
    protected array $failures = [];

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

            [$status, $redirect, $contents] = $this->request($url, $options['curl']);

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
     * @param  array<int, mixed>  $pin
     * @return array{0: int, 1: string, 2: string}
     */
    protected function request(string $url, array $pin): array
    {
        $limit = (int) config('smart_import.limits.media_kilobytes') * 1024;
        $contents = '';

        $curl = curl_init($url);

        curl_setopt_array($curl, $pin + [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => (int) config('smart_import.limits.media_seconds'),
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; UnoPim)',
            CURLOPT_WRITEFUNCTION  => function ($curl, string $chunk) use (&$contents, $limit): int {
                $contents .= $chunk;

                return strlen($contents) > $limit ? 0 : strlen($chunk);
            },
        ]);

        $isComplete = curl_exec($curl) !== false;
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        return [$status, (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL), $isComplete ? $contents : ''];
    }
}
