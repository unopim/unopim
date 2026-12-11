const { test, expect } = require('../../utils/fixtures');

/** The default family is the one guaranteed to carry configurable attributes on a fresh install. */
const FAMILY_ID = 1;

/** This spec's own structure: saving the editor rewrites placements, so it never opens one another spec relies on. */
const STRUCTURE_CODE = 'e2e_variant_structure_editor';
const STRUCTURE_NAME = 'E2E Variant Structure Editor';

// Editor: common pool on the left, one card per variant level; axes pinned read-only, rest movable.
async function openOwnStructure(page) {
  // A save redirect can still be in flight, which aborts a competing goto.
  await page.waitForLoadState('domcontentloaded').catch(() => {});

  for (let attempt = 0; attempt < 3; attempt++) {
    const navigated = await page
      .goto(`/admin/catalog/attribute-families/edit/${FAMILY_ID}?variants=1`, { waitUntil: 'domcontentloaded' })
      .then(() => true)
      .catch(() => false);

    if (navigated) {
      break;
    }

    await page.waitForTimeout(1000);
  }

  const structureId = await ensureStructure(page);

  await page.goto(`/admin/catalog/attribute-families/edit/${FAMILY_ID}/variant-structures/${structureId}/edit`, { waitUntil: 'domcontentloaded' });

  await page.locator('[data-variant-level-card]').first().waitFor({ state: 'visible', timeout: 20000 });
}

/**
 * Make sure this spec's one-level structure exists on the family and return its id.
 * The save endpoint replaces the family's whole structure list, so the existing structures are
 * resubmitted alongside the new one rather than dropped.
 * The admin panel has no csrf-token meta tag; it relies on the encrypted `XSRF-TOKEN` cookie that
 * Laravel's VerifyCsrfToken decrypts from the `X-XSRF-TOKEN` header.
 */
async function ensureStructure(page) {
  const result = await page.evaluate(async ({ familyId, code, name }) => {
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
    const url = `/admin/catalog/attribute-families/edit/${familyId}/variant-structures`;
    const headers = {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': xsrf,
    };

    const list = async () => (await (await fetch(url, { headers })).json()).data ?? [];

    const existing = await list();

    const own = existing.find((structure) => structure.code === code);

    if (own) {
      return { status: 200, id: own.id };
    }

    const res = await fetch(url, {
      method: 'POST',
      headers,
      body: JSON.stringify({
        _method: 'PUT',
        structures: [
          ...existing.map(({ code: c, name: n, levels, axes, placements }) => ({ code: c, name: n, levels, axes, placements })),
          {
            code,
            name,
            levels: 1,
            axes: { level_1: ['color'] },
            placements: {},
          },
        ],
      }),
    });

    if (res.status >= 300) {
      return { status: res.status, body: await res.text() };
    }

    return { status: res.status, id: (await list()).find((structure) => structure.code === code)?.id };
  }, { familyId: FAMILY_ID, code: STRUCTURE_CODE, name: STRUCTURE_NAME });

  expect(result.status, `variant structure setup failed: ${result.body}`).toBeLessThan(300);
  expect(result.id, 'variant structure id missing after setup').toBeTruthy();

  return result.id;
}

test.describe('Variant structure editor', () => {
  test('renders one card per level and pins axis attributes read-only', async ({ adminPage }) => {
    test.setTimeout(90000);

    await openOwnStructure(adminPage);

    const levels = await adminPage.locator('.rounded-full', { hasText: /^Parent/ }).first().textContent();

    const cards = adminPage.locator('[data-variant-level-card]');

    // "Parent → Child" is one level, "Parent → Sub-parent → Child" is two.
    const expectedCards = /Sub-parent/i.test(levels || '') ? 2 : 1;

    await expect(cards).toHaveCount(expectedCards);

    const axisRow = adminPage.locator('[data-variant-level-card]').first().getByText('Axis', { exact: true }).first();

    await expect(axisRow).toBeVisible();

    // An axis has no drag handle and no remove button — it cannot leave its level.
    const axisRowContainer = axisRow.locator('xpath=ancestor::div[contains(@class, "grid-cols-[18px_minmax(0,1fr)_auto]")][1]');

    await expect(axisRowContainer.locator('.icon-drag')).toHaveCount(0);
    await expect(axisRowContainer.locator('.icon-cancel')).toHaveCount(0);
  });

  test('moves an attribute from common into a level and keeps it after save', async ({ adminPage }) => {
    test.setTimeout(120000);

    await openOwnStructure(adminPage);

    const card = adminPage.locator('[data-variant-level-card]').last();

    await card.getByRole('button', { name: /Move from Common/i }).click();

    const modal = adminPage.locator('.fixed').filter({ hasText: /Move to level/i }).first();

    await modal.waitFor({ state: 'visible', timeout: 10000 });

    const firstOption = modal.locator('button.grid').first();

    const movedLabel = (await firstOption.locator('span.block').first().textContent())?.trim();

    await firstOption.click();

    await modal.getByRole('button', { name: /^Move from Common$/i }).click();

    await expect(card.getByText(movedLabel, { exact: true }).first()).toBeVisible({ timeout: 10000 });

    await adminPage.getByRole('button', { name: /Save Variant/i }).click();

    await adminPage.waitForURL(new RegExp(`attribute-families/edit/${FAMILY_ID}`), { timeout: 30000 });

    await openOwnStructure(adminPage);

    const reopened = adminPage.locator('[data-variant-level-card]').last();

    await expect(reopened.getByText(movedLabel, { exact: true }).first()).toBeVisible({ timeout: 15000 });
  });
});
