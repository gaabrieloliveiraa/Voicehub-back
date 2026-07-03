<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = auth()->check() ? auth()->user()->tenant_id : -1;

        $builder->where($model->getTable() . '.tenant_id', $tenantId);
    }
}
