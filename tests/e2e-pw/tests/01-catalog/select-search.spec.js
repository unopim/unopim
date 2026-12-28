const { test, expect } = require('../../utils/fixtures');
const { gotoPage } = require('../../utils/helpers');

test.describe('Admin select search', () => {
  test('picks the top match with Enter after the highlight was moved before typing', async ({ adminPage }) => {
    await gotoPage(adminPage, '/admin/catalog/attributes/create');

    const select = adminPage.locator('.multiselect').filter({ has: adminPage.locator('input[name="type"]') });

    await select.locator('.multiselect__placeholder').click();

    for (let step = 0; step < 3; step++) {
      await adminPage.keyboard.press('ArrowDown');
    }

    await adminPage.locator('input[name="type"][type="text"]').fill('t');

    const topMatch = (await select.locator('.multiselect__element .multiselect__option').first().innerText()).trim().split('\n')[0];

    await adminPage.keyboard.press('Enter');

    await expect(select.locator('.multiselect__single')).toContainText(topMatch);
  });
});
