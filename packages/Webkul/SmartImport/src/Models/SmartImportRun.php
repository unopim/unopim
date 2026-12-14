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
    'admin_id',
    'feed',
    'feed_version',
    'job_track_id',
    'file_name',
    'file_path',
    'media_path',
    'state',
    'chain',
    'importing_since',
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
     * @return HasMany<SmartImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(SmartImportRowProxy::modelClass(), 'run_id');
    }

    /**
     * @return BelongsTo<SmartImportRecipe, $this>
     */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(SmartImportRecipeProxy::modelClass(), 'recipe_id');
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminProxy::modelClass(), 'admin_id');
    }

    /**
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

    protected function casts(): array
    {
        return [
            'state'           => RunState::class,
            'chain'           => 'integer',
            'importing_since' => 'datetime',
            'analysis'        => 'array',
            'definition'      => 'array',
            'totals'          => 'array',
        ];
    }
}
