const { test, expect } = require('../../utils/family-fixtures');
const { generateUid } = require('../../utils/helpers');
const { INDEX_PATH, gotoIndex, createFamily, deleteFamilyByCode, setFamilyLabel } = require('../../utils/family-helpers');

const NOT_FOUND = 'Attribute family not found.';
const RAW_ERROR = /No query results for model/;

/**
 * A family deleted in another tab must answer with a friendly message, never the raw
 * model exception that names the internal class and record id.
 */
test.describe('Attribute family deleted in another tab', () => {
  test.setTimeout(120000);

  test('saving the stale edit page shows a not found error instead of the raw exception', async ({ adminPage }) => {
    const { code } = await createFamily(adminPage, `qa_stale_fam_${generateUid()}`);

    const otherTab = await adminPage.context().newPage();
    await deleteFamilyByCode(otherTab, code);
    await otherTab.close();

    await setFamilyLabel(adminPage, `Stale ${code}`);

    const response = adminPage.waitForResponse(
      (res) => res.request().method() !== 'GET' && /attribute-families\/edit\/\d+$/.test(res.url()),
    );

    await adminPage.getByRole('button', { name: /Save changes|Save Attribute Family/ }).first().evaluate((el) => el.click());

    expect((await response).status()).toBe(422);

    await expect(adminPage.locator('#app').getByText(NOT_FOUND)).toBeVisible();
    await expect(adminPage.locator('body')).not.toContainText(RAW_ERROR);
  });

  test('following a stale edit link returns to the families list with an error', async ({ adminPage }) => {
    const { id, code } = await createFamily(adminPage, `qa_stale_fam_${generateUid()}`);

    const otherTab = await adminPage.context().newPage();
    await deleteFamilyByCode(otherTab, code);
    await otherTab.close();

    await adminPage.goto(`/admin/catalog/attribute-families/edit/${id}`, { waitUntil: 'domcontentloaded' });

    await expect(adminPage).toHaveURL((url) => url.pathname === INDEX_PATH);
    await expect(adminPage.locator('#app').getByText(NOT_FOUND)).toBeVisible();
  });

  test('deleting from a stale grid shows an error and drops the row', async ({ adminPage }) => {
    const { code } = await createFamily(adminPage, `qa_stale_fam_${generateUid()}`);

    await gotoIndex(adminPage);
    await adminPage.getByRole('textbox', { name: 'Search', exact: true }).fill(code);
    await adminPage.keyboard.press('Enter');

    const row = adminPage.locator('#app .row').filter({ hasText: code }).first();
    await expect(row).toBeVisible({ timeout: 15000 });

    const otherTab = await adminPage.context().newPage();
    await deleteFamilyByCode(otherTab, code);
    await otherTab.close();

    await row.locator('span[title="Delete"]').first().click();

    const response = adminPage.waitForResponse(
      (res) => res.request().method() === 'DELETE' && /attribute-families\/edit\/\d+$/.test(res.url()),
    );

    await adminPage.locator('.max-w-\\[400px\\]').getByRole('button', { name: 'Delete', exact: true }).click();

    expect((await response).status()).toBe(404);

    await expect(adminPage.locator('#app').getByText(NOT_FOUND)).toBeVisible();
    await expect(adminPage.locator('body')).not.toContainText(RAW_ERROR);
    await expect(adminPage.locator('#app .row').filter({ hasText: code })).toHaveCount(0, { timeout: 15000 });
  });
});
