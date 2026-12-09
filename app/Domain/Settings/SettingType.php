<?php

namespace App\Domain\Settings;

enum SettingType: string
{
    case Money = 'money';             // integer cents
    case Integer = 'integer';
    case Percent = 'percent';         // basis points: 750 = 7.5%
    case Boolean = 'boolean';
    case Choice = 'choice';
    case MultiChoice = 'multichoice'; // list of option keys
    case Text = 'text';
    case Duration = 'duration';       // minutes
}
