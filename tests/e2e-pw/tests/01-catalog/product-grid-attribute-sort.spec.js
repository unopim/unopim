const { test, expect } = require('../../utils/fixtures');
const { xsrfToken } = require('../../utils/category-field-helpers');
const { deleteProductBySku } = require('../../utils/product-helpers');

/**
 * Product DataGrid attribute sorting.
 *
 * Regression: the numeric cast used for sorting was MySQL's bare DECIMAL
 * (DECIMAL(10,0)), which rounds to whole numbers. 2.20 / 2.10 / 2.18 all tied
 * at 2 and the grid looked unsorted. Measurement attributes must also sort on
 * their normalised base value, not the raw amount.
 *
 * Run only this file:
 *   cd tests/e2e-pw && npx playwright test tests/01-catalog/product-grid-attribute-sort.spec.js
 */

const GRID_URL = '/admin/catalog/products';

async function fetchGrid(adminPage, { column, order, columns = [], sku }) {
  const params = new URLSearchParams();

  params.set('sort[column]', column);
  params.set('sort[order]', order);
  params.set('pagination[page]', '1');
  params.set('pagination[per_page]', '50');
  columns.forEach((code) => params.append('managedColumns[]', code));

  if (sku) {
    params.set('filters[sku][]', sku);
  }

  const response = await adminPage.request.get(`${GRID_URL}?${params.toString()}`, {
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
  });

  expect(response.status()).toBe(200);

  return response.json();
}

/** Strip markup from a rendered cell, repeating until stable so nested tags cannot survive. */
function cellText(cell) {
  let text = String(cell ?? '');
  let previous;

  do {
    previous = text;
    text = text.replace(/<[^>]*>/g, '');
  } while (text !== previous);

  return text;
}

/** Pull the leading number out of a rendered cell, e.g. "2.20 Kilogram" -> 2.2 */
function leadingNumber(cell) {
  const text = cellText(cell).replace(/,/g, '').trim();
  const match = text.match(/-?\d+(?:\.\d+)?/);

  return match ? parseFloat(match[0]) : null;
}

function isSorted(values, order) {
  return values.every((value, i) => i === 0 || (order === 'asc' ? values[i - 1] <= value : values[i - 1] >= value));
}

async function ajaxHeaders(adminPage) {
  return {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-XSRF-TOKEN': await xsrfToken(adminPage.context()),
  };
}

async function createTextAttribute(adminPage, code, validation) {
  const response = await adminPage.request.post('/admin/catalog/attributes/create', {
    headers: { 'X-XSRF-TOKEN': await xsrfToken(adminPage.context()) },
    form: { code, type: 'text', validation },
  });

  const id = response.url().match(/attributes\/edit\/(\d+)/)?.[1];

  expect(id, `Creating attribute "${code}" failed: HTTP ${response.status()}`).toBeTruthy();

  return id;
}

async function createProductWithValue(adminPage, sku, code, value) {
  const created = await adminPage.request.post('/admin/catalog/products/create', {
    headers: await ajaxHeaders(adminPage),
    data: { type: 'simple', attribute_family_id: 1, sku },
  });
  const body = await created.json();
  const id = String(body.data?.redirect_url ?? body.redirect_url ?? '').match(/products\/edit\/(\d+)/)?.[1];

  expect(id, `Creating product "${sku}" failed: HTTP ${created.status()}`).toBeTruthy();

  const updated = await adminPage.request.put(`/admin/catalog/products/edit/${id}?channel=default&locale=en_US`, {
    maxRedirects: 0,
    headers: await ajaxHeaders(adminPage),
    data: {
      sku,
      values: {
        common: { sku, url_key: sku, [code]: value },
        channel_locale_specific: {
          default: { en_US: { name: sku, short_description: sku, description: sku, price: { USD: '1' } } },
        },
      },
    },
  });

  expect(updated.status(), `Saving "${sku}" failed: ${await updated.text()}`).toBe(302);
}

test.describe('Product DataGrid numeric text attribute sorting', () => {
  const cases = {
    number: ['10', '100', '9', '2'],
    decimal: ['10.25', '100.5', '9.75', '2.5'],
  };

  for (const [validation, values] of Object.entries(cases)) {
    test(`Text attribute with ${validation} validation sorts numerically`, async ({ adminPage, uid }) => {
      const code = `e2e_sort_${uid}`;
      const skus = values.map((_, index) => `${code}-${index}`);
      const ascending = [...values].sort((a, b) => a - b);

      await adminPage.goto(GRID_URL);

      const attributeId = await createTextAttribute(adminPage, code, validation);

      try {
        for (const [index, value] of values.entries()) {
          await createProductWithValue(adminPage, skus[index], code, value);
        }

        for (const order of ['asc', 'desc']) {
          const expected = order === 'asc' ? ascending : [...ascending].reverse();

          await expect.poll(async () => {
            const grid = await fetchGrid(adminPage, { column: code, order, columns: ['sku', code], sku: code });

            return (grid.records ?? [])
              .filter((row) => skus.includes(row.sku))
              .map((row) => cellText(row[code]).trim());
          }).toEqual(expected);
        }
      } finally {
        for (const sku of skus) {
          await deleteProductBySku(adminPage, sku);
        }

        await adminPage.request.delete(`/admin/catalog/attributes/edit/${attributeId}`, {
          headers: await ajaxHeaders(adminPage),
        });
      }
    });
  }
});

test.describe('Product DataGrid attribute sorting', () => {
  for (const order of ['asc', 'desc']) {
    test(`Measurement attribute (weight) sorts numerically, ${order}`, async ({ adminPage }) => {
      const grid = await fetchGrid(adminPage, { column: 'weight', order, columns: ['sku', 'weight'] });
      const rows = grid.records ?? [];

      expect(rows.length, 'Needs at least 3 products to verify ordering').toBeGreaterThanOrEqual(3);

      // Compare like with like: sorting is on base_data, so only rows that share a
      // unit have a meaningful relationship between the displayed amount and order.
      const withWeight = rows
        .map((row) => ({ text: String(row.weight ?? ''), value: leadingNumber(row.weight) }))
        .filter((row) => row.value !== null);

      expect(withWeight.length, 'Needs at least 3 products with a weight').toBeGreaterThanOrEqual(3);

      const unit = (text) => cellText(text).replace(/[\d.,\s-]/g, '').toLowerCase();
      const sameUnit = withWeight.filter((row) => unit(row.text) === unit(withWeight[0].text));

      expect(isSorted(sameUnit.map((row) => row.value), order),
        `weight values not ${order}: ${sameUnit.map((row) => row.text).join(' | ')}`).toBe(true);
    });
  }

  test('Fractional values are not rounded to whole numbers when sorting', async ({ adminPage }) => {
    const grid = await fetchGrid(adminPage, { column: 'weight', order: 'asc', columns: ['sku', 'weight'] });
    const values = (grid.records ?? [])
      .map((row) => leadingNumber(row.weight))
      .filter((value) => value !== null);

    expect(values.length, 'Needs at least 3 products with a weight').toBeGreaterThanOrEqual(3);

    // With DECIMAL(10,0), 0.012 and 0.6 and 0.9 all collapse to 0/1 and tie, so the
    // sequence would not be monotonic once rows with the same integer part interleave.
    expect(isSorted(values.slice(0, values.length), 'asc')).toBe(true);
  });

  test('Sorting by a measurement attribute does not error', async ({ adminPage }) => {
    const grid = await fetchGrid(adminPage, { column: 'weight', order: 'asc', columns: ['sku', 'weight'] });

    expect(Array.isArray(grid.records)).toBe(true);
  });
});
