const { test, expect } = require('../../utils/fixtures');
const { clickSave, clickSaveAndExpect } = require('../../utils/helpers');
const fs = require('fs');
const path = require('path');

/**
 * Appearance settings — logo upload / delete via drag-and-drop.
 *
 * Regression guard for the stale-cache bug: getConfigData() reads through the
 * cached CoreConfigRepository, but AppearanceController writes with raw Eloquent.
 * Without an explicit cache invalidation the uploaded logo kept serving the old
 * (or deleted) path, so uploads did not reflect and deletes never fell back to
 * the default UnoPim logo. These tests drive the real UI and assert the change
 * is visible on the very next page load — no manual cache:clear.
 *
 * Upload is performed by dropping a file on the "Add Image" tile so the test is
 * independent of whether MagicAI is enabled (which turns the click into a modal),
 * and it doubles as coverage for the drag-and-drop feature.
 */
test.describe('Appearance — admin logo', { tag: '@global-state' }, () => {
  const SETTINGS_URL = '/admin/configuration/system/system.appearance';
  const FIXTURE_B64 = fs.readFileSync(path.resolve(__dirname, '../../assets/dotted.png')).toString('base64');

  const gotoSettings = (page) =>
    page.goto(SETTINGS_URL, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});

  test('rejects external resources before saving appearance', async ({ adminPage }) => {
    await gotoSettings(adminPage);
    await adminPage.locator('#custom_css').fill('body { background: url(image.png); }');
    await clickSave(adminPage, 'Save changes');
    await expect(adminPage.getByText('Enter valid CSS without external resources.').first()).toBeVisible();
  });

  const logoImage = (page) => page.locator('img[src*="/storage/configuration/"]').first();
  const unsavedBar = (page) => page.getByText('You have unsaved changes');

  /**
   * Drop a file onto the first "Add Image" tile and wait for the preview to render.
   * Pass `size` to drop a blank file of that many bytes instead, without waiting for a preview.
   */
  async function dropLogo(page, size = null) {
    await expect(page.getByText('Add Image').first()).toBeVisible({ timeout: 15000 });

    await page.evaluate(({ b64, size }) => {
      let arr;
      if (size) {
        arr = new Uint8Array(size);
      } else {
        const bin = atob(b64);
        arr = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) {
          arr[i] = bin.charCodeAt(i);
        }
      }
      const file = new File([arr], 'logo.png', { type: 'image/png' });
      const dt = new DataTransfer();
      dt.items.add(file);
      const tile = [...document.querySelectorAll('label')].find((l) => /Add Image/.test(l.textContent));
      tile.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt }));
      tile.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
    }, { b64: FIXTURE_B64, size });

    if (size) {
      return;
    }

    // Preview tile (data URL) confirms the dropped file was accepted.
    await expect(page.locator('img[src^="data:"]').first()).toBeVisible({ timeout: 15000 });

    // The item mounts and copies the File into its hidden multipart input; wait for
    // that to complete so the submit below actually carries the file (avoids a race).
    await expect
      .poll(async () =>
        page.evaluate(() =>
          [...document.querySelectorAll('input[type="file"]')].some((i) => i.files && i.files.length > 0),
        ),
      )
      .toBe(true);
  }

  /** Remove the currently uploaded logo via the tile's hover delete control, then save. */
  async function deleteLogoIfPresent(page) {
    const tile = logoImage(page);
    if (await tile.count() === 0) {
      return;
    }

    await tile.hover();
    await page.locator('.icon-delete').first().click();

    await expect(unsavedBar(page)).toBeVisible({ timeout: 15000 });
    await clickSaveAndExpect(page, 'Save changes', /Appearance updated successfully/i, /system-settings/);
    await gotoSettings(page);
  }

  /**
   * The unsaved-changes bar slides in on a CSS transition; clicking "Save
   * changes" before it has actually mounted races Playwright's own actionability
   * retries against the debounced dirty-check re-render, which can detach the
   * button mid-click. Waiting for the bar first removes the race.
   */
  async function uploadLogoAndSave(page) {
    await dropLogo(page);
    await expect(unsavedBar(page)).toBeVisible({ timeout: 15000 });
    await clickSaveAndExpect(page, 'Save changes', /Appearance updated successfully/i, /system-settings/);
  }

  test.afterEach(async ({ adminPage }) => {
    // Leave the instance on the default logo regardless of assertion outcome.
    await gotoSettings(adminPage);
    await deleteLogoIfPresent(adminPage);
  });

  test('dropped logo reflects on the next load without clearing cache', async ({ adminPage }) => {
    await gotoSettings(adminPage);
    await deleteLogoIfPresent(adminPage);

    await uploadLogoAndSave(adminPage);

    // Fresh navigation — proves the cached config read was invalidated on save.
    await gotoSettings(adminPage);

    const logo = logoImage(adminPage);
    await expect(logo).toBeVisible({ timeout: 15000 });

    // The served file must actually decode (naturalWidth > 0 == real 200, not a broken/cached path).
    await expect
      .poll(async () => logo.evaluate((img) => img.complete && img.naturalWidth), { timeout: 15000 })
      .toBeGreaterThan(0);
  });

  test('saving does not flash a false "not saved" error before the success redirect', async ({ adminPage }) => {
    await gotoSettings(adminPage);
    await deleteLogoIfPresent(adminPage);

    await dropLogo(adminPage);

    await adminPage.route('**/admin/configuration/system/system.appearance', async (route) => {
      const method = route.request().method();

      if (method !== 'GET' && method !== 'HEAD') {
        await new Promise((resolve) => setTimeout(resolve, 1500));
      }

      await route.continue();
    });

    const errorToast = adminPage
      .locator('#app')
      .getByText(/were not saved|review the highlighted fields/i);

    const saveButton = adminPage.locator('[data-unsaved-save]');
    await expect(saveButton).toBeVisible({ timeout: 15000 });
    await saveButton.click();

    const errorSeen = await Promise.race([
      errorToast.first().waitFor({ state: 'visible', timeout: 6000 }).then(() => true).catch(() => false),
      adminPage.waitForURL(/configuration\/system/, { timeout: 20000 }).then(() => false),
    ]);

    expect(errorSeen).toBe(false);

    await adminPage.waitForURL(/configuration\/system/, { timeout: 20000 });
  });

  test('rejects an oversized logo in the browser before anything is uploaded', async ({ adminPage }) => {
    await gotoSettings(adminPage);
    await deleteLogoIfPresent(adminPage);

    const scanRequests = [];
    adminPage.on('request', (request) => {
      if (request.url().includes('/admin/media/scan')) {
        scanRequests.push(request.url());
      }
    });

    await dropLogo(adminPage, 2048 * 1024 + 1);

    await expect(adminPage.getByText('The uploaded file exceeds the maximum allowed size of 2 MB.')).toBeVisible({
      timeout: 15000,
    });

    await expect(adminPage.locator('img[src^="data:"]')).toHaveCount(0);
    await expect(unsavedBar(adminPage)).toHaveCount(0);
    expect(scanRequests).toHaveLength(0);
  });

  test('keeps the saved logo when its replacement is oversized', async ({ adminPage }) => {
    await gotoSettings(adminPage);
    await deleteLogoIfPresent(adminPage);
    await uploadLogoAndSave(adminPage);
    await gotoSettings(adminPage);

    const logo = logoImage(adminPage);
    await expect(logo).toBeVisible({ timeout: 15000 });
    const savedSrc = await logo.getAttribute('src');

    const replaceInput = adminPage.locator('input[type="file"][name="logo_image[]"]');
    await replaceInput.setInputFiles({ name: 'large.png', mimeType: 'image/png', buffer: Buffer.alloc(2048 * 1024 + 1) });

    await expect(adminPage.getByText('The uploaded file exceeds the maximum allowed size of 2 MB.')).toBeVisible();
    await expect.poll(() => replaceInput.evaluate((input) => input.files.length)).toBe(0);

    const response = adminPage.waitForResponse(
      (res) => res.url().includes('/system.appearance') && res.request().method() === 'POST',
    );
    await replaceInput.evaluate((input) => input.form.requestSubmit());
    expect((await response).status()).toBeLessThan(400);

    await gotoSettings(adminPage);
    await expect(logoImage(adminPage)).toHaveAttribute('src', savedSrc);
  });

  test('deleting the logo falls back to the default and restores the upload tile', async ({ adminPage }) => {
    await gotoSettings(adminPage);
    await deleteLogoIfPresent(adminPage);

    // Arrange: upload a logo so there is something to delete.
    await uploadLogoAndSave(adminPage);
    await gotoSettings(adminPage);
    await expect(logoImage(adminPage)).toBeVisible({ timeout: 15000 });

    // Act: delete it.
    await deleteLogoIfPresent(adminPage);

    // Assert: no custom logo left (fell back to default) and the browse tile is back.
    await expect(logoImage(adminPage)).toHaveCount(0);
    await expect(adminPage.getByText('Add Image').first()).toBeVisible({ timeout: 15000 });
  });
});
