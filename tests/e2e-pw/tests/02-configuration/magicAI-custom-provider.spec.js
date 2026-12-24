const { test, expect } = require('../../utils/fixtures');

const MAGIC_AI_PLATFORM_URL = '/admin/magic-ai/platforms';

test.describe('UnoPim Magic AI — Custom (OpenAI-compatible) provider', () => {

  test('Custom provider is selectable in the Add Platform modal', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
    await adminPage.getByRole('button', { name: 'Add Platform' }).first().click();

    await adminPage.locator('input[name="provider"]').first().locator('..')
      .locator('.multiselect__placeholder, .multiselect__single').first().click();

    await expect(adminPage.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ })).toBeVisible();
    await adminPage.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ }).first().click();

    await expect(adminPage.locator('input[name="provider"]').first().locator('..')
      .locator('.multiselect__single')).toContainText('Custom (OpenAI-compatible)');
  });

  test('Selecting Custom auto-fills the label and leaves api_url empty', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
    await adminPage.getByRole('button', { name: 'Add Platform' }).first().click();

    await adminPage.locator('input[name="provider"]').first().locator('..')
      .locator('.multiselect__placeholder, .multiselect__single').first().click();
    await adminPage.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ }).first().click();

    await expect(adminPage.locator('input[name="label"]')).toHaveValue('Custom (OpenAI-compatible)');
    await expect(adminPage.locator('input[name="api_url"]')).toHaveValue('');
  });

  test('Custom provider exposes API Key, API URL, and the manual model add input', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
    await adminPage.getByRole('button', { name: 'Add Platform' }).first().click();

    await adminPage.locator('input[name="provider"]').first().locator('..')
      .locator('.multiselect__placeholder, .multiselect__single').first().click();
    await adminPage.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ }).first().click();

    await expect(adminPage.locator('input[name="api_key"]')).toBeVisible();
    await expect(adminPage.locator('input[name="api_url"]')).toBeVisible();
    await expect(adminPage.getByPlaceholder('Type custom model ID...')).toBeVisible();
    await expect(adminPage.getByRole('button', { name: '+ Add' })).toBeVisible();
  });

  test('User can manually add a model ID for a Custom provider', async ({ adminPage }) => {
    await adminPage.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
    await adminPage.getByRole('button', { name: 'Add Platform' }).first().click();

    await adminPage.locator('input[name="provider"]').first().locator('..')
      .locator('.multiselect__placeholder, .multiselect__single').first().click();
    await adminPage.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ }).first().click();

    await adminPage.locator('input[name="api_url"]').fill('https://api.cerebras.ai/v1');
    const modelId = 'cerebras-llama-4-scout-17b';
    await adminPage.getByPlaceholder('Type custom model ID...').fill(modelId);
    await adminPage.getByRole('button', { name: '+ Add' }).click();

    await expect(adminPage.getByRole('button', { name: `Remove model ${modelId}`, exact: true })).toBeVisible();
    await expect(adminPage.getByText(`These models could not be verified and may fail when used: ${modelId}.`, { exact: true })).toBeVisible();
  });

  // NOTE: The earlier "Test Connection surfaces the upstream Cerebras 402 body"
  // e2e test was removed after master's saveWithTest() method was refactored to
  // POST directly to /store (no pre-save /test-connection hop). The backend
  // contract — resolver extracting the upstream body, Groq->Custom prefix
  // rewrite — is still covered by AiProviderCustomTest.php (two Http::fake
  // feature tests). That's the right layer for this behaviour.

});

test('Changing provider ignores late model discovery responses', async ({ adminPage: page }) => {
  let releaseFirst;
  const pending = new Promise(resolve => { releaseFirst = resolve; });
  await page.route('**/magic-ai/platforms/fetch-models', async route => {
    const first = route.request().postDataJSON().provider === 'custom';
    if (first) await pending;
    const models = first ? ['old-chat'] : ['new-chat'];
    await route.fulfill({ json: { models, recommended: models } });
  });

  await page.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
  await page.getByRole('button', { name: 'Add Platform' }).first().click();
  const provider = page.locator('input[name="provider"]').first().locator('..');
  await provider.locator('.multiselect__placeholder').click();
  await page.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ }).click();
  const key = page.locator('input[name="api_key"]');
  const firstRequest = page.waitForRequest('**/magic-ai/platforms/fetch-models');
  await key.fill('first-test-key');
  await key.press('Tab');
  await firstRequest;

  await provider.locator('.multiselect__single').click();
  await page.getByRole('option', { name: /^OpenAI$/ }).click();
  await key.fill('second-test-key');
  const current = page.getByRole('checkbox', { name: 'new-chat' });
  await expect(current).toBeChecked();

  const late = page.waitForResponse(response => response.url().endsWith('/fetch-models')
    && response.request().postDataJSON().provider === 'custom');
  releaseFirst();
  await (await late).finished();
  await expect(current).toBeChecked();
  await expect(page.getByText('old-chat', { exact: true })).toHaveCount(0);
});

test('Removing a rejected model clears its field error through save and reopen', async ({ adminPage: page }) => {
  const url = MAGIC_AI_PLATFORM_URL + '/123';
  const platform = {
    id: 123, label: 'Review platform', provider: 'custom', api_key: '********',
    api_url: 'https://example.com/v1', models: 'team-chat,gpt-5-live', status: true,
    actions: [{ index: 'edit', icon: 'icon-edit', url }],
  };
  await page.route('**/magic-ai/platforms?*', route => route.fulfill({
    json: {
      columns: [{ index: 'label', label: 'Label' }],
      actions: platform.actions,
      mass_actions: [],
      records: [platform],
      meta: { total: 1, current_page: 1, last_page: 1, per_page: 10 },
    },
  }));
  await page.route('**/magic-ai/platforms/fetch-models', route =>
    route.fulfill({ json: { models: ['team-chat'], recommended: ['team-chat'] } }));
  await page.route(url, route => {
    if (route.request().method() === 'GET') return route.fulfill({ json: { data: platform } });
    if (route.request().postData().includes('gpt-5-live')) {
      return route.fulfill({ status: 422, json: { errors: { models: ['Unsupported gpt-5-live'] } } });
    }
    platform.models = 'team-chat';
    return route.fulfill({ json: { message: 'Saved' } });
  });

  await page.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
  const row = page.getByText(platform.label, { exact: true });
  const save = page.getByRole('button', { name: 'Save', exact: true });
  const error = page.locator('form').getByText('Unsupported gpt-5-live', { exact: true });
  await row.click();
  await save.click();
  await expect(error).toBeVisible();
  await page.getByRole('button', { name: 'Remove model gpt-5-live' }).click();
  await expect(error).toBeHidden();
  await save.click();
  await expect(save).toBeHidden();
  await expect(page.getByTitle('team-chat', { exact: true })).toBeVisible();
  await row.click();
  await expect(page.getByRole('button', { name: 'Remove model team-chat' })).toBeVisible();
  await expect(error).toBeHidden();
});

test('Changing the URL or key replaces automatic picks and preserves manual picks', async ({ adminPage: page }) => {
  const endpoint = '**/magic-ai/platforms/fetch-models';
  let release;
  const pending = new Promise(resolve => { release = resolve; });
  await page.route(endpoint, async route => {
    const { api_key, api_url } = route.request().postDataJSON();
    const delayed = api_key === 'first-test-key' && api_url === 'https://second.example.com';
    if (delayed) await pending;
    const model = delayed ? 'late-chat' : api_key === 'first-test-key' ? 'model-a' : 'model-b';
    await route.fulfill({ json: { models: [model, 'manual-chat'], recommended: [model] } });
  });

  await page.goto(MAGIC_AI_PLATFORM_URL, { waitUntil: 'networkidle' });
  await page.getByRole('button', { name: 'Add Platform' }).first().click();
  await page.locator('input[name="provider"]').first().locator('..').locator('.multiselect__placeholder').click();
  await page.getByRole('option', { name: /Custom \(OpenAI-compatible\)/ }).click();
  const key = page.locator('input[name="api_key"]');
  const url = page.locator('input[name="api_url"]');
  const selected = page.locator('input[name="models"]');
  await key.fill('first-test-key');
  await key.press('Tab');
  await expect(selected).toHaveValue('model-a');
  await page.getByRole('checkbox', { name: 'manual-chat' }).check();

  const request = page.waitForRequest(req => req.url().endsWith('/fetch-models')
    && req.postDataJSON().api_url === 'https://second.example.com');
  await url.fill('https://second.example.com');
  await expect(selected).toHaveValue('manual-chat');
  const delayed = await request;

  await page.clock.install();
  await page.clock.pauseAt(new Date(Date.now() + 1000));
  await key.fill('second-test-key');
  release();
  await (await delayed.response()).finished();
  await page.clock.runFor(400);
  await expect(selected).toHaveValue('manual-chat');
  await expect(page.getByText('late-chat', { exact: true })).toHaveCount(0);
  await page.clock.runFor(100);
  await expect(selected).toHaveValue('manual-chat,model-b');
});
