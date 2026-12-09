<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Fleet, extras and places changes go to the activity log, with the staff member who made them. */
trait LogsFleetActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges()
            ->logExcept(['created_at', 'updated_at']);
    }
}
