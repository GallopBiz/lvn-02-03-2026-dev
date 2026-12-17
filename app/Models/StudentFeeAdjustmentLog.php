<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentFeeAdjustmentLog extends Model
{
    public $timestamps = false;

    protected $connection = 'dynamic';

    protected $table = 'student_fee_adjustment_logs';

    protected $fillable = [
        'adjustment_id',
        'student_id',
        'action',
        'before_payload',
        'after_payload',
        'remarks',
        'acted_by',
        'acted_by_name',
        'created_at',
    ];
}
