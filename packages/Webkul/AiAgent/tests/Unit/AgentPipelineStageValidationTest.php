<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Webkul\AiAgent\Http\Requests\AgentForm;
use Webkul\AiAgent\Pipelines\Stages\BuildPromptStage;
use Webkul\AiAgent\Pipelines\Stages\ValidateInputStage;

it('rejects agent pipeline entries that are not pipeline stages', function (mixed $stage) {
    $validator = Validator::make(['pipeline' => [$stage]], (new AgentForm)->rules());

    expect($validator->errors()->has('pipeline.0'))->toBeTrue();
})->with([
    'facade static callable' => [[Schema::class, 'dropAllTables']],
    'arbitrary class'        => [Cache::class],
    'stage with arguments'   => [ValidateInputStage::class.':injected'],
    'unknown class'          => ['App\\Missing\\Stage'],
]);

it('accepts agent pipeline entries that implement the pipeline stage contract', function () {
    $validator = Validator::make(
        ['pipeline' => [ValidateInputStage::class, BuildPromptStage::class]],
        (new AgentForm)->rules()
    );

    expect($validator->errors()->has('pipeline.0'))->toBeFalse()
        ->and($validator->errors()->has('pipeline.1'))->toBeFalse();
});
