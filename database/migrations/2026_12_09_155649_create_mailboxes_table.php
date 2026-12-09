<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email');
            $table->string('from_name')->nullable();
            $table->string('imap_host');
            $table->unsignedInteger('imap_port');
            $table->string('imap_encryption', 10);
            $table->string('imap_username');
            $table->text('imap_password');
            $table->string('smtp_host');
            $table->unsignedInteger('smtp_port');
            $table->string('smtp_encryption', 10);
            $table->string('smtp_username')->nullable();
            $table->text('smtp_password')->nullable();
            $table->foreignUlid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->double('position')->default(0);
            $table->boolean('sync_enabled')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailboxes');
    }
};
