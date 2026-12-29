<?php

$view = __DIR__.'/../../../src/Resources/views/configuration/magic-ai/platform/index.blade.php';

it('should auto-fetch models on API key or URL input with a debounced handler (Issue #761)', function () use ($view) {
    $contents = file_get_contents($view);

    expect($contents)->toContain('onCatalogInput(onApiKeyEntered)');
    expect($contents)->toContain('onCatalogInput(onApiUrlEntered)');
    expect($contents)->toContain('this._modelInputTimer = setTimeout(callback, 500)');
});
