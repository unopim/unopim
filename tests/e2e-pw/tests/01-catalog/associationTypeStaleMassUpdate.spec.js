const { test, expect } = require('../../utils/fixtures');
const { generateUid, navigateTo, searchInDataGrid } = require('../../utils/helpers');
const { xsrfToken } = require('../../utils/category-field-helpers');

const path = '/admin/catalog/association-types';

async function prepareStaleRow(adminPage, selectRow = false) {
  const code = `qa_stale_at_${generateUid()}`;

  await navigateTo(adminPage, 'associationTypes');
  const headers = { 'X-XSRF-TOKEN': await xsrfToken(adminPage.context()) };
  const created = await adminPage.request.post(`${path}/create`, { headers, form: { code, status: '0' } });
  expect(created.url()).toMatch(/association-types\/edit\/\d+$/);
  const id = created.url().split('/').pop();

  await searchInDataGrid(adminPage, code);
  if (selectRow) {
    await adminPage.locator(`label[for="mass_action_select_record_${id}"]`).click();
    await expect(adminPage.locator(`#mass_action_select_record_${id}`)).toBeChecked();
  }

  const deleted = await adminPage.request.delete(`${path}/${id}`, { headers });
  expect(deleted.status()).toBe(200);

  return { code, id };
}

test('edit on a deleted association type renders the first 404 without a document request', async ({ adminPage }) => {
  const { code, id } = await prepareStaleRow(adminPage);
  const gridUrl = adminPage.url();
  const editPath = `${path}/edit/${id}`;
  const requests = [];
  adminPage.on('request', request => {
    if (new URL(request.url()).pathname === editPath) {
      requests.push(request.resourceType());
    }
  });

  const response = adminPage.waitForResponse(res => new URL(res.url()).pathname === editPath);
  await adminPage.locator('div.row.grid').filter({ hasText: code }).locator('span[title="Edit"]').click();

  expect((await response).status()).toBe(404);
  await expect(adminPage.getByText('404 Page Not Found', { exact: true })).toBeVisible();
  await expect(adminPage).toHaveURL(editPath);
  expect(requests).toEqual(['fetch']);

  await adminPage.getByRole('button', { name: 'Go Back' }).click();
  await expect(adminPage).toHaveURL(gridUrl);
  await expect(adminPage.getByRole('button', { name: 'Create Association Type' })).toBeVisible();
});

for (const action of ['update', 'delete', 'mass-delete']) {
  test(`${action} on a deleted association type shows a not-found message and refreshes the grid`, async ({ adminPage }) => {
    const { code, id } = await prepareStaleRow(adminPage, action !== 'delete');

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
    await expect(adminPage.getByText('Association type not found.', { exact: true })).toBeVisible();
    await expect(adminPage.locator(`#mass_action_select_record_${id}`)).toHaveCount(0);
  });
}
