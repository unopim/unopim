const { test, expect } = require('@playwright/test');

/**
 * Filters set in the drawer can be saved from the drawer itself, next to the
 * save form the saved filters dropdown keeps offering.
 */

const GRID_URL = '/admin/catalog/products';

const FILTERED_URL = `${GRID_URL}?filters[type][]=simple`;

const token = async (page) => decodeURIComponent(
  (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN')?.value ?? ''
);

const openDrawer = async (page) => {
  await page.locator('[data-grid-filter]').first().click();

  await expect(page.locator('[data-clear-all-filters]').first()).toBeVisible();
};

test.describe('datagrid filter drawer save', () => {
  test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => localStorage.removeItem('datagrids'));
  });

  test('hides the save button while no filter is applied', async ({ page }) => {
    await page.goto(GRID_URL);
    await page.waitForLoadState('networkidle');

    await openDrawer(page);

    await expect(page.locator('[data-drawer-open-save-filter]')).toHaveCount(0);
  });

  test('saves the applied filters as a saved filter from the drawer', async ({ page }) => {
    const name = `PW drawer ${Date.now().toString(36)}`;

    await page.goto(FILTERED_URL);
    await page.waitForLoadState('networkidle');

    await openDrawer(page);

    await page.locator('[data-drawer-open-save-filter]').click();

    const field = page.locator('[data-drawer-view-name]');

    await expect(page.locator('[data-drawer-save-view]')).toBeDisabled();

    await field.fill(name);

    const saved = page.waitForResponse(
      (res) => res.url().includes('/grid-views') && res.request().method() === 'POST'
    );

    await page.locator('[data-drawer-save-view]').click();

    const response = await saved;

    expect(response.ok()).toBeTruthy();

    const view = (await response.json()).view;

    expect(view.name).toBe(name);
    expect(JSON.stringify(view.payload)).toContain('simple');

    await expect(page.locator('[data-grid-views]').first()).toContainText(name);

    await page.request.delete(`/admin/catalog/products/grid-views/${view.id}`, {
      headers: { 'X-XSRF-TOKEN': await token(page), 'X-Requested-With': 'XMLHttpRequest' },
    });
  });
});
