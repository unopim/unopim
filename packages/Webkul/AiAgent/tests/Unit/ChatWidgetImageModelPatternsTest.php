<?php

use Webkul\MagicAI\Support\ModelRecommender;

it('keeps every server side image only model pattern in the chat widget', function (): void {
    $patterns = (new ReflectionClassConstant(ModelRecommender::class, 'IMAGE_ONLY_PATTERNS'))->getValue();

    $widget = file_get_contents(base_path('packages/Webkul/AiAgent/Resources/views/components/chat-widget.blade.php'));

    preg_match('/const AGENTIC_PIM_IMAGE_ONLY_PATTERNS = \[(.*?)\];/s', $widget, $match);

    expect($match)->not->toBeEmpty();

    foreach ($patterns as $pattern) {
        expect($match[1])->toContain($pattern);
    }
});
