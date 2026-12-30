<?php

use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Support\ConfidenceThreshold;
use Webkul\Core\Models\CoreConfig;

/**
 * Set the minimum confidence for this test.
 */
function confidenceThreshold(?string $value): void
{
    CoreConfig::query()->where('code', 'general.magic_ai.agentic_pim.confidence_threshold')->delete();

    if ($value !== null) {
        CoreConfig::query()->create([
            'code'  => 'general.magic_ai.agentic_pim.confidence_threshold',
            'value' => $value,
        ]);
    }
}

it('reads the configured confidence threshold', function (?string $configured, float $expected): void {
    confidenceThreshold($configured);

    expect(ConfidenceThreshold::fromConfig())->toBe($expected);
})->with([
    'unset'        => [null, ConfidenceThreshold::DEFAULT],
    'strict'       => ['0.8', 0.8],
    'lenient'      => ['0.5', 0.5],
    'zero'         => ['0', ConfidenceThreshold::DEFAULT],
    'above one'    => ['1.5', ConfidenceThreshold::DEFAULT],
    'not a number' => ['high', ConfidenceThreshold::DEFAULT],
]);

it('holds image drafts for review below the configured threshold', function (): void {
    $context = new ImageProductContext(confidence: ['name' => 0.75, 'color' => 0.85]);

    confidenceThreshold('0.7');
    expect($context->requiresReview())->toBeFalse();

    confidenceThreshold('0.8');
    expect($context->requiresReview())->toBeTrue()
        ->and($context->lowConfidenceFields())->toBe(['name']);
});

it('still honours an explicit threshold', function (): void {
    confidenceThreshold('0.9');

    expect((new ImageProductContext(confidence: ['name' => 0.75]))->requiresReview(0.5))->toBeFalse();
});
