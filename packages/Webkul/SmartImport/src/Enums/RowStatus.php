<?php

namespace Webkul\SmartImport\Enums;

enum RowStatus: string
{
    case Ready = 'ready';

    case Warning = 'warning';

    case Held = 'held';

    case Imported = 'imported';

    case Failed = 'failed';

    case Skipped = 'skipped';

    /**
     * Class of the status label in listings.
     */
    public function labelClass(): string
    {
        return match ($this) {
            self::Ready        => 'label-active',
            self::Imported     => 'label-completed',
            self::Warning      => 'label-pending',
            self::Held,
            self::Failed       => 'label-canceled',
            self::Skipped      => 'label-info',
        };
    }

    /**
     * Translated name of the status.
     */
    public function label(): string
    {
        return trans('smart-import::app.rows.'.$this->value);
    }
}
