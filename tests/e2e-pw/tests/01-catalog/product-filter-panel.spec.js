const { test, expect } = require('../../utils/fixtures');
const { navigateTo, waitForAppReady, openFilterDrawer: clickFilterToggle } = require('../../utils/helpers');

async function openFilterDrawer(adminPage) {
  await navigateTo(adminPage, 'products');
  await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
  await adminPage.reload({ waitUntil: 'networkidle' });
  await clickFilterToggle(adminPage);
}

async function addFilter(adminPage, label) {
  await adminPage.getByRole('button', { name: 'Add Filter' }).click();
  await adminPage.locator('.max-h-48.overflow-auto p').filter({ hasText: new RegExp(`^${label}$`) }).first().click();
}

function filterLabels(adminPage) {
  return adminPage.evaluate(() =>
    [...document.querySelectorAll('[data-datagrid-filter] [data-filter-name]')]
      .map((label) => label.textContent.trim())
      .filter(Boolean));
}

test.describe('Product DataGrid filter panel', () => {

  test('Every filter collapses to a label and a summary of its value', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    expect(await filterLabels(adminPage)).toContain('SKU');

    // An unset filter shows its "All" state, and the editor stays collapsed.
    await expect(adminPage.locator('[data-datagrid-filter="sku"] [data-filter-summary]')).toBeVisible();
    await expect(adminPage.locator('[data-datagrid-filter="sku"] [data-filter-summary]')).toHaveText('All');
    await expect(adminPage.locator('[data-datagrid-filter="sku"] input')).toBeHidden();
  });

  test('Clicking a row opens only that filter\'s editor', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    await adminPage.locator('[data-datagrid-filter="attribute_family"] [data-filter-toggle]').click();

    await expect(adminPage.locator('[data-datagrid-filter="attribute_family"] [data-filter-toggle]'))
      .toHaveAttribute('aria-expanded', 'true');

    await adminPage.locator('[data-datagrid-filter="type"] [data-filter-toggle]').click();

    await expect(adminPage.locator('[data-datagrid-filter="attribute_family"] [data-filter-toggle]'))
      .toHaveAttribute('aria-expanded', 'false');
  });

  test('Every default filter, including sku, can be removed', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    expect(await filterLabels(adminPage)).toEqual([
      'SKU',
      'Parent',
      'Attribute Family',
      'Type',
      'Categories',
      'Created At',
      'Updated At',
    ]);

    for (const index of ['parent', 'attribute_family', 'type', 'categories', 'created_at', 'updated_at']) {
      await adminPage.locator(`[data-datagrid-filter="${index}"] [data-remove-filter]`).click();
    }

    expect(await filterLabels(adminPage)).toEqual(['SKU']);

    await adminPage.locator('[data-datagrid-filter="sku"] [data-remove-filter]').click();

    expect(await filterLabels(adminPage)).toEqual([]);
  });

  test('A removed grid filter goes back into the Add Filter list', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    await adminPage.locator('[data-datagrid-filter="type"] .icon-cancel').click();

    await adminPage.getByRole('button', { name: 'Add Filter' }).click();

    await expect(
      adminPage.locator('.max-h-48.overflow-auto p').filter({ hasText: /^Type$/ })
    ).toBeVisible();
  });

  test('The picker offers the property filters kept out of the panel', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    await adminPage.getByRole('button', { name: 'Add Filter' }).click();

    for (const label of ['Status', 'ID', 'Completeness']) {
      await expect(
        adminPage.locator('.max-h-48.overflow-auto p').filter({ hasText: new RegExp(`^${label}$`) })
      ).toBeVisible();
    }
  });

  test('Picked filters keep the order they were added in', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    await addFilter(adminPage, 'Status');
    await addFilter(adminPage, 'Completeness');
    await addFilter(adminPage, 'ID');

    expect(await filterLabels(adminPage)).toEqual([
      'SKU',
      'Parent',
      'Attribute Family',
      'Type',
      'Categories',
      'Created At',
      'Updated At',
      'Status',
      'Completeness',
      'ID',
    ]);
  });

  test('Applying a filter from a later page returns to the first page', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await adminPage.reload({ waitUntil: 'networkidle' });

    const nextPage = adminPage.getByRole('button', { name: /next page/i });

    await nextPage.click();
    await adminPage.waitForLoadState('networkidle');
    await nextPage.click();
    await adminPage.waitForLoadState('networkidle');

    await clickFilterToggle(adminPage);
    await addFilter(adminPage, 'Status');

    // Picking a filter from "Add Filter" expands its editor immediately.
    await expect(adminPage.locator('[data-datagrid-filter="status"] [data-filter-toggle]'))
      .toHaveAttribute('aria-expanded', 'true');
    await adminPage.locator('[data-datagrid-filter="status"] .icon-chevron-down').last().click();
    await adminPage.getByRole('listitem').filter({ hasText: /^True$/ }).first().click();
    await adminPage.locator('.primary-button').filter({ hasText: 'Apply' }).click();
    await adminPage.waitForLoadState('networkidle');

    await expect(adminPage.locator('input[aria-label*="Page" i]').first()).toHaveValue('1');
    await expect(adminPage.getByText('No Records Available.')).toHaveCount(0);
  });

  test('Operator and value share a row so the panel stays short', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    await addFilter(adminPage, 'Completeness');

    const block = adminPage.locator('[data-attribute-filter="completeness"]');

    const [operator, value] = await Promise.all([
      block.locator('[data-filter-operator]').boundingBox(),
      block.locator('[data-filter-value]').boundingBox(),
    ]);

    expect(Math.abs(operator.y - value.y)).toBeLessThan(4);
    expect(value.x).toBeGreaterThan(operator.x + operator.width - 4);
  });

  test('The categories filter narrows the grid and keeps the picked category selected', async ({ adminPage }) => {
    await openFilterDrawer(adminPage);

    const totalBefore = await adminPage.locator('#app').getByText(/\d+ Results?/).first().innerText();

    await adminPage.locator('[data-datagrid-filter="categories"] [data-filter-toggle]').click();
    await adminPage.locator('[data-datagrid-filter="categories"] [data-open-tree-panel]').click();

    const panel = adminPage.locator('[data-section-id="datagrid-filter-categories"]');
    const firstOption = panel.locator('label:has(input[type="checkbox"])').first();

    await firstOption.waitFor();
    await firstOption.click();

    await panel.locator('[data-filter-panel-done]').click();

    await adminPage.locator('.primary-button').filter({ hasText: 'Apply' }).click();
    await adminPage.waitForLoadState('networkidle');

    await expect(adminPage.locator('#app').getByText(/\d+ Results?/).first()).not.toHaveText(totalBefore);

    await clickFilterToggle(adminPage);

    const categoriesToggle = adminPage.locator('[data-datagrid-filter="categories"] [data-filter-toggle]');
    await expect(categoriesToggle).toContainText('1 selected');

    await categoriesToggle.click();

    await expect(adminPage.locator('[data-datagrid-filter="categories"] [data-open-tree-panel]'))
      .toContainText('1 selected');
  });
});

test.describe('Product DataGrid saved filters', () => {

  /** Workers share the database, so each one owns a differently named saved filter. */
  const FILTER_NAME = `E2E saved filter ${process.env.TEST_PARALLEL_INDEX ?? '0'}`;

  async function openSavedFilters(adminPage) {
    await adminPage.locator('[data-grid-views]').click();
  }

  async function deleteSavedFilter(adminPage) {
    await openSavedFilters(adminPage);

    const row = adminPage.locator('[data-grid-view]').filter({ hasText: FILTER_NAME });

    if (await row.count()) {
      await row.first().locator('[data-delete-view]').click();
      await adminPage.getByRole('button', { name: 'Delete' }).click();
      await adminPage.waitForTimeout(500);
    }

    await openSavedFilters(adminPage);
  }

  async function applyStatusFilter(adminPage) {
    await clickFilterToggle(adminPage);

    if (await adminPage.locator('[data-datagrid-filter="status"]').count() === 0) {
      // Picking a filter from "Add Filter" expands its editor immediately.
      await addFilter(adminPage, 'Status');
    } else {
      await adminPage.locator('[data-datagrid-filter="status"] [data-filter-toggle]').click();
    }

    await expect(adminPage.locator('[data-datagrid-filter="status"] [data-filter-toggle]'))
      .toHaveAttribute('aria-expanded', 'true');
    await adminPage.locator('[data-datagrid-filter="status"] .icon-chevron-down').last().click();
    await adminPage.getByRole('listitem').filter({ hasText: /^True$/ }).first().click();
    await adminPage.locator('.primary-button').filter({ hasText: 'Apply' }).click();
    await adminPage.waitForLoadState('networkidle');
  }

  test.afterEach(async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await deleteSavedFilter(adminPage);
  });

  test('Offers to save only once the filters differ from what is stored', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await adminPage.reload({ waitUntil: 'networkidle' });

    await openSavedFilters(adminPage);
    await expect(adminPage.locator('[data-save-filter-form]')).toHaveCount(0);
    await expect(adminPage.locator('[data-clear-filters]')).toBeVisible();
    await openSavedFilters(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);
    await expect(adminPage.locator('[data-save-filter-form]')).toBeVisible();
  });

  test('Clearing drops every applied filter', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await adminPage.reload({ waitUntil: 'load' });
    await waitForAppReady(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);

    /**
     * Other workers add and delete products meanwhile, so the unfiltered total is read
     * from the refresh the clear triggers rather than from a count taken before filtering.
     */
    const refreshed = adminPage.waitForResponse((response) => response.request().method() === 'GET'
      && ['xhr', 'fetch'].includes(response.request().resourceType())
      && new URL(response.url()).pathname.endsWith('/catalog/products'));
    await adminPage.locator('[data-clear-filters]').click();
    const response = await refreshed;

    expect(decodeURIComponent(response.url())).not.toContain('[status]');

    const { meta } = await response.json();
    await expect(adminPage.locator('#app').getByText(/\d+ Results?/).first()).toHaveText(new RegExp(`^${meta.total} Results?$`));

    await clickFilterToggle(adminPage);

    await expect(adminPage.locator('[data-datagrid-filter="status"] [data-filter-summary]')).toHaveText('All');
  });

  test('Clear All keeps the filter drawer open while refreshing the grid in place', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await adminPage.reload({ waitUntil: 'load' });
    await waitForAppReady(adminPage);

    await applyStatusFilter(adminPage);
    await clickFilterToggle(adminPage);

    const url = adminPage.url();
    let navigated = false;
    adminPage.on('framenavigated', (frame) => {
      if (frame === adminPage.mainFrame()) {
        navigated = true;
      }
    });

    const clear = adminPage.locator('[data-clear-all-filters]');
    const isGridRequest = (request) => request.method() === 'GET'
      && ['xhr', 'fetch'].includes(request.resourceType())
      && new URL(request.url()).pathname.endsWith('/catalog/products');

    let releaseRefresh;
    const allowRefresh = new Promise(resolve => { releaseRefresh = resolve; });
    await adminPage.route(/\/catalog\/products(?:\?|$)/, async (route) => {
      if (isGridRequest(route.request())) {
        await allowRefresh;
      }

      await route.continue();
    });

    const refreshed = adminPage.waitForResponse(response => isGridRequest(response.request()));
    const requested = adminPage.waitForRequest(isGridRequest);

    try {
      await clear.click();
      const request = await requested;
      expect(decodeURIComponent(request.url())).not.toContain('[status]');

      await expect(clear).toBeVisible();
      await expect(clear).toBeDisabled();
      await expect(adminPage.locator('.table-responsive').getByText('SKU', { exact: true }).first()).toBeVisible();
    } finally {
      releaseRefresh();
    }

    const response = await refreshed;
    const { meta } = await response.json();
    await expect(adminPage.locator('#app').getByText(/\d+ Results?/).first()).toHaveText(new RegExp(`^${meta.total} Results?$`));
    await expect(adminPage).toHaveURL(url);
    await expect(clear).toBeVisible();

    const status = adminPage.locator('[data-datagrid-filter="status"]');
    await status.locator('[data-filter-toggle]').click();
    await expect(status.locator('[data-filter-summary]')).toBeVisible();
    await expect(status.locator('[data-filter-summary]')).toHaveText('All');
    expect(navigated).toBe(false);
  });

  test('Apply refreshes the grid in place without navigating or replacing rows with placeholders', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await adminPage.reload({ waitUntil: 'load' });
    await waitForAppReady(adminPage);

    const url = adminPage.url();
    let navigated = false;
    adminPage.on('framenavigated', (frame) => {
      if (frame === adminPage.mainFrame()) {
        navigated = true;
      }
    });

    await clickFilterToggle(adminPage);

    if (await adminPage.locator('[data-datagrid-filter="status"]').count() === 0) {
      await addFilter(adminPage, 'Status');
    } else {
      await adminPage.locator('[data-datagrid-filter="status"] [data-filter-toggle]').click();
    }

    await adminPage.locator('[data-datagrid-filter="status"] .icon-chevron-down').last().click();
    await adminPage.getByRole('listitem').filter({ hasText: /^True$/ }).first().click();

    const isGridRequest = (request) => request.method() === 'GET'
      && ['xhr', 'fetch'].includes(request.resourceType())
      && new URL(request.url()).pathname.endsWith('/catalog/products');

    let releaseRefresh;
    const allowRefresh = new Promise(resolve => { releaseRefresh = resolve; });
    await adminPage.route(/\/catalog\/products(?:\?|$)/, async (route) => {
      if (isGridRequest(route.request())) {
        await allowRefresh;
      }

      await route.continue();
    });

    const refreshed = adminPage.waitForResponse(response => isGridRequest(response.request()));
    const requested = adminPage.waitForRequest(isGridRequest);

    try {
      await adminPage.locator('.primary-button').filter({ hasText: 'Apply' }).click();
      const request = await requested;
      expect(decodeURIComponent(request.url())).toContain('[status]');

      await expect(adminPage.locator('.datagrid-toolbar')).toBeVisible();
      await expect(adminPage.locator('.table-responsive').getByText('SKU', { exact: true }).first()).toBeVisible();
    } finally {
      releaseRefresh();
    }

    const response = await refreshed;
    const { meta } = await response.json();
    await expect(adminPage.locator('#app').getByText(/\d+ Results?/).first()).toHaveText(new RegExp(`^${meta.total} Results?$`));
    await expect(adminPage).toHaveURL(url);
    expect(navigated).toBe(false);
  });

  test('Deleting a saved filter asks for confirmation first', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await deleteSavedFilter(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-view-name]').fill(FILTER_NAME);
    await adminPage.locator('[data-save-view]').click();
    await adminPage.waitForTimeout(1000);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-grid-view]').filter({ hasText: FILTER_NAME }).locator('[data-delete-view]').click();

    await expect(adminPage.getByText('Are you sure you want to delete?')).toBeVisible();

    await adminPage.getByRole('button', { name: 'Cancel' }).click();
    await adminPage.waitForTimeout(500);

    await openSavedFilters(adminPage);

    await expect(adminPage.locator('[data-grid-view]').filter({ hasText: FILTER_NAME })).toHaveCount(1);
  });

  test('Absorbs a hand-edited filter into the applied saved filter', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await deleteSavedFilter(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-view-name]').fill(FILTER_NAME);
    await adminPage.locator('[data-save-view]').click();
    await adminPage.waitForTimeout(1000);

    await expect(adminPage.locator('[data-grid-views]')).toContainText(FILTER_NAME);

    await clickFilterToggle(adminPage);
    await adminPage.locator('[data-datagrid-filter="type"] [data-filter-toggle]').click();
    await adminPage.locator('[data-datagrid-filter="type"] .icon-chevron-down').last().click();
    await adminPage.getByRole('listitem').filter({ hasText: /^Simple$/ }).first().click();
    await adminPage.locator('.primary-button').filter({ hasText: 'Apply' }).click();
    await adminPage.waitForLoadState('networkidle');

    await expect(adminPage.locator('[data-grid-views]')).toContainText(FILTER_NAME);

    await expect.poll(async () => {
      const views = await adminPage.request.get('/admin/catalog/products/grid-views', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      }).then((res) => res.json());

      return views.views
        .find((view) => view.name === FILTER_NAME)
        ?.payload?.filters?.some((filter) => filter.index === 'type');
    }).toBe(true);

    await openSavedFilters(adminPage);

    await expect(adminPage.locator('[data-grid-view]').filter({ hasText: FILTER_NAME })).toHaveClass(/font-medium/);
    await expect(adminPage.locator('[data-save-filter-form]')).toHaveCount(0);
  });

  test('Marks the applied filter and keeps it selected across a reload', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await deleteSavedFilter(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-view-name]').fill(FILTER_NAME);
    await adminPage.locator('[data-save-view]').click();
    await adminPage.waitForTimeout(1000);

    await adminPage.reload({ waitUntil: 'networkidle' });

    await expect(adminPage.locator('[data-grid-views]')).toContainText(FILTER_NAME);

    await openSavedFilters(adminPage);

    await expect(adminPage.locator('[data-grid-view]').filter({ hasText: FILTER_NAME })).toHaveClass(/font-medium/);
    await expect(adminPage.locator('[data-save-filter-form]')).toHaveCount(0);
    await expect(adminPage.locator('[data-clear-filters]')).toBeVisible();
  });

  test('Searches through the saved filters', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await deleteSavedFilter(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-view-name]').fill(FILTER_NAME);
    await adminPage.locator('[data-save-view]').click();
    await adminPage.waitForTimeout(1000);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-view-search]').fill('no-such-filter');
    await adminPage.waitForTimeout(700);

    await expect(adminPage.locator('[data-grid-view]')).toHaveCount(0);

    await adminPage.locator('[data-view-search]').fill(FILTER_NAME);
    await adminPage.waitForTimeout(700);

    await expect(adminPage.locator('[data-grid-view]')).toHaveCount(1);
  });

  test('Saves the current filters and restores them on a later visit', async ({ adminPage }) => {
    await navigateTo(adminPage, 'products');
    await deleteSavedFilter(adminPage);

    await applyStatusFilter(adminPage);

    await openSavedFilters(adminPage);
    await adminPage.locator('[data-view-name]').fill(FILTER_NAME);
    await adminPage.locator('[data-save-view]').click();
    await adminPage.waitForTimeout(1000);

    await navigateTo(adminPage, 'products');
    await adminPage.evaluate(() => localStorage.removeItem('datagrids'));
    await adminPage.reload({ waitUntil: 'load' });
    await waitForAppReady(adminPage);

    await openSavedFilters(adminPage);

    // Other workers add and delete products meanwhile, so counts are not
    // comparable over time; assert on the request the restored view sends.
    const [restored] = await Promise.all([
      adminPage.waitForResponse((response) => new URL(response.url()).pathname === '/admin/catalog/products'
        && response.request().resourceType() === 'xhr'),
      adminPage.locator('[data-grid-view]').filter({ hasText: FILTER_NAME }).first().click(),
    ]);

    expect(decodeURIComponent(restored.url())).toContain('filters[status]');

    await expect(adminPage.locator('[data-grid-views]')).toContainText(FILTER_NAME);

    await clickFilterToggle(adminPage);

    await expect(adminPage.locator('[data-datagrid-filter="status"] [data-filter-summary]')).toHaveText('True');
  });
});
