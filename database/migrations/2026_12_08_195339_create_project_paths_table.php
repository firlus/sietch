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
        // Closure table: one row per (ancestor, descendant) pair, including each project with itself at depth 0.
        Schema::create('project_paths', function (Blueprint $table) {
            $table->foreignUlid('ancestor_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('descendant_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedSmallInteger('depth');

            $table->primary(['ancestor_id', 'descendant_id']);
            $table->index('descendant_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_paths');
    }
};
