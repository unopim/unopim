const { test, expect } = require('../../../../utils/fixtures');
const { navigateTo, findDataGridRow } = require('../../../../utils/helpers');

test.describe('Attribute_Options_Import', () => {

    test('Create Attribute_Options_Import', async ({ adminPage }) => {
        await navigateTo(adminPage, 'imports');
        await adminPage.getByRole('link', { name: 'Create Import' }).click();
        await adminPage.getByRole('textbox', { name: 'Code' }).click();
        await adminPage.getByRole('textbox', { name: 'Code' }).fill('Attribute_Options_Import');
        await adminPage.locator('#import-type').locator('.multiselect__single, .multiselect__placeholder').first().click();
        await adminPage.getByRole('option', { name: 'Attribute Options' }).locator('span').first().click();
        const fileInput = adminPage.locator('input[type="file"][name="file"]');
        const path = require('path');
        const assetPath = path.join(__dirname, '../../../../assets/attribute-options.csv');
        await fileInput.setInputFiles(assetPath);
        await adminPage.getByRole('button', { name: 'Save changes' }).click();
        await expect(adminPage.locator('#app').getByText(/Import created successfully/i)).toBeVisible({ timeout: 15000 });
    });

    test('Delete Attribute_Options_Import', async ({ adminPage }) => {
        await navigateTo(adminPage, 'imports');
        const itemRow = await findDataGridRow(adminPage, 'Attribute_Options_Import');
        await itemRow.getByTitle('Delete', { exact: true }).click();
        await adminPage.getByRole('button', { name: 'Delete' }).click();
        await expect(adminPage.locator('#app').getByText(/Import deleted successfully/i)).toBeVisible();
    });

});
