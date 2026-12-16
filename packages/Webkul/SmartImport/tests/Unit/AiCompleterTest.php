<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Webkul\Core\RequestMemo;
use Webkul\MagicAI\Facades\MagicAI;
use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Completers\AiCompleter;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Models\SmartImportRecipe;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunAnalyser;

beforeEach(function (): void {
    $this->owner = $this->createAdminWithPermissions(permissions: ['dashboard', 'ai-agent']);

    $this->actingAs($this->owner, 'admin');

    config(['smart_import.ai.enabled' => true]);

    magicAiEnabled(true);
});

function magicAiEnabled(bool $enabled): void
{
    DB::table('core_config')->updateOrInsert(
        ['code' => 'general.magic_ai.settings.enabled'],
        ['value' => $enabled ? '1' : '0', 'created_at' => now(), 'updated_at' => now()],
    );

    app(RequestMemo::class)->forget('core_config.');
}

function aiUploadedRun(?int $adminId, string $csv): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', $csv);

    return SmartImportRun::query()->forceCreate(['admin_id' => $adminId, 'file_name' => 'erp.csv', 'file_path' => $path, 'state' => RunState::Uploaded]);
}

function aiRun(int $adminId, string $csv): SmartImportRun
{
    $run = aiUploadedRun($adminId, $csv);

    app(RunAnalyser::class)->analyse($run);

    return $run->refresh();
}

function aiAnswers(string $answer, ?array &$prompts = null): void
{
    $prompts = [];

    MagicAI::shouldReceive('useDefault')->andReturnSelf();
    MagicAI::shouldReceive('setSystemPrompt')->andReturnSelf();
    MagicAI::shouldReceive('setPrompt')->andReturnUsing(function (string $prompt) use (&$prompts): mixed {
        $prompts[] = $prompt;

        return MagicAI::getFacadeRoot();
    });
    MagicAI::shouldReceive('ask')->andReturn($answer);
}

function aiTargets(SmartImportRun $run): array
{
    return array_column($run->definition['targets'], 'to', 'from');
}

it('does nothing when disabled', function (): void {
    config(['smart_import.ai.enabled' => false]);
    MagicAI::shouldReceive('useDefault')->never();

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku'])
        ->and($run->analysis['matches'])->toBe(['SKU' => 'name']);
});

it('does nothing when MagicAI is off', function (): void {
    magicAiEnabled(false);
    MagicAI::shouldReceive('useDefault')->never();

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku']);
});

it('does nothing for an admin without the AI permission', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard', 'data_transfer.smart_imports.create']);
    $this->actingAs($admin, 'admin');
    MagicAI::shouldReceive('useDefault')->never();

    $run = aiRun($admin->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku'])
        ->and($run->analysis['matches'])->toBe(['SKU' => 'name']);
});

it('asks the AI with the permission of the run owner, not of the admin the worker last served', function (?bool $ownerMayUseAi, bool $asked): void {
    $worker = $this->createAdminWithPermissions(permissions: ['dashboard', ...($asked ? [] : ['ai-agent'])]);
    $owner = $ownerMayUseAi === null ? null : $this->createAdminWithPermissions(permissions: ['dashboard', ...($ownerMayUseAi ? ['ai-agent'] : [])]);

    $this->actingAs($worker, 'admin');

    if ($asked) {
        aiAnswers('{"Teile-Bez.":"name"}');
    } else {
        MagicAI::shouldReceive('useDefault')->never();
    }

    $run = aiUploadedRun($owner?->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    (new AnalyseRun($run))->handle();

    expect(auth()->guard('admin')->id())->toBe($worker->id);
    $run->refresh();

    if ($owner === null) {
        expect($run->state)->toBe(RunState::Failed)
            ->and($run->definition)->toBeNull();
    } else {
        expect(array_key_exists('Teile-Bez.', aiTargets($run)))->toBe($asked);
    }
})->with([
    'owner without the permission' => [false, false],
    'owner with the permission'    => [true, true],
    'run without an owner'         => [null, false],
]);

it('maps only columns nothing else mapped', function (): void {
    aiAnswers('{"Teile-Bez.":"name","SKU":"price"}');

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku', 'Teile-Bez.' => 'name'])
        ->and($run->analysis['matches'])->toBe(['SKU' => 'name', 'Teile-Bez.' => 'ai']);
});

it('accepts an answer wrapped in a code fence', function (): void {
    aiAnswers("```json\n{\"Teile-Bez.\":\"name\"}\n```");

    expect(aiTargets(aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n")))->toHaveKey('Teile-Bez.');
});

it('ignores answers it cannot use', function (string $csv, string $answer, array $expected): void {
    aiAnswers($answer);

    $run = aiRun($this->owner->id, $csv);

    expect(aiTargets($run))->toBe($expected)
        ->and($run->analysis['matches'])->not->toContain('ai');
})->with([
    'unknown target'     => ["SKU,Teile-Bez.\nA-1,Bohrer\n", '{"Teile-Bez.":"no_such_field"}', ['SKU' => 'sku']],
    'column not in file' => ["SKU,Teile-Bez.\nA-1,Bohrer\n", '{"Ghost":"name"}', ['SKU' => 'sku']],
    'slot already taken' => ["SKU,Name,Teile-Bez.\nA-1,Drill,Bohrer\n", '{"Teile-Bez.":"name"}', ['SKU' => 'sku', 'Name' => 'name']],
    'values do not fit'  => ["Teile-Bez.\nhttps://shop.test/a\n", '{"Teile-Bez.":"name"}', []],
    'not JSON'           => ["SKU,Teile-Bez.\nA-1,Bohrer\n", 'Sorry, I cannot help with that.', ['SKU' => 'sku']],
    'not a map'          => ["SKU,Teile-Bez.\nA-1,Bohrer\n", '["name"]', ['SKU' => 'sku']],
]);

it('reports a provider failure and still completes the analysis', function (): void {
    Exceptions::fake();

    MagicAI::shouldReceive('useDefault')->andReturnSelf();
    MagicAI::shouldReceive('setSystemPrompt')->andReturnSelf();
    MagicAI::shouldReceive('setPrompt')->andReturnSelf();
    MagicAI::shouldReceive('ask')->andThrow(new RuntimeException('provider down'));

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku']);

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'provider down');
});

it('sends headers and only the configured samples', function (int $samples, int $expected): void {
    config(['smart_import.ai.samples' => $samples]);
    aiAnswers('{}', $prompts);

    aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer1\nA-2,Bohrer2\nA-3,Bohrer3\nA-4,Bohrer4\nA-5,Bohrer5\n");

    expect($prompts)->toHaveCount(1)
        ->and($prompts[0])->toContain('Teile-Bez.')->not->toContain('A-1')
        ->and(substr_count($prompts[0], 'Bohrer'))->toBe($expected);
})->with([
    'no samples'    => [0, 0],
    'three samples' => [3, 3],
]);

it('cuts a header that is too long before sending it', function (): void {
    aiAnswers('{}', $prompts);

    $long = str_repeat('x', 300);

    app(AiCompleter::class)->complete(
        new DetectedTable('csv', 1, ['SKU', $long]),
        [new ColumnProfile('SKU', 1, 1, ['A-1']), new ColumnProfile($long, 1, 1, ['Drill'])],
        ['version' => 1, 'targets' => [['from' => 'SKU', 'to' => 'sku']], 'defaults' => ['family' => 'default']],
        [],
    );

    expect($prompts)->toHaveCount(1)
        ->and($prompts[0])->toContain(str_repeat('x', 120))->not->toContain(str_repeat('x', 121));
});

it('asks nothing when every column is mapped', function (): void {
    MagicAI::shouldReceive('useDefault')->never();

    aiRun($this->owner->id, "SKU,Name\nA-1,Drill\n");
});

it('never asks about or maps a column the user skipped', function (): void {
    aiAnswers('{"Teile-Bez.":"name","Notiz":"description"}', $prompts);

    $result = app(AiCompleter::class)->complete(
        new DetectedTable('csv', 1, ['SKU', 'Teile-Bez.', 'Notiz']),
        [new ColumnProfile('SKU', 1, 1, ['A-1']), new ColumnProfile('Teile-Bez.', 1, 1, ['Bohrer']), new ColumnProfile('Notiz', 1, 1, ['Stark'])],
        ['version' => 1, 'targets' => [['from' => 'SKU', 'to' => 'sku']], 'defaults' => ['family' => 'default'], 'options' => ['skipped' => ['Teile-Bez.']]],
        [],
    );

    expect($prompts)->toHaveCount(1)
        ->and($prompts[0])->toContain('Notiz')->not->toContain('Teile-Bez.')
        ->and(array_column($result['definition']['targets'], 'from'))->not->toContain('Teile-Bez.')
        ->and($result['reasons'])->not->toHaveKey('Teile-Bez.');
});

it('asks nothing for a file matched by a saved mapping', function (): void {
    MagicAI::shouldReceive('useDefault')->never();

    SmartImportRecipe::query()->forceCreate([
        'name'        => 'erp',
        'fingerprint' => (new DetectedTable('csv', 1, ['SKU', 'Teile-Bez.']))->fingerprint(),
        'admin_id'    => $this->owner->id,
        'definition'  => ['version' => 1, 'targets' => [['from' => 'SKU', 'to' => 'sku']], 'defaults' => ['family' => 'default']],
    ]);

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect($run->analysis['source'])->toBe('saved')
        ->and(aiTargets($run))->toBe(['SKU' => 'sku']);
});
