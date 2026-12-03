const { test, expect } = require('../../utils/fixtures');

test.describe('System Settings hub', () => {
    test('lists grouped rows, filters on search, and navigates into a row', async ({ adminPage }) => {
        await adminPage.goto('/admin/configuration/system-settings');

        const appearance = adminPage.getByRole('link', { name: /Appearance/i });
        await expect(appearance).toBeVisible();

        // Search filters rows and hides non-matching ones.
        await adminPage.locator('input[data-settings-search]').fill('debug');
        await expect(adminPage.getByRole('link', { name: /Debug/i })).toBeVisible();
        await expect(appearance).toBeHidden();

        // Clear the filter, then navigate into the Appearance row.
        await adminPage.locator('input[data-settings-search]').fill('');
        await expect(appearance).toBeVisible();
        await appearance.click();
        await expect(adminPage).toHaveURL(/\/admin\/configuration\/system\/system\.appearance/);
    });

    test('renders a glyph for every row icon', async ({ adminPage }) => {
        await adminPage.goto('/admin/configuration/system-settings');

        const row = adminPage.getByRole('link', { name: /Completeness Score Colors/i });
        await expect(row).toBeVisible();

        const emptyIcons = await adminPage.locator('[data-settings-row] [class^="icon-"]').evaluateAll((icons) =>
            icons
                .filter((icon) => ['none', 'normal', '""'].includes(getComputedStyle(icon, '::before').content))
                .map((icon) => icon.className),
        );

        expect(emptyIcons).toEqual([]);
    });

    test('opens the generic fields editor for the debug row', async ({ adminPage }) => {
        await adminPage.goto('/admin/configuration/system-settings');

        await adminPage.getByRole('link', { name: /Debug/i }).click();

        // Lands on the generic editor for the debug group and renders its field.
        await expect(adminPage).toHaveURL(/\/admin\/configuration\/system\/system\.debug/);
        await expect(adminPage.getByText(/Debug/i).first()).toBeVisible();
    });
});
