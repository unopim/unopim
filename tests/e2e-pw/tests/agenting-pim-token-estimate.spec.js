const { test, expect } = require('../utils/fixtures');
const { ensureAiPlatform } = require('../utils/magic-ai-helpers');

const ESTIMATE = {
  products: 1250,
  sampled: 20,
  sampled_estimate: true,
  estimated_input_tokens: 812500,
  max_output_tokens: 2560000,
};

/**
 * Answer the chat turn with a canned agent reply so no AI provider is called.
 * The queued endpoint declines, which sends the widget down its streaming path.
 * @param {import('@playwright/test').Page} page
 * @param {object} reply
 */
const mockAgentReply = async (page, reply) => {
  await page.route('**/admin/ai-agent/chat/send-async', (route) => route.fulfill({ status: 409, json: {} }));
  await page.route('**/admin/ai-agent/chat/stream', (route) => route.fulfill({ json: { action: 'agent_response', ...reply } }));
  await page.route('**/admin/ai-agent/chat', (route) => route.fulfill({ json: { action: 'agent_response', ...reply } }));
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

test.describe('agenting pim bulk token estimate', () => {
  test.use({ locale: 'en-US' });

  test.beforeEach(async ({ adminPageWithWidget }) => {
    await ensureAiPlatform(adminPageWithWidget, 'sk-e2e-mocked-replies');
    await adminPageWithWidget.goto('/admin/dashboard');

    const visible = await adminPageWithWidget.getByRole('button', { name: 'Open Agenting PIM' }).isVisible({ timeout: 5000 }).catch(() => false);
    test.skip(! visible, 'Agenting PIM widget not active in this environment');
  });

  test('shows the estimate card above the Yes/No buttons on a bulk confirmation', async ({ adminPageWithWidget: page }) => {
    await mockAgentReply(page, {
      reply: 'This will write descriptions for 1,250 products. Shall I proceed?',
      token_estimate: ESTIMATE,
    });

    await ask(page, 'Write descriptions for all active products');

    const card = page.getByRole('note').filter({ hasText: 'Estimated AI usage' });

    await expect(card).toBeVisible();
    await expect(card).toContainText('1,250');
    await expect(card).toContainText('~812,500');
    await expect(card).toContainText('2,560,000');
    await expect(card).toContainText('Extrapolated from a sample of 20 products.');
    await expect(card).toContainText('Cost is not shown because no model pricing is configured.');

    const yes = page.getByRole('button', { name: 'Yes, proceed' });

    await expect(yes).toBeVisible();
    await expect(page.getByRole('button', { name: 'No', exact: true })).toBeVisible();

    const cardBox = await card.boundingBox();
    const yesBox = await yes.boundingBox();

    expect(cardBox.y + cardBox.height).toBeLessThanOrEqual(yesBox.y);
  });

  test('shows the estimate card without Yes/No when the reply only answers a cost question', async ({ adminPageWithWidget: page }) => {
    await mockAgentReply(page, {
      reply: 'Generating descriptions for these products would use roughly 812,500 input tokens.',
      token_estimate: ESTIMATE,
    });

    await ask(page, 'How many tokens would describing all active products use?');

    await expect(page.getByRole('note').filter({ hasText: 'Estimated AI usage' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Yes, proceed' })).toHaveCount(0);
  });

  test('shows no estimate card on a reply without an estimate', async ({ adminPageWithWidget: page }) => {
    await mockAgentReply(page, {
      reply: 'I will update these 3 products. Shall I proceed?',
    });

    await ask(page, 'Write descriptions for these 3 products');

    await expect(page.getByRole('button', { name: 'Yes, proceed' })).toBeVisible();
    await expect(page.getByText('Estimated AI usage')).toHaveCount(0);
  });

  test('hides the sampled note when every product was measured', async ({ adminPageWithWidget: page }) => {
    await mockAgentReply(page, {
      reply: 'This will write descriptions for 12 products. Shall I proceed?',
      token_estimate: { ...ESTIMATE, products: 12, sampled: 12, sampled_estimate: false },
    });

    await ask(page, 'Write descriptions for the 12 shoes');

    const card = page.getByRole('note').filter({ hasText: 'Estimated AI usage' });

    await expect(card).toBeVisible();
    await expect(card).not.toContainText('Extrapolated from a sample');
  });
});
