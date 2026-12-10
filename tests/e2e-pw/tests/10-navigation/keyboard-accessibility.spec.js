const { test, expect } = require('../../utils/fixtures');

const localeDialog = (page) => page.getByRole('dialog').filter({ hasText: 'Create Locale' });

const focusedInside = (dialog) => dialog.evaluate((element) => element.contains(document.activeElement));

test.describe('Keyboard accessibility', () => {
  test('the skip link is the first stop and moves focus to the main content', async ({ adminPage }) => {
    await adminPage.goto('/admin/dashboard');
    await adminPage.keyboard.press('Tab');

    const skip = adminPage.getByRole('link', { name: 'Skip to main content' });

    await expect(skip).toBeFocused();
    expect((await skip.boundingBox()).width).toBeGreaterThan(20);

    const pageRequests = [];

    adminPage.on('request', (request) => {
      if (request.resourceType() === 'fetch' && new URL(request.url()).pathname === '/admin/dashboard') {
        pageRequests.push(request.url());
      }
    });

    await adminPage.keyboard.press('Enter');
    await adminPage.waitForLoadState('networkidle');

    await expect(adminPage).toHaveURL(/#main-content$/);
    expect(await adminPage.evaluate(() => document.activeElement?.id)).toBe('main-content');
    expect(pageRequests).toEqual([]);
  });

  test('a modal keeps focus inside and returns it to the opener on Escape', async ({ adminPage }) => {
    await adminPage.goto('/admin/settings/locales');

    const opener = adminPage.getByRole('button', { name: 'Create Locale' });

    await opener.click();

    const dialog = localeDialog(adminPage);

    await expect(dialog).toBeVisible();
    await expect.poll(() => focusedInside(dialog)).toBe(true);

    for (let i = 0; i < 12; i++) {
      await adminPage.keyboard.press('Tab');
      expect(await focusedInside(dialog)).toBe(true);
    }

    for (let i = 0; i < 4; i++) {
      await adminPage.keyboard.press('Shift+Tab');
      expect(await focusedInside(dialog)).toBe(true);
    }

    await adminPage.keyboard.press('Escape');

    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();
  });

  test('the modal close control works from the keyboard', async ({ adminPage }) => {
    await adminPage.goto('/admin/settings/locales');
    await adminPage.getByRole('button', { name: 'Create Locale' }).click();

    const dialog = localeDialog(adminPage);
    const close = dialog.getByRole('button', { name: 'Close' });

    await expect(close).toBeVisible();
    await close.focus();
    await adminPage.keyboard.press('Enter');

    await expect(dialog).toBeHidden();
  });

  test('a popup rendered outside the modal keeps its own Tab navigation', async ({ adminPage }) => {
    await adminPage.goto('/admin/settings/locales');
    await adminPage.getByRole('button', { name: 'Create Locale' }).click();
    await expect(localeDialog(adminPage)).toBeVisible();

    await adminPage.evaluate(() => {
      const popup = document.createElement('div');

      popup.id = 'e2e-teleported-popup';
      popup.innerHTML = '<button type="button">First</button><button type="button">Second</button>';
      document.body.appendChild(popup);
      popup.querySelector('button').focus();
    });

    await adminPage.keyboard.press('Tab');

    expect(await adminPage.evaluate(() => document.activeElement?.textContent)).toBe('Second');

    await adminPage.evaluate(() => document.getElementById('e2e-teleported-popup')?.remove());
  });

  test('a delete confirmation opens on the safe choice and keeps focus inside', async ({ adminPage }) => {
    await adminPage.goto('/admin/settings/locales');

    const trigger = adminPage.locator('span[title="Delete"]').first();

    await trigger.click();

    const confirm = adminPage.getByRole('alertdialog');

    await expect(confirm).toBeVisible();
    await expect(confirm.getByRole('button', { name: 'Cancel' })).toBeFocused();

    for (let i = 0; i < 4; i++) {
      await adminPage.keyboard.press('Tab');
      expect(await focusedInside(confirm)).toBe(true);
    }

    await confirm.getByRole('button', { name: 'Cancel' }).click();

    await expect(confirm).toBeHidden();
  });
});
