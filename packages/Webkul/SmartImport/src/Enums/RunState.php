<?php

namespace Webkul\SmartImport\Enums;

enum RunState: string
{
    case Uploaded = 'uploaded';

    case Analysing = 'analysing';

    case NeedsReview = 'needs_review';

    case Checking = 'checking';

    case Ready = 'ready';

    case Importing = 'importing';

    case Completed = 'completed';

    case CompletedWithErrors = 'completed_with_errors';

    case CompletedWithWarnings = 'completed_with_warnings';

    case Failed = 'failed';

    /**
     * Whether the run is being worked on in the background.
     */
    public function isBusy(): bool
    {
        return in_array($this, [self::Uploaded, self::Analysing, self::Checking, self::Importing], true);
    }

    /**
     * Whether the mapping may still be changed.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::NeedsReview, self::Ready, self::Failed], true);
    }

    /**
     * Class of the status label in listings.
     */
    public function labelClass(): string
    {
        return match ($this) {
            self::Uploaded, self::Analysing, self::Checking, self::Importing          => 'label-processing',
            self::NeedsReview, self::CompletedWithErrors, self::CompletedWithWarnings => 'label-pending',
            self::Ready                                                               => 'label-closed',
            self::Completed                                                           => 'label-completed',
            self::Failed                                                              => 'label-canceled',
        };
    }

    /**
     * Variant of the admin badge component that shows the state.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Uploaded, self::Analysing, self::Checking, self::Importing          => 'neutral',
            self::NeedsReview, self::CompletedWithErrors, self::CompletedWithWarnings => 'warning',
            self::Ready                                                               => 'info',
            self::Completed                                                           => 'success',
            self::Failed                                                              => 'danger',
        };
    }

    /**
     * Translated name of the state.
     */
    public function label(): string
    {
        return trans('smart-import::app.states.'.$this->value);
    }
}
