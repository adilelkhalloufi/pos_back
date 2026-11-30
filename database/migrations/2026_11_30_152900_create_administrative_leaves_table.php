<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrative_leaves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('leave_type', 40);
            $table->date('date_from');
            $table->date('date_to');
            $table->string('status', 20)->default('pending');
            $table->text('reason')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date_from', 'date_to']);
            $table->index(['leave_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrative_leaves');
    }
};
