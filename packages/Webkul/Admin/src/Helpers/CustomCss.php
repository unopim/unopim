<?php

namespace Webkul\Admin\Helpers;

class CustomCss
{
    /**
     * Core config key holding the admin custom CSS.
     */
    public const CONFIG_CODE = 'general.content.custom_scripts.custom_css';

    /**
     * Maximum accepted length, sized so the sanitized value fits a text column.
     */
    public const MAX_LENGTH = 15000;

    /**
     * Matches @import and functions able to load a remote resource.
     */
    protected const EXTERNAL_PATTERN = '/@import\b|(?<![\w-])(?:url|src|image-set|-webkit-image-set|image)(?=\s*\()/i';

    /**
     * Get the stored custom CSS, sanitized for output inside a style element.
     */
    public function get(): string
    {
        return $this->sanitize(core()->getConfigData(self::CONFIG_CODE));
    }

    /**
     * Make a CSS string safe to print inside a style element.
     *
     * Legacy values were stored with their own style wrapper, so those tags are
     * dropped. Any remaining "<" is replaced with its CSS escape, which renders
     * the same inside CSS strings but can never open "</style" in HTML.
     * Reject the whole stylesheet if it can load an external resource.
     */
    public function sanitize(mixed $css): string
    {
        if (! is_string($css) || ! mb_check_encoding($css, 'UTF-8')) {
            return '';
        }

        $css = preg_replace('#</?style\b[^>]*>#i', '', $css) ?? '';

        $css = str_replace("\0", '', $css);

        $tokens = preg_replace(
            <<<'REGEX'
~\\\\[^\r\n](*SKIP)(*F)|/\*[^*]*\*+(?:[^/*][^*]*\*+)*/|"(?:[^"\\\\\r\n\f]++|\\\\(?:\r\n|.))*+"|'(?:[^'\\\\\r\n\f]++|\\\\(?:\r\n|.))*+'~s
REGEX,
            ' ',
            $css
        );

        if ($tokens === null) {
            return '';
        }

        $decoded = $this->decodeEscapes($tokens);

        if (preg_match(self::EXTERNAL_PATTERN, $tokens) !== 0 || $decoded === '' || preg_match(self::EXTERNAL_PATTERN, $decoded) !== 0) {
            return '';
        }

        return trim(str_replace('<', '\3c ', $css));
    }

    /**
     * Resolve CSS backslash escapes so obfuscated names can be detected.
     *
     * Line breaks are normalised first, as the CSS tokenizer does, so a CRLF
     * after a hex escape is consumed as one terminator instead of leaving a
     * stray LF that splits the decoded name.
     */
    protected function decodeEscapes(string $css): string
    {
        $css = str_replace(["\r\n", "\r", "\f"], "\n", $css);

        $css = preg_replace_callback(
            '/\\\\([0-9a-f]{1,6})\s?/i',
            fn (array $m): string => mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '',
            $css
        ) ?? '';

        return preg_replace('/\\\\(.)/su', '$1', $css) ?? '';
    }
}
