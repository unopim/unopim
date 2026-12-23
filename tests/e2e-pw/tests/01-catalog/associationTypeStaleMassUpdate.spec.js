const { test, expect } = require('../../utils/fixtures');
const { generateUid, navigateTo, searchInDataGrid } = require('../../utils/helpers');
const { xsrfToken } = require('../../utils/category-field-helpers');

for (const action of ['update', 'delete', 'mass-delete']) {
  test(`${action} on a deleted association type shows a not-found message and refreshes the grid`, async ({ adminPage }) => {
    const path = '/admin/catalog/association-types';
    const code = `qa_stale_at_${generateUid()}`;

    await navigateTo(adminPage, 'associationTypes');
    const headers = { 'X-XSRF-TOKEN': await xsrfToken(adminPage.context()) };
    const created = await adminPage.request.post(`${path}/create`, { headers, form: { code, status: '0' } });
    expect(created.url()).toMatch(/association-types\/edit\/\d+$/);
    const id = created.url().split('/').pop();

    await searchInDataGrid(adminPage, code);
    if (action !== 'delete') {
      await adminPage.locator(`label[for="mass_action_select_record_${id}"]`).click();
      await expect(adminPage.locator(`#mass_action_select_record_${id}`)).toBeChecked();
    }

    const deleted = await adminPage.request.delete(`${path}/${id}`, { headers });
    expect(deleted.status()).toBe(200);

    if (action === 'delete') {
      await adminPage.locator('div.row.grid').filter({ hasText: code }).locator('span[title="Delete"]').click();
    } else {
      await adminPage.getByRole('button', { name: 'Select Action' }).click();

      if (action === 'update') {
        await adminPage.getByText('Update Status', { exact: true }).hover();
        await adminPage.getByText('Enable', { exact: true }).click();
      } else {
        await adminPage.getByText('Delete', { exact: true }).click();
      }
    }

    const endpoint = action === 'delete' ? id : action === 'update' ? 'mass-update' : 'mass-delete';
    const response = adminPage.waitForResponse(res => res.url().endsWith(`${path}/${endpoint}`));
    await adminPage.getByRole('button', { name: /^(Agree|Delete)$/ }).click();

    expect((await response).status()).toBe(404);
    await expect(adminPage.getByText('Association type not found. Reload the page to see the current list.')).toBeVisible();
    await expect(adminPage.locator(`#mass_action_select_record_${id}`)).toHaveCount(0);
  });
}
