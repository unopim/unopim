const { test, expect } = require('../../utils/fixtures');

const MAGIC_AI_CONFIG_URL = '/admin/magic-ai/settings';
const SOURCE_CHANNEL = 'general[magic_ai][translation][source_channel]';
const SOURCE_LOCALE = 'general[magic_ai][translation][source_locale]';
const TARGET_CHANNEL = 'general[magic_ai][translation][target_channel]';
const TARGET_LOCALE = 'general[magic_ai][translation][target_locale]';

const field = (page, name) => page.locator(`[id="${name}"]`);

const selectedTexts = async (page, name) => {
  const control = field(page, name);

  if (! (await control.isVisible())) {
    return null;
  }

  return (await control.locator('.multiselect__single, .multiselect__tag').allInnerTexts()).map((text) => text.trim());
};

const localeState = async (page) => ({
  sourceLocale: await selectedTexts(page, SOURCE_LOCALE),
  targetLocales: await selectedTexts(page, TARGET_LOCALE),
});

const openSelect = async (page, name) => {
  const combobox = field(page, name).getByRole('combobox');

  if ((await combobox.getAttribute('aria-expanded')) !== 'true') {
    await combobox.click();
  }

  return combobox;
};

const optionNames = async (page, name) => {
  await openSelect(page, name);

  const names = (await field(page, name).getByRole('option').allInnerTexts())
    .map((text) => text.split('\n')[0].trim())
    .filter(Boolean);

  await page.keyboard.press('Escape');

  return names;
};

const toggleOption = async (page, name, option) => {
  await openSelect(page, name);
  await field(page, name).getByRole('option', { name: option }).first().click();
  await page.waitForLoadState('networkidle');
};

const chooseOption = async (page, name, option) => {
  if ((await selectedTexts(page, name))?.includes(option)) {
    return;
  }

  await toggleOption(page, name, option);
};

test.describe('Magic AI translation — target locale follows the target channel', () => {
  test('hides the target locales when the target channel is cleared and shows them again when one is chosen', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_CONFIG_URL, { waitUntil: 'networkidle' });

    const channelSelect = field(adminPage, TARGET_CHANNEL).getByRole('combobox');
    const targetLocales = field(adminPage, TARGET_LOCALE);

    const currentChannel = (await channelSelect.innerText()).trim();

    await channelSelect.click();

    const channelNames = (await adminPage.getByRole('option').allInnerTexts()).map((text) => text.split('\n')[0].trim());
    const channelName = channelNames.find((name) => name && ! currentChannel.includes(name));

    expect(channelName).toBeTruthy();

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

  test('does not narrow the target locales by a source locale that is not selected', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_CONFIG_URL, { waitUntil: 'networkidle' });

    const channelName = (await optionNames(adminPage, SOURCE_CHANNEL))[0];

    expect(channelName).toBeTruthy();

    await chooseOption(adminPage, SOURCE_CHANNEL, channelName);

    await expect.poll(async () => (await optionNames(adminPage, SOURCE_LOCALE)).length).toBeGreaterThan(0);

    const channelLocales = await optionNames(adminPage, SOURCE_LOCALE);

    test.skip(channelLocales.length < 2, 'Needs a channel with at least two locales.');
    test.skip((await selectedTexts(adminPage, SOURCE_LOCALE)).length > 0, 'Needs a source channel whose source locale is not saved.');

    if ((await selectedTexts(adminPage, TARGET_CHANNEL))?.includes(channelName)) {
      await toggleOption(adminPage, TARGET_CHANNEL, channelName);
    }

    await toggleOption(adminPage, TARGET_CHANNEL, channelName);

    await expect(field(adminPage, TARGET_LOCALE)).toBeVisible();
    await expect.poll(async () => ({
      options: (await optionNames(adminPage, TARGET_LOCALE)).length,
      selected: await selectedTexts(adminPage, TARGET_LOCALE),
    })).toEqual({ options: channelLocales.length, selected: [] });
  });

  test('puts the locale fields back the way they loaded when the changes are discarded', async ({ adminPage }) => {
    const pageErrors = [];

    adminPage.on('console', (message) => message.type() === 'error' && pageErrors.push(message.text()));

    await adminPage.goto(MAGIC_AI_CONFIG_URL, { waitUntil: 'networkidle' });

    const loaded = await localeState(adminPage);
    const channelName = (await optionNames(adminPage, SOURCE_CHANNEL))[0];

    expect(channelName).toBeTruthy();

    await toggleOption(adminPage, SOURCE_CHANNEL, channelName);
    await toggleOption(adminPage, TARGET_CHANNEL, channelName);

    await adminPage.getByRole('button', { name: 'Discard' }).first().click();
    await adminPage.locator('button.danger-button', { hasText: 'Discard' }).click();
    await adminPage.waitForLoadState('networkidle');

    await expect.poll(() => localeState(adminPage)).toEqual(loaded);
    expect(pageErrors.filter((message) => message.includes('[object Event]'))).toEqual([]);
  });
});
