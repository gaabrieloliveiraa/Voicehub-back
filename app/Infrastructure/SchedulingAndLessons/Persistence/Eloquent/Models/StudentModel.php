<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Scopes\TenantScope;
use App\Models\Tenant;
use Database\Factories\StudentModelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentModel extends Model
{
    use HasFactory;

    protected $table = 'students';

    protected $fillable = ['tenant_id', 'name', 'email', 'phone'];

    protected static function newFactory(): StudentModelFactory
    {
        return StudentModelFactory::new();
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
}
