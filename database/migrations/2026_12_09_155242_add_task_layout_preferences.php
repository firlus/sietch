<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('task_layout', 8)->default('list');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('task_layout', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('task_layout');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('task_layout');
        });
    }
};
