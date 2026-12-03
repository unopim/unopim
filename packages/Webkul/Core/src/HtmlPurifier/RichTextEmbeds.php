<?php

namespace Webkul\Core\HtmlPurifier;

/**
 * The embed sources rich text may frame, shared by the server purifier and the editor.
 */
class RichTextEmbeds
{
    /**
     * Rejects a source whose path holds a backslash, whitespace, or a plain or percent-encoded dot segment.
     */
    private const UNSAFE_PATH = '(?![^?#]*[\\\\\s\x00-\x1f])(?![^?#]*/(?:\.|\x252[eE]){1,2}(?:[/?#]|$))';

    /**
     * Configured embed URL prefixes, keeping only https ones with a host and no credentials.
     *
     * @return array<int, string>
     */
    public static function prefixes(): array
    {
        return array_values(array_filter(
            (array) config('rich_text.embed_url_prefixes', []),
            fn (mixed $prefix): bool => is_string($prefix)
                && str_starts_with($prefix, 'https://')
                && is_array($parts = parse_url($prefix))
                && ($parts['host'] ?? '') !== ''
                && ! isset($parts['user']) && ! isset($parts['pass']),
        ));
    }

    /**
     * Pattern an iframe source must match; with no prefix configured it matches nothing.
     *
     * A prefix that does not end in "/" must be followed by a path, query or fragment boundary,
     * so an origin-only prefix cannot be extended into a lookalike host.
     */
    public static function sourcePattern(): string
    {
        $prefixes = self::prefixes();

        if ($prefixes === []) {
            return '%^(?!)%';
        }

        $alternatives = array_map(
            fn (string $prefix): string => preg_quote($prefix, '%').(str_ends_with($prefix, '/') ? '' : '(?=[/?#]|$)'),
            $prefixes,
        );

        return '%^'.self::UNSAFE_PATH.'(?:'.implode('|', $alternatives).')%';
    }
}
