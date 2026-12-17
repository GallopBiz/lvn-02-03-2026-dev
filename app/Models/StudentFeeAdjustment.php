<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentFeeAdjustment extends Model
{
    protected $connection = 'dynamic';

    protected $table = 'student_fee_adjustments';

    protected $fillable = [
        'student_id',
        'discount_master_id',
        'scholar_no',
        'session_name',
        'head_name',
        'term_str',
        'adjustment_category',
        'calculation_mode',
        'input_value',
        'facility_start_date',
        'facility_end_date',
        'total_units',
        'billable_units',
        'base_amount',
        'computed_adjustment_amount',
        'reason',
        'reference_code',
        'status',
        'created_by',
        'created_by_name',
        'updated_by',
        'revoked_by',
        'revoked_by_name',
        'revoked_reason',
        'revoked_at',
    ];
}
