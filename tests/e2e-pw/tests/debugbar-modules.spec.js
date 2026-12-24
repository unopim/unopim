const path = require('path');
const { test, expect } = require('@playwright/test');

test('module details expand with the current request labels', async ({ page }) => {
  const root = path.resolve(__dirname, '../../..');
  for (const file of ['debugbar.js', 'widgets.js']) {
    await page.addScriptTag({ path: path.join(root, 'vendor/php-debugbar/php-debugbar/resources', file) });
  }
  await page.addScriptTag({ path: path.join(root, 'packages/Webkul/DebugBar/src/Resources/widgets/modules/widget.js') });

  await page.evaluate(() => {
    const widget = new window.PhpDebugBar.Widgets.ModulesWidget();
    document.body.append(widget.el);
    widget.set('data', {
      labels: { details: 'Détails', models: 'Modèles', views: 'Vues', queries: 'Requêtes' },
      modules: [{ name: 'Catalog', models: ['Product'], views: [], queries: [] }],
    });
  });

  const details = page.getByText('Détails');
  await expect(details).toBeHidden();
  await page.getByText('Catalog').click();
  await expect(details).toBeVisible();
  await expect(page.getByText('Product')).toBeVisible();
  await page.getByText('Catalog').click();
  await expect(details).toBeHidden();
});
