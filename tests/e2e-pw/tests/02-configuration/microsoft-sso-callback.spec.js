const { test, expect } = require('../../utils/fixtures');
const { gotoPage } = require('../../utils/helpers');

const cases = [
  { name: 'uses the Clipboard API in a secure context', secure: true, rejects: false, methods: ['clipboard'] },
  { name: 'uses the fallback in an insecure context', secure: false, rejects: false, methods: ['copy'] },
  { name: 'uses the fallback when the Clipboard API rejects', secure: true, rejects: true, methods: ['clipboard', 'copy'] },
];

for (const { name, secure, rejects, methods } of cases) {
  test(`Microsoft SSO redirect URI copy ${name}`, async ({ adminPage, baseURL }) => {
    await gotoPage(adminPage, `${baseURL.replace(/\/$/, '')}/admin/configuration/general/microsoft_sso`);

    const field = adminPage.getByRole('textbox', { name: 'Redirect URI', exact: true });
    await expect(field).toHaveValue(/\/admin\/login\/sso\/microsoft\/callback$/);
    const redirectUri = await field.inputValue();

    await adminPage.evaluate(({ secure, rejects }) => {
      window.clipboardCalls = [];

      Object.defineProperty(window, 'isSecureContext', { configurable: true, value: secure });
      Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: {
          async writeText(text) {
            window.clipboardCalls.push({ method: 'clipboard', text });

            if (rejects) {
              throw new Error('Clipboard write rejected');
            }
          },
        },
      });

      document.execCommand = (method) => {
        const input = document.activeElement;
        const text = input.value?.slice(input.selectionStart, input.selectionEnd);
        window.clipboardCalls.push({ method, text });
        return method === 'copy';
      };
    }, { secure, rejects });

    const copyButton = adminPage.getByRole('button', { name: 'Copy', exact: true });
    await copyButton.click();

    await expect(copyButton).toHaveAttribute('title', 'Copied to clipboard');
    expect(await adminPage.evaluate(() => window.clipboardCalls)).toEqual(
      methods.map(method => ({ method, text: redirectUri })),
    );
  });
}
