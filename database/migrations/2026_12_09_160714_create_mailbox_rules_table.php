<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailbox_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('field', 4);
            $table->string('pattern');
            $table->foreignUlid('project_id')->constrained()->cascadeOnDelete();
            $table->double('position')->default(0);
            $table->timestamps();

            $table->index(['mailbox_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailbox_rules');
    }
};
