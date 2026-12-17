<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeeDiscountMaster extends Model
{
    protected $connection = 'dynamic';

    protected $table = 'fee_discount_masters';

    protected $fillable = [
        'name',
        'code',
        'head_name',
        'term_str',
        'adjustment_category',
        'calculation_mode',
        'discount_value',
        'description',
        'is_active',
        'display_order',
        'created_by',
        'created_by_name',
    ];
}
