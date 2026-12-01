<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;

return new class extends Migration
{
    /**
     * Mask that replaces a secret in the audit trail, as CoreConfig::transformAudit() writes it.
     */
    protected const AUDIT_MASK = '••••••••';

    /**
     * Encrypt password-type settings that were stored in plain text before
     * secrets were encrypted on save, and mask the secrets that audit rows
     * written before audit redaction existed still hold. Values that are
     * already encrypted or masked are skipped.
     */
    public function up(): void
    {
        $this->rewrite(fn (CoreConfigRepository $repository, string $value): ?string => $repository->isEncryptedPayload($value)
            ? null
            : $repository->encryptSecret($value));

        $this->scrubAudits();
    }

    /**
     * Store the password-type settings in plain text again. Masked audit values stay masked.
     */
    public function down(): void
    {
        $this->rewrite(fn (CoreConfigRepository $repository, string $value): ?string => $repository->isEncryptedPayload($value)
            ? $repository->decryptSecret($value)
            : null);
    }

    /**
     * Apply the callback to every stored password-type value; a null result leaves the row alone.
     */
    protected function rewrite(Closure $callback): void
    {
        if (! Schema::hasTable('core_config')) {
            return;
        }

        $repository = app(CoreConfigRepository::class);

        $rows = DB::table('core_config')
            ->whereIn('code', $repository->passwordFieldCodes())
            ->where('value', '!=', '')
            ->get(['id', 'value']);

        foreach ($rows as $row) {
            $value = $callback($repository, (string) $row->value);

            if ($value !== null) {
                DB::table('core_config')->where('id', $row->id)->update(['value' => $value]);
            }
        }
    }

    /**
     * Mask the `value` of every audit row recorded for a password-type setting.
     */
    protected function scrubAudits(): void
    {
        $table = (string) config('audit.drivers.database.table', 'audits');

        if (! Schema::hasTable('core_config') || ! Schema::hasTable($table)) {
            return;
        }

        $configIds = DB::table('core_config')
            ->whereIn('code', app(CoreConfigRepository::class)->passwordFieldCodes())
            ->pluck('id');

        if ($configIds->isEmpty()) {
            return;
        }

        $audits = DB::table($table)
            ->whereIn('auditable_type', array_unique([CoreConfig::class, (new CoreConfig)->getMorphClass()]))
            ->whereIn('auditable_id', $configIds)
            ->select(['id', 'old_values', 'new_values'])
            ->lazyById();

        foreach ($audits as $audit) {
            $changes = array_filter([
                'old_values' => $this->maskedValues($audit->old_values),
                'new_values' => $this->maskedValues($audit->new_values),
            ], fn (?string $values): bool => $values !== null);

            if ($changes !== []) {
                DB::table($table)->where('id', $audit->id)->update($changes);
            }
        }
    }

    /**
     * Audit values JSON with a secret `value` masked, or null when nothing needs masking.
     */
    protected function maskedValues(?string $json): ?string
    {
        $values = json_decode((string) $json, true);

        if (! is_array($values) || ! isset($values['value']) || in_array($values['value'], ['', self::AUDIT_MASK], true)) {
            return null;
        }

        $values['value'] = self::AUDIT_MASK;

        return json_encode($values);
    }
};
