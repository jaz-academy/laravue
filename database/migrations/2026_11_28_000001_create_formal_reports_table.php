<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('formal_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_student_id')->constrained('admin_students')->cascadeOnDelete();
            $table->string('unit', 10); // 'SD', 'SLTP', 'SLTA'
            $table->string('academic_year', 20); // e.g. '2024/2025'
            $table->string('semester_label', 100); // e.g. 'Semester 1', 'Semester 1 & 2'
            $table->integer('order_number')->default(1); // 1, 2, 3...
            $table->string('title')->nullable();
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['admin_student_id', 'unit', 'order_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('formal_reports');
    }
};
