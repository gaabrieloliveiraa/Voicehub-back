<?php

namespace Tests\Support\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;

final class PassthroughTransactionManager implements TransactionManagerInterface
{
    public function run(callable $work): mixed
    {
        return $work();
    }
}
