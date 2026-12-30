const { test, expect } = require('@playwright/test');
const { xsrfToken } = require('../utils/category-field-helpers');

const PANEL = '.fixed[data-section-id="datagrid-filter-categories"]';

const pinAgenticPim = (page, isOpen) => page.addInitScript((open) => {
  sessionStorage.setItem('agenting_pim_state', JSON.stringify({ isOpen: open }));
}, isOpen);

const AGENTIC_PIM_TOGGLE = 'input[name="general[magic_ai][agentic_pim][enabled]"][type="checkbox"]';

/**
 * The chat widget (and its `.ap-panel`) is only injected server-side when
 * `general.magic_ai.agentic_pim.enabled` is on, so the stacking test needs it
 * flipped on for its own run and restored to whatever it found afterwards.
 *
 * The settings page bundles every Magic AI group into one form, and an unrelated
 * required field elsewhere on it can silently fail native form-validation on
 * submit — so this posts the single field directly to the same store route the
 * form itself targets, rather than driving the giant shared form through the UI.
 */
const setAgenticPimEnabled = async (page, enabled) => {
  await page.goto('/admin/magic-ai/settings');
  await page.waitForLoadState('networkidle');

  const checkbox = page.locator(AGENTIC_PIM_TOGGLE);
  await expect(checkbox).toHaveCount(1);

  if (await checkbox.isChecked() === enabled) {
    return;
  }

  const token = await page.locator('input[name="_token"]').first().getAttribute('value');

  const response = await page.request.post(page.url(), {
    form: {
      _token: token,
      'general[magic_ai][agentic_pim][enabled]': enabled ? '1' : '0',
    },
  });

  expect(response.ok()).toBeTruthy();
};

const topmostAtPanelCentre = (page) => page.evaluate((sel) => {
  const panel = document.querySelector(sel);

  if (! panel) {
    return 'panel-missing';
  }

  const box = panel.getBoundingClientRect();
  const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

  if (! hit) {
    return 'nothing-hit';
  }

  return panel.contains(hit) ? 'panel' : (hit.className || hit.tagName);
}, PANEL);

const openCategoryFilterPanel = async (page) => {
  const filterToggle = page.locator('.icon-filter').first();
  await expect(filterToggle).toBeVisible({ timeout: 60_000 });
  await filterToggle.click();

  const drawer = page.locator('[data-drawer-panel]');
  await expect(drawer).toBeVisible();
  await expect(page.locator('[data-datagrid-filter]').first()).toBeVisible({ timeout: 60_000 });

  const toggle = page.locator('[data-open-tree-panel]');

  if (! await toggle.count()) {
    await drawer.getByRole('button', { name: 'Add Filter' }).click();
    await drawer.locator('input[placeholder="Search..."]').fill('categor');

    const option = drawer.locator('p.cursor-pointer', { hasText: /^Categories$/ }).first();
    await expect(option).toBeVisible({ timeout: 60_000 });
    await option.click();
  }

  if (! await toggle.isVisible()) {
    await page.locator('[data-datagrid-filter]:has([data-open-tree-panel]) [data-filter-toggle]').click();
  }

  await expect(toggle).toBeVisible();
  await toggle.click();

  await expect(page.locator(PANEL)).toBeVisible();
};

test.describe('datagrid filter category panel stacking', { tag: '@global-state' }, () => {
  test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
  });

  test('the category panel is reachable above the filter drawer', async ({ page }) => {
    await pinAgenticPim(page, false);
    await page.goto('/admin/catalog/products');

    await openCategoryFilterPanel(page);

    await expect.poll(() => topmostAtPanelCentre(page)).toBe('panel');
  });

  test('a category stays selectable in the panel', async ({ page }) => {
    await pinAgenticPim(page, false);
    await page.goto('/admin/catalog/products');

    await openCategoryFilterPanel(page);

    const checkbox = page.locator(`${PANEL} input[type="checkbox"]`).first();
    await expect(checkbox).toHaveCount(1);

    const id = await checkbox.getAttribute('id');
    await page.locator(`${PANEL} label[for="${id}"]`).click();

    await expect(checkbox).toBeChecked();
  });

  test('the panel stays reachable while the Agentic PIM panel is docked', async ({ page }) => {
    await page.goto('/admin/magic-ai/settings');
    await page.waitForLoadState('networkidle');

    const wasEnabled = await page.locator(AGENTIC_PIM_TOGGLE).isChecked();

    await setAgenticPimEnabled(page, true);

    try {
      await pinAgenticPim(page, true);
      await page.goto('/admin/catalog/products');

      await expect(page.locator('.ap-panel')).toBeVisible({ timeout: 60_000 });

      await openCategoryFilterPanel(page);

      await expect.poll(() => topmostAtPanelCentre(page)).toBe('panel');
    } finally {
      await setAgenticPimEnabled(page, wasEnabled);
    }
  });
});

/**
 * Seeds a throwaway child under the installer's root category (id 1) so the
 * root renders as an expandable branch even on an empty database.
 */
const seedRootChild = async (page, code) => {
  await page.goto('/admin/catalog/categories', { waitUntil: 'load' });

  const response = await page.request.post('/admin/catalog/categories/create', {
    headers: { 'X-XSRF-TOKEN': await xsrfToken(page.context()) },
    form: { code, parent_id: '1', panel: '1' },
  });

  const match = response.url().match(/[?&]category=(\d+)/);

  if (! match) {
    throw new Error(`Seeding category "${code}" failed: HTTP ${response.status()} at ${response.url()}`);
  }

  return Number(match[1]);
};

const deleteSeededCategory = async (page, id) => {
  if (! id) {
    return;
  }

  await page.request.delete(`/admin/catalog/categories/edit/${id}`, {
    headers: { 'X-XSRF-TOKEN': await xsrfToken(page.context()) },
  }).catch(() => {});
};

test.describe('datagrid filter category tree labels', { tag: '@global-state' }, () => {
  test('the folder icon explains and toggles selecting a whole branch', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await pinAgenticPim(page, false);

    let childId = null;

    try {
      childId = await seedRootChild(page, `icon_label_${Date.now()}`);

      await page.goto('/admin/catalog/products');
      await openCategoryFilterPanel(page);

      const folder = page.locator(`${PANEL} i.icon-folder[role="button"]`).first();
      await expect(folder).toHaveAttribute('title', /^Select .+ and all its subcategories$/);
      await expect(folder).toHaveAttribute('aria-label', /^Select .+ and all its subcategories$/);

      const toggle = page.locator(PANEL).getByRole('button', { name: 'Show or hide' }).first();
      await expect(toggle).toHaveAttribute('title', 'Show or hide');
      const expanded = await toggle.getAttribute('aria-expanded');
      await toggle.press('Enter');
      await expect(toggle).toHaveAttribute('aria-expanded', String(expanded !== 'true'));
      await toggle.press('Space');
      await expect(toggle).toHaveAttribute('aria-expanded', expanded);

      await folder.click();

      await expect(folder).toHaveAttribute('title', /^Deselect .+ and all its subcategories$/);
    } finally {
      await deleteSeededCategory(page, childId);
    }
  });

  test('the filter drawer close control is labelled', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await pinAgenticPim(page, false);
    await page.goto('/admin/catalog/products');

    const filterToggle = page.locator('.icon-filter').first();
    await expect(filterToggle).toBeVisible({ timeout: 60_000 });
    await filterToggle.click();

    const drawer = page.locator('[data-drawer-panel]');
    await expect(drawer).toBeVisible();
    const close = drawer.getByRole('button', { name: 'Close', exact: true });
    await expect(close).toBeVisible();
    await expect(close).toHaveAttribute('title', 'Close');
    await close.focus();
    await page.keyboard.press('Enter');
    await expect(drawer).toBeHidden();
  });
});
