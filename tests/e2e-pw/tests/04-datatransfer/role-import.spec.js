const { test, expect } = require('../../utils/fixtures');
const { navigateTo, generateUid, clickSaveAndExpect, deleteImport } = require('../../utils/helpers');

async function createRoleImport(adminPage, code, filePath = 'assets/roles.csv') {
  await navigateTo(adminPage, 'imports');
  await adminPage.getByRole('link', { name: 'Create Import' }).click();
  await adminPage.getByRole('textbox', { name: 'Code' }).fill(code);
  
  await adminPage.locator('#import-type').locator('.multiselect__single, .multiselect__placeholder').first().click();
  await adminPage.getByRole('option', { name: 'Roles' }).locator('span').first().click();

  const fileInput = adminPage.locator('input[type="file"]').first();
  await fileInput.setInputFiles(filePath);
  
  await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
}

test.describe('Role Import Jobs', () => {
  test('Create Role Import and delete it', async ({ adminPage }) => {
    const uid = generateUid();
    const code = `role-imp-${uid}`;
    await createRoleImport(adminPage, code);

    await deleteImport(adminPage, code);
  });

  test('Create Role Import and run Import Now', async ({ adminPage }) => {
    const uid = generateUid();
    const code = `role-run-${uid}`;
    await createRoleImport(adminPage, code);

    await adminPage.getByRole('button', { name: 'Import Now' }).click();
    await expect(adminPage.locator('.overflow-hidden.box-shadow').getByText(/Job queued|Queued|Processing|Completed/i).first()).toBeVisible();

    await deleteImport(adminPage, code);
  });
});
