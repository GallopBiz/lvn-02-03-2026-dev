<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Maintenanceheadmaster extends Model
{
    use HasFactory;
    protected $table="maintenanceheadmaster";
    protected $primaryKey="id";
    protected $fillable = ['maintenance_group_name', 'maintenance_head_name', 'is_delete'];

    protected static function booted()
    {
        static::addGlobalScope('active', function ($builder) {
            $builder->where($builder->getModel()->getTable() . '.is_delete', 0);
        });
    }

    public function scopeWithDeleted($query)
    {
        return $query->withoutGlobalScope('active');
    }
}
