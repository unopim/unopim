const { test, expect } = require('../../utils/fixtures');
const { navigateTo, generateUid, searchInDataGrid } = require('../../utils/helpers');
const { xsrfToken, seedDisabledCategoryField } = require('../../utils/category-field-helpers');

const NOT_FOUND = 'Category field not found. It may have been deleted, please refresh the page.';

/**
 * Delete the field the way a second tab would, without touching the open grid.
 */
async function deleteFieldElsewhere(page, id) {
  const response = await page.request.delete(`/admin/catalog/category-fields/edit/${id}`, {
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': await xsrfToken(page.context()),
    },
  });

  expect(response.ok()).toBeTruthy();
}

/**
 * Seed a field, filter the grid to it and tick its row, as tab A does before tab B deletes it.
 */
async function selectStaleField(page) {
  const code = `qa_stale_cf_${generateUid()}`;
  const id = await seedDisabledCategoryField(page, code);

  await navigateTo(page, 'categoryFields');
  await searchInDataGrid(page, code);

  await page.locator(`label[for="mass_action_select_record_${id}"]`).click();
  await expect(page.locator(`#mass_action_select_record_${id}`)).toBeChecked();

  await deleteFieldElsewhere(page, id);

  return { id, code };
}

/**
 * A category field deleted in another tab must answer a mass action with a
 * not-found message and drop out of the grid, never a server error.
 */
test.describe('Category field deleted in another tab', () => {
  test.setTimeout(120000);

  test('mass deleting a stale field shows not found and refreshes the grid', async ({ adminPage }) => {
    const { code } = await selectStaleField(adminPage);

    const response = adminPage.waitForResponse(
      (res) => res.request().method() === 'POST' && res.url().includes('/category-fields/mass-delete'),
    );

    await adminPage.getByRole('button', { name: 'Select Action' }).click();
    await adminPage.getByText('Delete', { exact: true }).first().click();
    await adminPage.getByRole('button', { name: 'Delete', exact: true }).last().click();

    expect((await response).status()).toBe(404);

    await expect(adminPage.locator('#app').getByText(NOT_FOUND)).toBeVisible();
    await expect(adminPage.locator('#app').getByText(code, { exact: true })).toHaveCount(0, { timeout: 15000 });
  });

  test('mass updating the status of a stale field shows not found and refreshes the grid', async ({ adminPage }) => {
    const { code } = await selectStaleField(adminPage);

    const response = adminPage.waitForResponse(
      (res) => res.request().method() === 'POST' && res.url().includes('/category-fields/mass-update'),
    );

    await adminPage.getByRole('button', { name: 'Select Action' }).click();
    await adminPage.getByText('Update Status', { exact: true }).hover();
    await adminPage.getByText('Enable', { exact: true }).click();
    await adminPage.getByRole('button', { name: 'Agree', exact: true }).click();

    expect((await response).status()).toBe(404);

    await expect(adminPage.locator('#app').getByText(NOT_FOUND)).toBeVisible();
    await expect(adminPage.locator('#app').getByText(code, { exact: true })).toHaveCount(0, { timeout: 15000 });
  });
});
