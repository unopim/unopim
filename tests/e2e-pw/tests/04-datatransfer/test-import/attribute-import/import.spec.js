const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, clickSaveAndExpect } = require('../../../../utils/helpers');

async function createAttributeImport(adminPage, code) {
    await navigateTo(adminPage, 'imports');
    await adminPage.getByRole('link', { name: 'Create Import' }).click();
    await adminPage.getByRole('textbox', { name: 'Code' }).click();
    await adminPage.getByRole('textbox', { name: 'Code' }).fill(code);
    await adminPage.locator('#import-type').getByRole('combobox').locator('div').filter({ hasText: 'Categories' }).click();
    await adminPage.getByRole('option', { name: 'Attributes' }).locator('span').first().click();
    const fileInput = adminPage.locator('input[type="file"]').first();
    const path = require('path');
    const assetPath = path.join(__dirname, '../../../../assets/attributes.csv');
    await fileInput.setInputFiles(assetPath);
    await clickSaveAndExpect(adminPage, 'Save changes', /Import created successfully/i);
}

test.describe('Attribute_Import', () => {
    test('Create Attribute_Import', async ({ adminPage }, testInfo) => {
        await createAttributeImport(adminPage, 'attribute_create_' + testInfo.workerIndex + '_' + testInfo.retry);
    });

    test('Delete Attribute_Import', async ({ adminPage }, testInfo) => {
        const code = 'attribute_delete_' + testInfo.workerIndex + '_' + testInfo.retry;
        await createAttributeImport(adminPage, code);
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('textbox', { name: 'Search' }).fill(code);
        await adminPage.keyboard.press('Enter');
        const row = adminPage.locator('.row').filter({ has: adminPage.getByText(code, { exact: true }) });
        await row.locator('[title="Delete"]').click();
        const response = adminPage.waitForResponse(res => res.request().method() === 'DELETE' && res.url().includes('/imports/'));
        await adminPage.getByRole('button', { name: 'Delete', exact: true }).click();
        expect((await response).ok()).toBeTruthy();
        await expect(adminPage.getByText(/Import deleted successfully/i)).toBeVisible();
        await expect(row).toHaveCount(0);
    });
});
