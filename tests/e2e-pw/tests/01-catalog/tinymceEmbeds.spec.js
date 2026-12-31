const { test, expect } = require('../../utils/fixtures');
const { clickSave, generateUid, gotoPage } = require('../../utils/helpers');
const { createEditableSimpleProduct, deleteProductBySku } = require('../../utils/product-helpers');

const PAYLOAD = '<iframe src="https://www.youtube.com/embed/abc" width="560" sandbox="allow-top-navigation" srcdoc="<script>parent.__xss=1</script>" onload="parent.__xss=2"></iframe>'
  + '<iframe src="https://evil.example/embed/x"></iframe>'
  + '<iframe src="javascript:parent.__xss=3"></iframe>'
  + '<a href="https://example.com" target="_blank" rel="opener">new window</a>'
  + '<a href="https://example.com" target="_top">top</a>'
  + '<img src="https://example.com/a.png" onerror="parent.__xss=4"><script>parent.__xss=5</script>';

/** Wait for a rich-text editor to load and return its id and content; pass an id to wait for its saved content. */
async function richTextEditor(page, editorId = null) {
  await page.waitForFunction((id) => {
    const editor = window.tinymce && (id ? tinymce.get(id) : tinymce.get()[0]);

    return !! editor && editor.initialized && (! id || editor.getContent() !== '');
  }, editorId, { timeout: 20000 });

  return page.evaluate((id) => {
    const editor = id ? tinymce.get(id) : tinymce.get()[0];

    return { id: editor.id, content: editor.getContent() };
  }, editorId);
}

/** Assert the embed and link rules the editor and the server both enforce. */
function expectSafeRichText(content) {
  expect(content).toContain('src="https://www.youtube.com/embed/abc"');
  expect(content).toMatch(/sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"/);
  expect(content).toMatch(/target="_blank" rel="(noopener noreferrer|noreferrer noopener)"/);
  expect(content).not.toContain('evil.example');
  expect(content).not.toContain('javascript:');
  expect(content).not.toContain('srcdoc');
  expect(content).not.toContain('allow-top-navigation');
  expect(content).not.toContain('onerror');
  expect(content).not.toContain('<script');
  expect(content).not.toContain('_top');
}

test.describe('Rich text video embeds and new window links', () => {
  test('keeps an allowed video embed and a new window link through a product save', async ({ adminPage }) => {
    const sku = `embed-${generateUid()}`;

    try {
      const id = await createEditableSimpleProduct(adminPage, sku, `Embed ${sku}`);

      await gotoPage(adminPage, `/admin/catalog/products/edit/${id}`);

      const { id: editorId } = await richTextEditor(adminPage);

      const inEditor = await adminPage.evaluate(({ editorId, payload }) => {
        window.__xss = 0;

        const editor = tinymce.get(editorId);
        editor.setContent(payload);
        editor.fire('change');
        editor.save();

        return editor.getContent();
      }, { editorId, payload: PAYLOAD });

      expectSafeRichText(inEditor);
      expect(await adminPage.evaluate(() => window.__xss)).toBe(0);

      await clickSave(adminPage, 'Save Product');
      await expect(adminPage.locator('#app').getByText(/Product updated successfully/i)).toBeVisible({ timeout: 20000 });

      await gotoPage(adminPage, `/admin/catalog/products/edit/${id}`);

      const { content: afterSave } = await richTextEditor(adminPage, editorId);

      expectSafeRichText(afterSave);
      expect(await adminPage.evaluate(() => window.__xss ?? 0)).toBe(0);
    } finally {
      await deleteProductBySku(adminPage, sku);
    }
  });
});

test('retains source indentation and blank lines after a formatting-only product edit', async ({ adminPage }) => {
  const sku = `source-${generateUid()}`;
  const original = '<p>Details</p>\n<ul>\n<li>First</li>\n<li>Second</li>\n</ul>';
  const source = '<p>\n    Details\n</p>\n\n<ul>\n    <li>First</li>\n    <li>Second</li>\n</ul>';

  try {
    const id = await createEditableSimpleProduct(adminPage, sku, `Source ${sku}`);
    const url = `/admin/catalog/products/edit/${id}`;

    await gotoPage(adminPage, url);
    await richTextEditor(adminPage);

    const open = adminPage.getByRole('button', { name: 'Source code' }).first();
    const dialog = adminPage.locator('.tox-dialog');
    const textarea = dialog.getByRole('textbox');

    for (const html of [original, source]) {
      await open.click();
      await textarea.fill(html);
      await dialog.getByRole('button', { name: 'Save' }).click();
      await open.click();
      await expect(textarea).toHaveValue(html);
      await dialog.getByRole('button', { name: 'Cancel' }).click();

      await clickSave(adminPage, 'Save Product');
      await expect(adminPage.locator('#app').getByText(/Product updated successfully/i)).toBeVisible({ timeout: 20000 });
      await gotoPage(adminPage, url);
      await richTextEditor(adminPage);
    }

    await open.click();
    await expect(textarea).toHaveValue(source);

    await adminPage.setViewportSize({ width: 1280, height: 500 });
    await textarea.fill(source.repeat(80));
    await textarea.evaluate(el => el.scrollTop = 0);
    const main = adminPage.locator('#main-content');
    const scrollTop = () => main.evaluate(el => el.scrollTop);
    const initial = await scrollTop();
    const header = adminPage.locator('.js-sticky-header');
    const box = await header.boundingBox();
    const y = box.y + box.height / 2;

    await adminPage.mouse.move(640, y);
    await adminPage.mouse.wheel(0, 300);
    await expect.poll(() => textarea.evaluate(el => el.scrollTop)).toBeGreaterThan(0);
    expect(await scrollTop()).toBe(initial);

    await adminPage.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await adminPage.mouse.wheel(0, initial > 0 ? -300 : 300);
    await expect.poll(scrollTop).not.toBe(initial);
  } finally {
    await deleteProductBySku(adminPage, sku);
  }
});

test('preserves multiline plain text pasted into Source code across product saves', async ({ adminPage }) => {
  const sku = `paste-${generateUid()}`;
  const text = [
    '## Summary:',
    'Click the "Source code" button (<>) in the editor toolbar.',
    '',
    '## Test Environment:',
    '- UnoPim Version: 3.x',
    '- Mode: Production',
    '',
    'Possible cause (from code, not confirmed)',
    '- Opening a TinyMCE dialog adds tox-dialog__disable-scroll to <body>.',
    '  Check step\u00a04.',
  ].join('\n');

  try {
    const id = await createEditableSimpleProduct(adminPage, sku, `Paste ${sku}`);
    const url = `/admin/catalog/products/edit/${id}`;
    await gotoPage(adminPage, url);
    const { id: editorId } = await richTextEditor(adminPage);
    const open = adminPage.getByRole('button', { name: 'Source code' }).first();
    const dialog = adminPage.locator('.tox-dialog');
    const textarea = dialog.getByRole('textbox');

    await open.click();
    await textarea.fill(text.replace('\n\n', '\n\n\n'));
    await dialog.getByRole('button', { name: 'Save' }).click();

    const checkLines = async () => {
      const visible = await adminPage.evaluate(id => tinymce.get(id).getBody().innerText, editorId);
      expect(visible.replaceAll('\u00a0', ' ')).toBe(text.replaceAll('\u00a0', ' '));
      await open.click();
      const html = await textarea.inputValue();
      expect(html).toContain('## Summary:<br>\nClick');
      expect(html).toContain('</p>\n\n<p>## Test Environment:');
      expect(html).toContain('&lt;body&gt;');
      await dialog.getByRole('button', { name: 'Cancel' }).click();
    };

    await checkLines();
    await clickSave(adminPage, 'Save Product');
    await expect(adminPage.locator('#app').getByText(/Product updated successfully/i)).toBeVisible({ timeout: 20000 });
    await gotoPage(adminPage, url);
    await richTextEditor(adminPage, editorId);
    await checkLines();
  } finally {
    await deleteProductBySku(adminPage, sku);
  }
});
