const { test, expect } = require('../utils/fixtures');
const { ensureAiPlatform, ensureMagicAITranslationDisabled, setMagicAISection } = require('../utils/magic-ai-helpers');

const ESTIMATE = {
  products: 1250,
  sampled: 20,
  sampled_estimate: true,
  estimated_input_tokens: 812500,
  max_output_tokens: 2560000,
  confirm: true,
  channel: 'default',
  locale: 'en_US',
};

const CARD_TITLE = 'Review bulk AI action';

const MAGIC_AI_CONFIG_URL = '/admin/magic-ai/settings';

/**
 * Answer each chat turn with the next canned agent reply so no AI provider is called.
 * The queued endpoint declines, which sends the widget down its streaming path.
 * @param {import('@playwright/test').Page} page
 * @param {...object} replies
 */
const mockAgentReplies = async (page, ...replies) => {
  let turn = 0;
  const next = (route) => route.fulfill({ json: { action: 'agent_response', ...replies[Math.min(turn++, replies.length - 1)] } });

  await page.route('**/admin/ai-agent/chat/send-async', (route) => route.fulfill({ status: 409, json: {} }));
  await page.route('**/admin/ai-agent/chat/stream', next);
  await page.route('**/admin/ai-agent/chat', next);
};

/**
 * Open the chat panel and send one message.
 * @param {import('@playwright/test').Page} page
 * @param {string} message
 */
const ask = async (page, message) => {
  await page.getByRole('button', { name: 'Open Agenting PIM' }).click();
  await page.getByRole('button', { name: /Chat/ }).click();
  await page.getByPlaceholder('Ask me anything about your catalog…').fill(message);
  await page.getByRole('button', { name: 'Send' }).click();
};

/**
 * @param {import('@playwright/test').Page} page
 */
const estimateCard = (page) => page.getByRole('note').filter({ hasText: CARD_TITLE });

/**
 * Vertical gap in pixels between the bottom of one element and the top of the next.
 * @param {import('@playwright/test').Locator} upper
 * @param {import('@playwright/test').Locator} lower
 */
const verticalGap = async (upper, lower) => {
  const top = await upper.boundingBox();
  const bottom = await lower.boundingBox();

  return bottom.y - (top.y + top.height);
};

test.describe('agenting pim bulk token estimate', () => {
  test.use({ locale: 'en-US' });

  test.beforeEach(async ({ adminPageWithWidget }) => {
    await ensureAiPlatform(adminPageWithWidget, 'sk-e2e-mocked-replies');
    await adminPageWithWidget.goto('/admin/dashboard');

    const visible = await adminPageWithWidget.getByRole('button', { name: 'Open Agenting PIM' }).isVisible({ timeout: 5000 }).catch(() => false);
    test.skip(! visible, 'Agenting PIM widget not active in this environment');
  });

  test('shows the estimate as an info notice with action buttons and no feedback row', async ({ adminPageWithWidget: page }) => {
    await mockAgentReplies(page, {
      reply: 'I can write new descriptions for 1,250 active products.',
      token_estimate: ESTIMATE,
    });

    await ask(page, 'Write descriptions for all active products');

    const card = estimateCard(page);

    await expect(card).toBeVisible();
    await expect(card).toContainText('Generate AI content');
    await expect(card).toContainText('1,250 products · en_US · default');
    await expect(card).toContainText('~3.4M tokens (max)');

    const breakdown = card.getByText('Input ~812.5K · Output up to 2.6M');

    await expect(breakdown).toBeHidden();
    await card.getByText('Estimate details').click();
    await expect(breakdown).toBeVisible();
    await expect(card).toContainText('Sampled 20 of 1,250 products, about 4 characters per token.');
    await expect(card).toContainText('Cost is not shown because no model pricing is configured.');

    const confirm = card.getByRole('button', { name: 'Generate', exact: true });

    await expect(confirm).toBeVisible();
    await expect(card.getByRole('button', { name: 'Cancel' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Yes, proceed' })).toHaveCount(0);

    await expect(page.getByRole('button', { name: 'Retry' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Copy' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Helpful', exact: true })).toHaveCount(0);

    expect(await verticalGap(card.locator('details'), confirm)).toBeGreaterThan(0);

    const cardBox = await card.boundingBox();
    const confirmBox = await confirm.boundingBox();

    expect(cardBox.y + cardBox.height - (confirmBox.y + confirmBox.height)).toBeGreaterThan(0);

    const cancelBox = await card.getByRole('button', { name: 'Cancel' }).boundingBox();

    expect(Math.abs(cancelBox.y - confirmBox.y)).toBeLessThanOrEqual(3);
    expect(cancelBox.x).toBeGreaterThan(confirmBox.x + confirmBox.width);
  });

  test('replaces the buttons with a confirmed state after the user confirms', async ({ adminPageWithWidget: page }) => {
    await mockAgentReplies(
      page,
      { reply: 'I can write new descriptions for 1,250 active products.', token_estimate: ESTIMATE },
      { reply: 'Started writing descriptions for 1,250 products.' },
    );

    await ask(page, 'Write descriptions for all active products');

    const card = estimateCard(page);

    await card.getByRole('button', { name: 'Generate', exact: true }).click();

    await expect(card.getByRole('status')).toHaveText('Confirmed for 1,250 products');
    await expect(card.getByRole('button')).toHaveCount(0);
    await expect(page.getByText('Started writing descriptions for 1,250 products.')).toBeVisible();
  });

  test('replaces the buttons with a cancelled state after the user cancels', async ({ adminPageWithWidget: page }) => {
    await mockAgentReplies(
      page,
      { reply: 'I can write new descriptions for 1,250 active products.', token_estimate: ESTIMATE },
      { reply: 'Okay, nothing was changed.' },
    );

    await ask(page, 'Write descriptions for all active products');

    const card = estimateCard(page);

    await card.getByRole('button', { name: 'Cancel' }).click();

    await expect(card.getByRole('status')).toHaveText('Cancelled');
    await expect(card.getByRole('button')).toHaveCount(0);
  });

  test('shows the estimate without buttons when the reply only answers a cost question', async ({ adminPageWithWidget: page }) => {
    await mockAgentReplies(page, {
      reply: 'Generating descriptions for these products would use roughly 812,500 input tokens.',
      token_estimate: { ...ESTIMATE, confirm: false },
    });

    await ask(page, 'How many tokens would describing all active products use?');

    const card = estimateCard(page);

    await expect(card).toBeVisible();
    await expect(card.getByRole('button')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Yes, proceed' })).toHaveCount(0);
  });

  test('keeps spaced Yes/No buttons and the feedback row on a reply without an estimate', async ({ adminPageWithWidget: page }) => {
    await mockAgentReplies(page, {
      reply: 'I will update these 3 products. Shall I proceed?',
    });

    await ask(page, 'Write descriptions for these 3 products');

    const yes = page.getByRole('button', { name: 'Yes, proceed' });
    const retry = page.getByRole('button', { name: 'Retry' });

    await expect(yes).toBeVisible();
    await expect(retry).toBeVisible();
    await expect(page.getByText(CARD_TITLE)).toHaveCount(0);

    const reply = page.locator('.ap-ai-response').last();

    expect(await verticalGap(reply, yes)).toBeGreaterThan(0);
    expect(await verticalGap(yes, retry)).toBeGreaterThan(0);
  });

  test('says every product was measured when nothing was sampled', async ({ adminPageWithWidget: page }) => {
    await mockAgentReplies(page, {
      reply: 'I can write new descriptions for 12 shoes.',
      token_estimate: { ...ESTIMATE, products: 12, sampled: 12, sampled_estimate: false },
    });

    await ask(page, 'Write descriptions for the 12 shoes');

    const card = estimateCard(page);

    await card.getByText('Estimate details').click();
    await expect(card).toContainText('Measured all 12 products, about 4 characters per token.');
    await expect(card).not.toContainText('Sampled');
  });

  test('tints the notice with the dark info token in dark mode', async ({ adminPageWithWidget: page }) => {
    await page.context().addCookies([{ name: 'dark_mode', value: 'dark', url: page.url() }]);
    await page.reload();
    await expect(page.locator('html')).toHaveClass(/dark/);

    await mockAgentReplies(page, {
      reply: 'I can write new descriptions for 1,250 active products.',
      token_estimate: ESTIMATE,
    });

    await ask(page, 'Write descriptions for all active products');

    const card = estimateCard(page);

    await expect(card).toBeVisible();

    const colors = await card.evaluate((node) => ({
      info: getComputedStyle(document.documentElement).getPropertyValue('--c-info').trim(),
      title: getComputedStyle(node.querySelector('.ap-estimate-title')).color,
      icon: getComputedStyle(node.querySelector('.ap-estimate-icon')).color,
      background: getComputedStyle(node).backgroundColor,
      text: getComputedStyle(node.querySelector('.ap-estimate-body p')).color,
    }));

    expect(colors.title).toBe(`rgb(${colors.info.split(/\s+/).join(', ')})`);
    expect(colors.icon).toBe(colors.title);
    expect(colors.background).not.toBe('rgb(255, 255, 255)');
    expect(colors.text).not.toBe('rgb(31, 41, 55)');

    await page.context().clearCookies({ name: 'dark_mode' });
  });
});

test.describe.serial('agenting pim bulk estimate settings', { tag: '@global-state' }, () => {
  test.beforeEach(async ({ adminPage }) => {
    await ensureMagicAITranslationDisabled(adminPage);
  });

  /**
   * @param {import('@playwright/test').Page} page
   */
  const fields = (page) => ({
    toggle: page.getByRole('checkbox', { name: /Bulk AI Usage Estimate/ }),
    threshold: page.getByRole('spinbutton', { name: 'Bulk Estimate Threshold' }),
  });

  /**
   * Save the Magic AI settings form through its Save button, which appears once a field changes.
   * @param {import('@playwright/test').Page} page
   */
  const save = async (page) => {
    await expect(page.getByRole('button', { name: 'Save' }).first()).toBeVisible();
    await Promise.all([
      page.waitForResponse((response) => response.url().includes(MAGIC_AI_CONFIG_URL) && response.request().method() === 'POST'),
      page.getByRole('button', { name: 'Save' }).first().click(),
    ]);
    await page.waitForLoadState('domcontentloaded');
  };

  /**
   * Put the switch and threshold back, through the same form, whatever a test left behind.
   * @param {import('@playwright/test').Page} page
   * @param {{ enabled: boolean, threshold: string }} original
   */
  const restore = async (page, original) => {
    await page.goto(MAGIC_AI_CONFIG_URL);

    if ((await fields(page).threshold.inputValue()) !== original.threshold) {
      await fields(page).threshold.fill(original.threshold);
      await save(page);
    }

    await setMagicAISection(page, 'agentic_pim', original.enabled, 'bulk_estimate_enabled');
  };

  test('saves the switch off and on and keeps it across reloads', async ({ adminPage: page }) => {
    await page.goto(MAGIC_AI_CONFIG_URL);

    const original = { enabled: await fields(page).toggle.isChecked(), threshold: await fields(page).threshold.inputValue() };

    try {
      await setMagicAISection(page, 'agentic_pim', true, 'bulk_estimate_enabled');
      await expect(fields(page).toggle).toBeChecked();

      await fields(page).toggle.locator('xpath=..').click();
      await expect(fields(page).toggle).not.toBeChecked();
      await save(page);

      await page.reload();
      await expect(fields(page).toggle).not.toBeChecked();

      await fields(page).toggle.locator('xpath=..').click();
      await save(page);

      await page.reload();
      await expect(fields(page).toggle).toBeChecked();
    } finally {
      await restore(page, original);
    }
  });

  test('rejects an out of range or fractional threshold and keeps a valid one', async ({ adminPage: page }) => {
    await page.goto(MAGIC_AI_CONFIG_URL);

    const original = { enabled: await fields(page).toggle.isChecked(), threshold: await fields(page).threshold.inputValue() };

    let saves = 0;

    page.on('request', (request) => {
      if (request.method() === 'POST' && request.url().includes(MAGIC_AI_CONFIG_URL)) {
        saves++;
      }
    });

    try {
      for (const [value, message] of [
        ['0', 'The Bulk Estimate Threshold field must be 1 or more'],
        ['1001', 'The Bulk Estimate Threshold field must be 1000 or less'],
        ['2.5', 'The Bulk Estimate Threshold field must be an integer'],
      ]) {
        await page.goto(MAGIC_AI_CONFIG_URL);
        await fields(page).threshold.fill(value);
        await page.getByRole('button', { name: 'Save' }).first().click();

        await expect(page.getByText(message, { exact: true })).toBeVisible();

        await page.goto(MAGIC_AI_CONFIG_URL);
        await expect(fields(page).threshold).toHaveValue(original.threshold);
      }

      expect(saves).toBe(0);

      await fields(page).threshold.fill('25');
      await save(page);

      await page.reload();
      await expect(fields(page).threshold).toHaveValue('25');
    } finally {
      await restore(page, original);
    }
  });
});
