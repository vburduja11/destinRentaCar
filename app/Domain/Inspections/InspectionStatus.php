<?php

namespace App\Domain\Inspections;

enum InspectionStatus: string
{
    case InProgress = 'in_progress';
    case Completed = 'completed';

    public function label(): string
    {
        return $this === self::InProgress ? 'In progress' : 'Done';
    }

    public function tone(): string
    {
        return $this === self::InProgress ? 'warning' : 'success';
    }
}
