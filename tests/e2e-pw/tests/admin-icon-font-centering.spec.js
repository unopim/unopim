const { test, expect } = require('@playwright/test');

/**
 * Every admin icon glyph must sit in the middle of its box. A wrong left side
 * bearing in the icon font once pulled all of them a few pixels to the left.
 */

test('draws every admin icon glyph centred in its box', async ({ page }) => {
  await page.goto('/admin/dashboard');
  await page.waitForLoadState('networkidle');

  const offsets = await page.evaluate(async () => {
    await document.fonts.ready;

    const rules = [...document.styleSheets].flatMap((sheet) => {
      try {
        return [...sheet.cssRules];
      } catch {
        return [];
      }
    });

    const glyphs = rules
      .filter((rule) => /^\.icon-[\w-]+::?before$/.test(rule.selectorText ?? ''))
      .map((rule) => ({ name: rule.selectorText.split(':')[0], glyph: rule.style.content.replace(/"/g, '') }))
      .filter(({ glyph }) => glyph && glyph !== 'none');

    const size = 48;
    const canvas = document.createElement('canvas');

    canvas.width = canvas.height = size * 2;

    const context = canvas.getContext('2d', { willReadFrequently: true });

    context.font = `${size}px unopim-admin`;

    return glyphs.map(({ name, glyph }) => {
      context.clearRect(0, 0, canvas.width, canvas.height);

      const metrics = context.measureText(glyph);

      context.fillText(glyph, size / 2, size / 2 + metrics.fontBoundingBoxAscent);

      const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;

      let left = Infinity;
      let right = -1;

      for (let y = 0; y < canvas.height; y++) {
        for (let x = 0; x < canvas.width; x++) {
          if (pixels[(y * canvas.width + x) * 4 + 3] > 40) {
            left = Math.min(left, x);
            right = Math.max(right, x);
          }
        }
      }

      return { name, offset: right < 0 ? 0 : (left + right) / 2 - (size / 2 + metrics.width / 2) };
    });
  });

  expect(offsets.length).toBeGreaterThan(40);

  expect(offsets.filter(({ offset }) => Math.abs(offset) > 2)).toEqual([]);
});
