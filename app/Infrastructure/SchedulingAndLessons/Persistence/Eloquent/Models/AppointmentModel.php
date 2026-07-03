<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Scopes\TenantScope;
use App\Models\Tenant;
use Database\Factories\AppointmentModelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentModel extends Model
{
    use HasFactory;

    protected $table = 'appointments';

    protected $fillable = ['tenant_id', 'student_id', 'type', 'date', 'start_time', 'end_time', 'status'];

    protected static function newFactory(): AppointmentModelFactory
    {
        return AppointmentModelFactory::new();
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (self $model) {
            if (empty($model->tenant_id) && auth()->check()) {
                $model->tenant_id = auth()->user()->tenant_id;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentModel::class, 'student_id');
    }
}
