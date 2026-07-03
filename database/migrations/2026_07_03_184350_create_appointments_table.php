<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('status', 20)->default('SCHEDULED');
            $table->timestamps();

            $table->index(['tenant_id', 'date']);
        });

        DB::statement('ALTER TABLE appointments ADD CONSTRAINT chk_appointment_period CHECK (end_time > start_time)');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
