<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Florida ZIP point from the Census ZCTA file (Notion I2). */
class ZipCode extends Model
{
    protected $primaryKey = 'zip';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
