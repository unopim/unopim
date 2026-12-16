const http = require('http');
const { expect } = require('@playwright/test');
const { xsrfToken } = require('./category-field-helpers');
const { gotoPage, navigateTo } = require('./helpers');
const { setMagicAISection } = require('./magic-ai-helpers');

const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
const AGENTIC_PIM_FLAG = 'input[type="checkbox"][name="general[magic_ai][agentic_pim][enabled]"]';

/**
 * Skip a test unless the app runs on this host, the only place it can reach the mock LLM.
 * The app also needs WEBHOOK_ALLOW_LOOPBACK=true so a platform may target 127.0.0.1.
 * @param {import('@playwright/test').TestType} test
 */
function skipUnlessLoopback(test) {
  test.skip(
    ! /\/\/(127\.0\.0\.1|localhost)[:/]/.test(process.env.BASE_URL || 'http://127.0.0.1:8000'),
    'Requires the app on the test-host loopback with WEBHOOK_ALLOW_LOOPBACK=true.',
  );
}

/** Send a JSON request from the signed-in admin session. */
async function sendJson(page, method, url, data) {
  return page.request[method](url, {
    headers: { ...JSON_HEADERS, 'X-XSRF-TOKEN': await xsrfToken(page.context()) },
    data,
  });
}

/** Stream the given chunks as an OpenAI-style SSE response. */
function sse(res, chunks) {
  res.writeHead(200, { 'Content-Type': 'text/event-stream' });

  for (const chunk of chunks) {
    res.write(`data: ${JSON.stringify({ id: 'mock', model: 'mock-model', choices: [{ index: 0, ...chunk }] })}\n\n`);
  }

  res.end('data: [DONE]\n\n');
}

/** Call the tool on the first turn, then answer with its result as text. */
function replyFor(body, { tool, args, describe }) {
  const toolMessage = [...(body.messages ?? [])].reverse().find((message) => message.role === 'tool');

  if (! toolMessage) {
    const call = { index: 0, id: 'call_1', type: 'function', function: { name: tool, arguments: JSON.stringify(args) } };

    return {
      stream: [{ delta: { role: 'assistant', tool_calls: [call] } }, { delta: {}, finish_reason: 'tool_calls' }],
      message: { role: 'assistant', content: null, tool_calls: [{ ...call, index: undefined }] },
      finish: 'tool_calls',
    };
  }

  const result = JSON.parse(toolMessage.content);
  const text = result.error ? `ERROR: ${result.error}` : describe(result);

  return {
    stream: [{ delta: { role: 'assistant', content: text } }, { delta: {}, finish_reason: 'stop' }],
    message: { role: 'assistant', content: text },
    finish: 'stop',
  };
}

/** Start a Groq-compatible LLM on a free loopback port. */
function startMockLlm(script) {
  return new Promise((resolve, reject) => {
    const server = http.createServer((req, res) => {
      let raw = '';
      req.on('data', (chunk) => { raw += chunk; });
      req.on('end', () => {
        const body = raw ? JSON.parse(raw) : {};
        const reply = replyFor(body, script);

        if (body.stream) {
          return sse(res, reply.stream);
        }

        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({
          id: 'mock',
          model: 'mock-model',
          choices: [{ index: 0, message: reply.message, finish_reason: reply.finish }],
          usage: { prompt_tokens: 1, completion_tokens: 1, total_tokens: 2 },
        }));
      });
    });

    server.on('error', reject);
    server.listen(0, '127.0.0.1', () => resolve({
      url: `http://127.0.0.1:${server.address().port}`,
      close: () => new Promise((done) => server.close(done)),
    }));
  });
}

/**
 * Open the Agenting PIM panel on a capability, backed by a temporary mock LLM
 * platform, then restore the platform list and the Agentic PIM setting.
 * Store-wide: a spec calling this carries @global-state.
 * @param {import('@playwright/test').Page} page
 * @param {{capability: string, tool: string, args: object, describe: (result: object) => string}} script
 * @param {(panel: import('@playwright/test').Locator) => Promise<void>} run
 */
async function withMockPlatform(page, script, run) {
  const label = `E2E Mock LLM ${Date.now()}`;
  const llm = await startMockLlm(script);
  let platformId = null;
  let wasEnabled = true;

  try {
    await gotoPage(page, '/admin/magic-ai/settings');
    await page.locator(AGENTIC_PIM_FLAG).first().waitFor({ state: 'attached' });
    wasEnabled = await page.locator(AGENTIC_PIM_FLAG).first().isChecked();

    if (! wasEnabled) {
      await setMagicAISection(page, 'agentic_pim', true);
    }

    const created = await sendJson(page, 'post', '/admin/magic-ai/platforms', {
      label, provider: 'groq', api_url: llm.url, api_key: 'mock-key', models: 'mock-model', is_default: false, status: true,
    });

    expect(created.ok(), await created.text()).toBeTruthy();

    const grid = await page.request.get('/admin/magic-ai/platforms', { headers: JSON_HEADERS });
    platformId = ((await grid.json()).records ?? []).find((row) => row.label === label)?.id ?? null;

    await navigateTo(page, 'dashboard');
    await page.getByRole('button', { name: 'Open Agenting PIM' }).click();
    await page.getByRole('button', { name: script.capability }).click();
    await page.locator('select[title="Select AI Platform"]').selectOption({ label: `${label} (Groq)` });

    await run(page.locator('#agenting-pim-panel'));
  } finally {
    if (platformId) {
      await sendJson(page, 'delete', `/admin/magic-ai/platforms/${platformId}`);
    }

    if (! wasEnabled) {
      await setMagicAISection(page, 'agentic_pim', false);
    }

    await llm.close();
  }
}

module.exports = { skipUnlessLoopback, sendJson, withMockPlatform };
