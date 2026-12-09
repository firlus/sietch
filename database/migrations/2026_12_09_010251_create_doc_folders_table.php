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
        Schema::create('doc_folders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->ulid('parent_id')->nullable();
            $table->string('name');
            $table->double('position')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'project_id', 'parent_id', 'position']);
        });

        Schema::table('doc_folders', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('doc_folders')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doc_folders');
    }
};
