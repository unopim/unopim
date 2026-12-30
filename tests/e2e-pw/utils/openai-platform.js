const fixtureKey = 'platform-ui-test-fixture';
const models = ['gpt-4.1-mini', 'gpt-4o', 'gpt-image-1'];

async function useOpenAiPlatformFixture(page) {
  if (process.env.OPENAI_API_KEY) return;

  await page.route(/\/magic-ai\/platforms\/(fetch-models|test-connection)$/, async route => {
    const request = route.request();
    if (request.method() !== 'POST') return route.fallback();

    const type = request.headers()['content-type'] || '';
    const fields = type.includes('application/json')
      ? request.postDataJSON()
      : Object.fromEntries(await new Response(request.postDataBuffer(), {
        headers: { 'content-type': type },
      }).formData());

    if (fields.provider !== 'openai') return route.fallback();

    if (fields.api_key !== fixtureKey) {
      return route.fulfill({ status: 401, json: { success: false, message: 'Invalid test credential' } });
    }

    if (request.url().endsWith('/fetch-models')) {
      return route.fulfill({ json: { models, recommended: ['gpt-4o'], api_url: fields.api_url } });
    }

    const selected = (fields.models || '').split(',');
    const success = selected.some(model => models.includes(model) && model !== 'gpt-image-1');
    return route.fulfill({ status: success ? 200 : 422, json: { success } });
  });
}

module.exports = { platformTestKey: process.env.OPENAI_API_KEY || fixtureKey, useOpenAiPlatformFixture };
