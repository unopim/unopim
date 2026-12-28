import { test } from 'node:test';
import assert from 'node:assert/strict';
import { dropdownPlacement } from '../../packages/Webkul/Installer/src/Resources/assets/js/utils/dropdown.js';

test('opens above when the installer panel clips the space below the field', () => {
    const panel = { top: 213, bottom: 697 };
    const field = { top: 601, bottom: 641 };

    assert.deepEqual(dropdownPlacement(field, panel, 960, 200), { direction: 'above', height: 200 });
});

test('opens below when the full menu fits', () => {
    const panel = { top: 120, bottom: 600 };
    const field = { top: 330, bottom: 370 };

    assert.deepEqual(dropdownPlacement(field, panel, 720, 200), { direction: 'below', height: 200 });
});

test('limits the menu to the larger visible space when neither side fits', () => {
    const field = { top: 215, bottom: 255 };

    assert.deepEqual(dropdownPlacement(field, { top: 120, bottom: 480 }, 360, 200), { direction: 'below', height: 105 });
    assert.deepEqual(dropdownPlacement(field, { top: 120, bottom: 330 }, 360, 200), { direction: 'above', height: 95 });
});

test('uses viewport bounds for a menu rendered outside the scrolling panel', () => {
    const field = { top: 324, bottom: 364 };

    assert.deepEqual(dropdownPlacement(field, null, 550, 200), { direction: 'above', height: 200 });
});
