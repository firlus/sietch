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
        Schema::create('tasks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignUlid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->ulid('parent_id')->nullable();
            $table->string('title', 500);
            $table->text('description')->nullable();
            $table->string('status', 16)->default('todo');
            $table->string('priority', 8)->default('none');
            $table->date('due_date')->nullable();
            $table->time('due_time')->nullable();
            $table->date('start_date')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('recurrence_rule')->nullable();
            $table->string('recurrence_mode', 20)->default('fixed');
            $table->double('position')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'number']);
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'due_date']);
            $table->index(['project_id', 'status']);
            $table->index('parent_id');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('tasks')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
