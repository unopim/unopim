<?php

namespace Webkul\SmartImport\Media;

/**
 * What a cell refers to: links, file names or an image written out as text.
 */
class References
{
    /**
     * Split a cell into the references to be resolved for its product.
     *
     * @return list<string>
     */
    public static function in(string $value): array
    {
        $value = trim($value);

        if (preg_match('~^data:image/~i', $value)) {
            return [$value];
        }

        $found = [];

        foreach (preg_split('/\s*[\n|]\s*/', $value) ?: [] as $line) {
            if (preg_match_all('~(?:https?:)?//[^\s"\'<>()]+(?:\([^\s"\'<>()]*\)[^\s"\'<>()]*)*~i', (string) preg_replace('~[,;]\s*(?=(?:https?:)?//)~i', ' ', $line), $links)) {
                array_push($found, ...array_map(fn (string $link): string => rtrim($link, ',;'), $links[0]));

                continue;
            }

            array_push($found, ...preg_split('/\s*[,;]\s*/', $line) ?: []);
        }

        return array_values(array_unique(array_filter($found, fn (string $entry): bool => $entry !== '')));
    }

    /**
     * Whether the reference is a web address.
     */
    public static function isLink(string $reference): bool
    {
        return preg_match('~^(https?:)?//~i', $reference) === 1;
    }

    /**
     * Address to download, for links that show a page about the file.
     */
    public static function address(string $link): string
    {
        $address = str_starts_with($link, '//') ? "https:{$link}" : $link;

        foreach (config('smart_import.media.links', []) as $pattern => $replacement) {
            $address = (string) preg_replace($pattern, $replacement, $address);
        }

        return (string) preg_replace_callback('/[^\x21-\x7E]+/', fn (array $match): string => rawurlencode($match[0]), $address);
    }
}
