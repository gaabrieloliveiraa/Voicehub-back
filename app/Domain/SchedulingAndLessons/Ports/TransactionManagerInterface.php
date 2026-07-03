<?php

namespace App\Domain\SchedulingAndLessons\Ports;

interface TransactionManagerInterface
{
    public function run(callable $work): mixed;
}
