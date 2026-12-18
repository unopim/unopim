/**
 * Whether the URL, resolved against the base, points to the same origin as the
 * base. Unparsable input counts as another origin, so callers fall back to a
 * full page load instead of an ajax visit.
 */
export function isSameOrigin(url, base) {
    try {
        return new URL(url, base).origin === new URL(base).origin;
    } catch {
        return false;
    }
}
