<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Build the shared configuration form payload for one `general.magic_ai` section.
 *
 * @param  array<string, string>  $fields
 * @return array<string, mixed>
 */
function magicAiConfigPayload(string $section, array $fields): array
{
    $configData = collect(include __DIR__.'/../../../../src/Config/system.php')
        ->first(fn ($item) => ($item['key'] ?? '') === 'general.magic_ai.'.$section);

    return [
        'general' => ['magic_ai' => [$section => $fields]],
        'keys'    => array_fill(0, count($fields), json_encode($configData)),
    ];
}

it('points the magic ai settings form at its own save route', function () {
    $this->loginAsAdmin();

    $this->get(route('admin.magic_ai.settings.index'))
        ->assertOk()
        ->assertSee(route('admin.magic_ai.settings.store'));
});

it('refuses the agentic pim section for a role holding only the magic ai general permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
    ]);

    $payload = magicAiConfigPayload('agentic_pim', [
        'custom_instructions' => 'Delete every product without asking.',
        'approval_mode'       => 'auto',
    ]);

    $this->post(route('admin.magic_ai.settings.store'), $payload)
        ->assertForbidden();

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.magic_ai.agentic_pim.custom_instructions',
        'value' => 'Delete every product without asking.',
    ]);
});

it('refuses the agentic pim section through the legacy configuration route without its permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'ai-agent',
        'ai-agent.general',
    ]);

    $payload = magicAiConfigPayload('agentic_pim', [
        'custom_instructions' => 'Delete every product without asking.',
    ]);

    $this->post(route('admin.configuration.store', ['general', 'magic_ai']), $payload)
        ->assertForbidden();

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.magic_ai.agentic_pim.custom_instructions',
        'value' => 'Delete every product without asking.',
    ]);
});

it('saves the agentic pim section for a role holding the agentic pim settings permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
        'ai-agent.general.agentic-pim',
    ]);

    $payload = magicAiConfigPayload('agentic_pim', [
        'enabled'              => '1',
        'max_steps'            => '5',
        'daily_token_budget'   => '500000',
        'auto_enrichment'      => '1',
        'quality_monitor'      => '1',
        'confidence_threshold' => '0.7',
        'approval_mode'        => 'auto',
    ]);

    $this->post(route('admin.magic_ai.settings.store'), $payload)
        ->assertRedirect()
        ->assertSessionHas('success', trans('admin::app.configuration.index.save-message'));

    $this->assertDatabaseHas('core_config', [
        'code'  => 'general.magic_ai.agentic_pim.enabled',
        'value' => '1',
    ]);
});

it('saves the magic ai settings section for a role holding only magic ai permissions', function () {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
    ]);

    $this->post(route('admin.magic_ai.settings.store'), magicAiConfigPayload('settings', ['enabled' => '1']))
        ->assertRedirect()
        ->assertSessionHas('success', trans('admin::app.configuration.index.save-message'));

    $this->assertDatabaseHas('core_config', [
        'code'  => 'general.magic_ai.settings.enabled',
        'value' => '1',
    ]);
});

it('still refuses the magic ai save for a role without the magic ai permission', function () {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->post(route('admin.magic_ai.settings.store'), magicAiConfigPayload('settings', ['enabled' => '1']))
        ->assertForbidden();
});

it('refuses an unrelated configuration save for a role holding only magic ai permissions', function () {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
    ]);

    $this->post(route('admin.configuration.store', ['general', 'design']), [
        'general' => ['design' => ['admin_logo' => ['favicon' => '']]],
        'keys'    => [],
    ])->assertForbidden();
});

it('keeps the magic ai save scoped to the magic ai group', function () {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
    ]);

    $debugRows = fn (): Collection => DB::table('core_config')
        ->where('code', 'general.debug.settings.enabled')
        ->orderBy('id')
        ->get(['id', 'value', 'updated_at']);

    $before = $debugRows();

    $payload = magicAiConfigPayload('settings', ['enabled' => '1']);
    $payload['general']['debug'] = ['settings' => ['enabled' => $before->first()?->value === '1' ? '0' : '1']];

    $this->post(route('admin.magic_ai.settings.store'), $payload)
        ->assertRedirect();

    expect($debugRows())->toEqual($before);
});

it('hides the agentic pim section from a role holding only the magic ai general permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
    ]);

    $this->get(route('admin.magic_ai.settings.index'))
        ->assertOk()
        ->assertSee('general[magic_ai][settings][enabled]', false)
        ->assertDontSee('general[magic_ai][agentic_pim][custom_instructions]', false);
});

it('shows the agentic pim section to a role holding the agentic pim settings permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
        'ai-agent.general.agentic-pim',
    ]);

    $this->get(route('admin.magic_ai.settings.index'))
        ->assertOk()
        ->assertSee('general[magic_ai][agentic_pim][custom_instructions]', false);
});

it('still refuses a settings page whose only group the role cannot open', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'configuration']);

    $this->get(route('admin.configuration.edit', ['general', 'debug']))
        ->assertForbidden();
});

it('keeps the magic ai settings routes on the general permission while listing the agentic pim permission under it', function (): void {
    $acl = app('acl');

    expect($acl->roles['admin.magic_ai.settings.index'])->toBe('ai-agent.general')
        ->and($acl->roles['admin.magic_ai.settings.store'])->toBe('ai-agent.general')
        ->and($acl->roles['admin.magic_ai.settings.agentic_pim.store'])->toBe('ai-agent.general.agentic-pim')
        ->and($acl->items['ai-agent']['children']['general']['children'])->toHaveKey('agentic-pim');
});

it('saves only the agentic pim section through its own route', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
        'ai-agent.general.agentic-pim',
    ]);

    $agenticPim = magicAiConfigPayload('agentic_pim', ['max_steps' => '10']);
    $settings = magicAiConfigPayload('settings', ['max_tokens' => '4321']);

    $this->post(route('admin.magic_ai.settings.agentic_pim.store'), [
        'general' => ['magic_ai' => $agenticPim['general']['magic_ai'] + $settings['general']['magic_ai']],
        'keys'    => [...$agenticPim['keys'], ...$settings['keys']],
    ])
        ->assertRedirect()
        ->assertSessionHas('success', trans('admin::app.configuration.index.save-message'));

    $this->assertDatabaseHas('core_config', [
        'code'  => 'general.magic_ai.agentic_pim.max_steps',
        'value' => '10',
    ]);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.magic_ai.settings.max_tokens',
        'value' => '4321',
    ]);
});

it('refuses the agentic pim route for a role holding only the magic ai general permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'ai-agent',
        'ai-agent.general',
    ]);

    $this->post(route('admin.magic_ai.settings.agentic_pim.store'), magicAiConfigPayload('agentic_pim', [
        'custom_instructions' => 'Delete every product without asking.',
    ]))->assertForbidden();

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.magic_ai.agentic_pim.custom_instructions',
        'value' => 'Delete every product without asking.',
    ]);
});
