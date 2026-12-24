export function dropdownPlacement(field, panel, viewportHeight, maxHeight) {
    const above = field.top - Math.max(0, panel?.top ?? 0);
    const below = Math.min(viewportHeight, panel?.bottom ?? viewportHeight) - field.bottom;
    const openAbove = below < maxHeight && above > below;

    return {
        direction: openAbove ? 'above' : 'below',
        height: Math.max(0, Math.min(maxHeight, openAbove ? above : below)),
    };
}
