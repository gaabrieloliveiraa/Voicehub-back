<?php

namespace App\Infrastructure\SchedulingAndLessons\Transaction;

use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use Illuminate\Support\Facades\DB;

final class LaravelTransactionManager implements TransactionManagerInterface
{
    public function run(callable $work): mixed
    {
        return DB::transaction($work);
    }
}
