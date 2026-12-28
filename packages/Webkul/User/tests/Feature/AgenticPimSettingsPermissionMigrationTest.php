<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Load the agentic pim settings permission backfill migration. */
function agenticPimSettingsPermissionMigration(): Migration
{
    return require base_path(
        'packages/Webkul/User/src/Database/Migrations/2026_12_07_120000_add_ai_agent_agentic_pim_settings_permission.php'
    );
}

/** Insert a role row with the given permission type and raw permissions JSON. */
function insertAgenticPimRole(string $permissionType, ?string $permissions): int
{
    return DB::table('roles')->insertGetId([
        'name'            => 'role_'.uniqid(),
        'permission_type' => $permissionType,
        'permissions'     => $permissions,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
}

/** Read a role's decoded permissions. */
function agenticPimRolePermissions(int $id): mixed
{
    $raw = DB::table('roles')->where('id', $id)->value('permissions');

    return $raw === null ? null : json_decode($raw, true);
}

describe('agentic pim settings permission backfill migration', function (): void {
    it('grants the agentic pim settings to a role holding the magic ai general settings', function (): void {
        $role = insertAgenticPimRole('custom', json_encode(['ai-agent', 'ai-agent.general']));

        agenticPimSettingsPermissionMigration()->up();

        expect(agenticPimRolePermissions($role))->toBe([
            'ai-agent',
            'ai-agent.general',
            'ai-agent.general.agentic-pim',
        ]);
    });

    it('leaves roles without the magic ai general settings unchanged', function (): void {
        $chatOnly = insertAgenticPimRole('custom', json_encode(['ai-agent']));
        $malformed = insertAgenticPimRole('custom', json_encode('ai-agent.general'));
        $fullAccess = insertAgenticPimRole('all', null);

        agenticPimSettingsPermissionMigration()->up();

        expect(agenticPimRolePermissions($chatOnly))->toBe(['ai-agent'])
            ->and(agenticPimRolePermissions($malformed))->toBe('ai-agent.general')
            ->and(agenticPimRolePermissions($fullAccess))->toBeNull();
    });

    it('does not grant the agentic pim settings twice', function (): void {
        $role = insertAgenticPimRole('custom', json_encode([
            'ai-agent.general',
            'ai-agent.general.agentic-pim',
        ]));

        agenticPimSettingsPermissionMigration()->up();

        expect(agenticPimRolePermissions($role))->toBe([
            'ai-agent.general',
            'ai-agent.general.agentic-pim',
        ]);
    });

    it('removes only the agentic pim settings on rollback', function (): void {
        $role = insertAgenticPimRole('custom', json_encode([
            'ai-agent',
            'ai-agent.general',
            'ai-agent.general.agentic-pim',
        ]));

        agenticPimSettingsPermissionMigration()->down();

        expect(agenticPimRolePermissions($role))->toBe(['ai-agent', 'ai-agent.general']);
    });
});
