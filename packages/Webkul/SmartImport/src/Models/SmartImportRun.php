<?php

namespace Webkul\SmartImport\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackProxy;
use Webkul\SmartImport\Contracts\SmartImportRun as SmartImportRunContract;
use Webkul\SmartImport\Enums\RunState;
use Webkul\User\Models\Admin;
use Webkul\User\Models\AdminProxy;

#[Fillable([
    'recipe_id',
    'feed',
    'feed_version',
    'job_track_id',
    'file_name',
    'file_path',
    'media_path',
    'state',
    'chain',
    'importing_since',
    'staged_at',
    'fingerprint',
    'analysis',
    'definition',
    'totals',
    'error',
])]
#[Table(name: 'smart_import_runs')]
class SmartImportRun extends Model implements SmartImportRunContract
{
    /**
     * The supplier and generated product rows staged for this run.
     *
     * @return HasMany<SmartImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(SmartImportRowProxy::modelClass(), 'run_id');
    }

    /**
     * The saved mapping associated with this run.
     *
     * @return BelongsTo<SmartImportRecipe, $this>
     */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(SmartImportRecipeProxy::modelClass(), 'recipe_id');
    }

    /**
     * The admin whose permissions apply when workers process the run.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminProxy::modelClass(), 'admin_id');
    }

    /**
     * The Data Transfer job whose outcome is recorded on the run.
     *
     * @return BelongsTo<JobTrack, $this>
     */
    public function jobTrack(): BelongsTo
    {
        return $this->belongsTo(JobTrackProxy::modelClass(), 'job_track_id');
    }

    /**
     * A feed run whose columns matched a saved mapping imports on its own; any other run waits for a person.
     */
    public function importsItself(): bool
    {
        return $this->feed !== null && ($this->analysis['source'] ?? null) === 'saved';
    }

    /**
     * Whether the mapping may still be changed.
     */
    public function isEditable(): bool
    {
        return $this->state->isEditable() && $this->file_path !== null && $this->definition !== null && $this->analysis !== null;
    }

    /**
     * Why a run failed, kept as a translation key so it shows in the language of whoever reads it.
     *
     * @param  array<string, mixed>  $replace
     */
    public static function failure(string $key, array $replace = []): string
    {
        return json_encode(['key' => $key, 'replace' => $replace], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Why the run failed, in the current locale; an error saved as plain text is shown as it is.
     */
    public function errorMessage(): ?string
    {
        $error = json_decode((string) $this->error, true);

        return is_array($error) && is_string($error['key'] ?? null)
            ? trans($error['key'], (array) ($error['replace'] ?? []))
            : $this->error;
    }

    protected function casts(): array
    {
        return [
            'state'           => RunState::class,
            'chain'           => 'integer',
            'importing_since' => 'datetime',
            'staged_at'       => 'datetime',
            'analysis'        => 'array',
            'definition'      => 'array',
            'totals'          => 'array',
        ];
    }
}
