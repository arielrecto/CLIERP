<?php

namespace App\Modules\Foundation\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    protected $fillable = ['company_id', 'prefix', 'year', 'last_number'];
}
