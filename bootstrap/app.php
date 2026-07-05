<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\AppointmentConflictException $e, $request) {
            return response()->json(['message' => $e->getMessage()], 409);
        });

        $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentReferenceException $e, $request) {
            return response()->json(['message' => 'The selected student is invalid.'], 422);
        });

        $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException $e, $request) {
            return response()->json(['message' => 'Student not found.'], 404);
        });

        $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\AppointmentNotFoundException $e, $request) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        });

        $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\InvalidPeriodException|\App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentDataException $e, $request) {
            return response()->json(['message' => $e->getMessage()], 422);
        });
    })->create();
