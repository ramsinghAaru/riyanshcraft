<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierSetting extends Model
{
    protected $primaryKey = 'provider';
    public $incrementing = false;
    protected $fillable = ['provider', 'api_key', 'api_secret', 'mode', 'enabled'];
}