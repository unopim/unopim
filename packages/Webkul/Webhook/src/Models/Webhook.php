<?php

namespace Webkul\Webhook\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Webkul\HistoryControl\Contracts\HistoryAuditable;
use Webkul\HistoryControl\Interfaces\PresentableHistoryInterface;
use Webkul\HistoryControl\Traits\HistoryTrait;
use Webkul\Webhook\Presenters\WebhookPresenter;

#[Fillable([
    'name',
    'url',
    'is_active',
    'events',
    'secret',
    'headers',
    'extra',
])]
#[Table(name: 'webhooks')]
class Webhook extends Model implements HistoryAuditable, PresentableHistoryInterface
{
    use HistoryTrait {
        transformAudit as protected transformHistoryAudit;
    }

    public const string MASKED_VALUE = '••••••••';

    protected $auditExclude = ['secret'];

    protected $historyTags = ['webhooks'];

    public $timestamps = true;

    public static function getPresenters(): array
    {
        return [
            'common' => WebhookPresenter::class,
        ];
    }

    public function getPrimaryModelIdForHistory(): int
    {
        return $this->id;
    }

    /**
     * Mask custom header values and URL credentials before they reach the audit trail, keeping header names and readable URL parts.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function transformAudit(array $data): array
    {
        $data = $this->transformHistoryAudit($data);

        foreach (['old_values', 'new_values'] as $bucket) {
            if (is_array($data[$bucket] ?? null)) {
                $data[$bucket] = static::maskAuditValues($data[$bucket]);
            }
        }

        return $data;
    }

    /**
     * Mask the header values and URL credentials in one set of audited values.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function maskAuditValues(array $values): array
    {
        if (isset($values['headers'])) {
            $values['headers'] = static::maskHeaders($values['headers']);
        }

        if (isset($values['url'])) {
            $values['url'] = static::maskUrl($values['url']);
        }

        return $values;
    }

    /**
     * Replace every value in a header map with a mask; any other non-empty value is masked whole.
     */
    public static function maskHeaders(mixed $headers): mixed
    {
        if (is_array($headers)) {
            return array_map(fn (): string => self::MASKED_VALUE, $headers);
        }

        if (! is_string($headers) || $headers === '') {
            return $headers;
        }

        $decoded = json_decode($headers, true);

        if (! is_array($decoded)) {
            return self::MASKED_VALUE;
        }

        return json_encode(array_map(fn (): string => self::MASKED_VALUE, $decoded), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Mask everything in a URL that can carry a credential: userinfo, every path segment, every query value and the fragment.
     *
     * Scheme, host, port and query keys stay readable. A string that is not an absolute URL is masked whole.
     */
    public static function maskUrl(mixed $url): mixed
    {
        if (! is_string($url)) {
            return $url;
        }

        if (! preg_match('#^([a-z][a-z0-9+.-]*://)([^/?\#]*@)?([^/?\#]*)([^?\#]*)(\?[^\#]*)?(\#.*)?$#is', $url, $parts)) {
            return self::MASKED_VALUE;
        }

        return $parts[1]
            .(($parts[2] ?? '') !== '' ? self::MASKED_VALUE.'@' : '')
            .$parts[3]
            .preg_replace('#[^/]+#', self::MASKED_VALUE, $parts[4])
            .static::maskQuery($parts[5] ?? '')
            .static::maskFragment($parts[6] ?? '');
    }

    /**
     * Mask a non-empty URL fragment whole, since it can carry a token.
     */
    protected static function maskFragment(string $fragment): string
    {
        return in_array($fragment, ['', '#'], true) ? $fragment : '#'.self::MASKED_VALUE;
    }

    /**
     * Mask every value of a query string, keeping its keys; an item without a key is masked whole.
     */
    protected static function maskQuery(string $query): string
    {
        if ($query === '' || $query === '?') {
            return $query;
        }

        $items = array_map(
            fn (string $item): string => match (true) {
                $item === ''               => '',
                str_contains($item, '=')   => strstr($item, '=', true).'='.self::MASKED_VALUE,
                default                    => self::MASKED_VALUE,
            },
            explode('&', substr($query, 1)),
        );

        return '?'.implode('&', $items);
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'events'    => 'array',
            'headers'   => 'array',
            'extra'     => 'array',
        ];
    }

    /**
     * Whether this webhook is subscribed to the given event key.
     *
     * Read through getAttribute(): a bare $this->events matches Rector's
     * Laravel rename of the legacy Model::$events property and gets rewritten
     * to $dispatchesEvents, which silently empties the subscription list.
     */
    public function subscribesTo(string $event): bool
    {
        return in_array($event, (array) $this->getAttribute('events'), true);
    }
}
