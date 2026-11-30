const { test, expect } = require('../../utils/fixtures');

const MAGIC_AI_CONFIG_URL = '/admin/magic-ai/settings';
const TARGET_CHANNEL = 'general[magic_ai][translation][target_channel]';
const TARGET_LOCALE = 'general[magic_ai][translation][target_locale]';

test.describe('Magic AI translation — target locale follows the target channel', () => {
  test('hides the target locales when the target channel is cleared and shows them again when one is chosen', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_CONFIG_URL, { waitUntil: 'networkidle' });

    const channelSelect = adminPage.locator(`[id="${TARGET_CHANNEL}"]`).getByRole('combobox');
    const targetLocales = adminPage.locator(`[id="${TARGET_LOCALE}"]`);

    const currentChannel = (await channelSelect.innerText()).trim();

    await channelSelect.click();

    const channelNames = (await adminPage.getByRole('option').allInnerTexts()).map((text) => text.split('\n')[0].trim());
    const channelName = channelNames.find((name) => name && ! currentChannel.includes(name));

    const toggleChannel = async () => {
      if ((await channelSelect.getAttribute('aria-expanded')) !== 'true') {
        await channelSelect.click();
      }

      await adminPage.getByRole('option', { name: channelName }).first().click();
    };

    await toggleChannel();
    await expect(channelSelect).toContainText(channelName);
    await expect(targetLocales).toBeVisible();

    await toggleChannel();
    await expect(channelSelect).not.toContainText(channelName);
    await expect(targetLocales).toBeHidden();

    await toggleChannel();
    await expect(targetLocales).toBeVisible();
  });
});
