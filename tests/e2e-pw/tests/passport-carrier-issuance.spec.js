// "Issue QR code" on the passport versions page: issuing downloads the carrier and records it, and the action
// is replaced by a reason while public publication is off. Prereq: scripts/seed-dpp-e2e.php.
// Tagged @global-state because it switches public publication off store-wide for one test.
const fs = require('node:fs/promises');
const {
  test,
  expect,
  generateUid,
  DPP_FAMILY,
  createProduct,
  fillDppField,
  saveProduct,
  gotoProductEdit,
  settingsIdByCode,
  passportLocaleMap,
  publishAndWait,
  passportRowForSku,
  withFamilyPage,
} = require('../fixtures/passport');

const SETTINGS_URL = '/admin/configuration/system-settings/digital_product_passport.publication';

/** Toggle public publication through the real settings-save endpoint. */
async function setPublicPublication(page, on) {
  await page.goto('/admin/dashboard', { waitUntil: 'domcontentloaded' });

  const cookies = await page.context().cookies();
  const xsrf = decodeURIComponent((cookies.find((c) => c.name === 'XSRF-TOKEN') || {}).value || '');

  const response = await page.request.put(SETTINGS_URL, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf },
    data: { general: { publication: { settings: { enabled: on ? '1' : '0' } } } },
    maxRedirects: 0,
  });

  expect(response.status(), 'settings save').toBeLessThan(400);
}

/** One of the versions page cards, found by its heading. */
function section(page, title) {
  return page.locator('#app div.box-shadow', { has: page.getByRole('heading', { name: title, exact: true }) });
}

test.describe.serial('DPP carrier issuance', { tag: '@global-state' }, () => {
  let publication;

  test.beforeAll(async ({ browser }) => {
    await withFamilyPage(browser, async (page) => {
      await setPublicPublication(page, true);
    });
  });

  test.afterAll(async ({ browser }) => {
    // Restore the seed default for the specs that follow.
    await withFamilyPage(browser, async (page) => {
      await setPublicPublication(page, true);
    });
  });

  test('issuing a QR code downloads it and lists the issuance', async ({ adminPage }) => {
    test.setTimeout(120000);

    const page = adminPage;
    const sku = `carrier_${generateUid()}`;

    await page.goto('/admin/dashboard', { waitUntil: 'domcontentloaded' });
    const channelId = await settingsIdByCode(page, '/admin/settings/channels', 'default');

    const product = await createProduct(page, DPP_FAMILY.name, sku);
    await fillDppField(page, 'dpp_manufacturer_name', 'Acme Corp');
    await saveProduct(page);

    await gotoProductEdit(page, product.id);
    const localeMap = await passportLocaleMap(page);
    const rows = await publishAndWait(page, product.id, channelId, [localeMap.en_US], { expected: 1, codes: ['en_US'] });
    expect(rows.length, 'published locale').toBe(1);

    publication = await passportRowForSku(page, sku);
    expect(publication, 'publication row').toBeTruthy();

    await page.goto(`/admin/catalog/passports/${publication.id}/versions`, { waitUntil: 'domcontentloaded' });
    await expect(section(page, 'Issued QR codes')).toContainText('No QR codes have been issued yet.');

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      section(page, 'Releases').getByRole('button', { name: 'Issue QR code' }).click(),
    ]);

    expect(download.suggestedFilename()).toBe(`passport-${publication.uuid}-r1.svg`);
    expect(await fs.readFile(await download.path(), 'utf8')).toContain('<svg');

    await page.reload({ waitUntil: 'domcontentloaded' });

    const issued = section(page, 'Issued QR codes');
    await expect(issued).toContainText(`/p/${publication.uuid}/r/1`);
    await expect(issued).not.toContainText('No QR codes have been issued yet.');
  });

  test('the button gives way to a reason while public publication is off', async ({ adminPage }) => {
    const page = adminPage;

    await setPublicPublication(page, false);

    await page.goto(`/admin/catalog/passports/${publication.id}/versions`, { waitUntil: 'domcontentloaded' });

    const releases = section(page, 'Releases');
    await expect(releases).toContainText('A QR code cannot be issued while public publication is off for this channel.');
    await expect(releases.getByRole('button', { name: 'Issue QR code' })).toHaveCount(0);

    // What was already printed stays on record.
    await expect(section(page, 'Issued QR codes')).toContainText(`/p/${publication.uuid}/r/1`);
  });
});
