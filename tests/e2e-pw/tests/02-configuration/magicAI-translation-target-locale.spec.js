const { test, expect } = require('../../utils/fixtures');

const MAGIC_AI_CONFIG_URL = '/admin/magic-ai/settings';
const TARGET_CHANNEL = 'general[magic_ai][translation][target_channel]';
const TARGET_LOCALE = 'general[magic_ai][translation][target_locale]';

async function chooseOption(page, fieldName, optionName) {
  await page.locator(`[id="${fieldName}"]`).getByRole('combobox').click();
  await page.getByRole('option', { name: optionName }).first().click();
}

test.describe('Magic AI translation — target locale follows the target channel', () => {
  test('hides the target locales when the target channel is cleared and shows them again when one is chosen', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_CONFIG_URL, { waitUntil: 'networkidle' });

    const targetChannel = adminPage.locator(`[id="${TARGET_CHANNEL}"]`);
    const targetLocales = adminPage.locator(`[id="${TARGET_LOCALE}"]`);

    await chooseOption(adminPage, TARGET_CHANNEL, 'Default');
    await expect(targetLocales).toBeVisible();

    await chooseOption(adminPage, TARGET_CHANNEL, 'Default');

    await expect(targetChannel.getByRole('combobox')).not.toContainText('Default');
    await expect(targetLocales).toBeHidden();

    await chooseOption(adminPage, TARGET_CHANNEL, 'Default');
    await expect(targetLocales).toBeVisible();
  });
});
