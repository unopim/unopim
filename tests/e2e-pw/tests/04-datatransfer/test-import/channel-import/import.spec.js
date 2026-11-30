const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, generateUid, clickSaveAndExpect, findDataGridRow } = require('../../../../utils/helpers');

/**
 * Helper: Create a channel import job with given code and file.
 */
async function createChannelImport(adminPage, code, filePath = 'assets/channels.csv') {
    await navigateTo(adminPage, 'imports');
    await adminPage.getByRole('link', { name: 'Create Import' }).click();
    await adminPage.getByRole('textbox', { name: 'Code' }).fill(code);

    await adminPage.locator('#import-type').getByRole('combobox').locator('div').filter({ hasText: 'categories' }).click();
    await adminPage.getByRole('option', { name: 'Channels' }).locator('span').first().click();

    const fileInput = adminPage.locator('input[type="file"]').first();
    await fileInput.setInputFiles(filePath);
    await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
}

/**
 * Helper: Delete an import job by code via search + delete action.
 */
async function deleteImport(adminPage, code) {
    await navigateTo(adminPage, 'imports');
    const itemRow = await findDataGridRow(adminPage, code);
    await itemRow.getByTitle('Delete', { exact: true }).click();
    await adminPage.getByRole('button', { name: 'Delete' }).click();
    await expect(adminPage.locator('#app').getByText(/Import deleted successfully/i)).toBeVisible({ timeout: 20000 });
}

test.describe('UnoPim Channel Import Jobs', () => {

    test('Create Channel Import and run Import Now', async ({ adminPage }) => {
        const uid = generateUid();
        const code = `chan-imp-${uid}`;

        await createChannelImport(adminPage, code);

        await expect(adminPage.getByRole('button', { name: 'Import Now' })).toBeVisible();

        await adminPage.getByRole('button', { name: 'Import Now' }).click();
        await expect(adminPage.locator('.overflow-hidden.box-shadow').getByText(/Job queued|Queued|Processing|Completed/i).first()).toBeVisible();

        await deleteImport(adminPage, code);
    });

    test('Search finds a channel import job by code', async ({ adminPage }) => {
        const uid = generateUid();
        const code = `search-chan-${uid}`;

        await createChannelImport(adminPage, code);

        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('textbox', { name: 'Search' }).fill(code);
        await adminPage.keyboard.press('Enter');
        await adminPage.waitForLoadState('domcontentloaded');
        await expect(adminPage.locator('#app').getByText(code, { exact: true })).toBeVisible();

        await deleteImport(adminPage, code);
    });

    test('Channel import job row shows Edit, Delete, and Import actions', async ({ adminPage }) => {
        const uid = generateUid();
        const code = `actions-chan-${uid}`;

        await createChannelImport(adminPage, code);

        await navigateTo(adminPage, 'imports');
        const itemRow = await findDataGridRow(adminPage, code);

        await itemRow.getByTitle('Import', { exact: true }).click();
        await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/imports\/import/);
        await adminPage.goBack();
        await adminPage.waitForLoadState('domcontentloaded');

        const itemRow2 = await findDataGridRow(adminPage, code);
        await itemRow2.getByTitle('Edit', { exact: true }).click();
        await expect(adminPage).toHaveURL(/\/admin\/data-transfer\/imports\/edit/);
        await adminPage.goBack();
        await adminPage.waitForLoadState('domcontentloaded');

        await deleteImport(adminPage, code);
    });
});
