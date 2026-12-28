<?php

namespace App\Models\Trading;

use Illuminate\Database\Eloquent\Model;

/**
 * Local copy of a trading platform record. Rows are written by the sync, and
 * clients also from validated input, so mass assignment is left open. Never
 * fill these models with unvalidated request input.
 */
abstract class TradingModel extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
