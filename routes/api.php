<?php

use App\Infrastructure\SchedulingAndLessons\Http\Controllers\AppointmentController;
use App\Infrastructure\SchedulingAndLessons\Http\Controllers\StudentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('/appointments', [AppointmentController::class, 'index']);
    Route::post('/appointments', [AppointmentController::class, 'store']);
    Route::apiResource('students', StudentController::class)->except(['create', 'edit']);
});
