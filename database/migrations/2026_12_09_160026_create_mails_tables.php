<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_folders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('role', 16);
            $table->unsignedBigInteger('uid_validity')->default(0);
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['mailbox_id', 'name']);
        });

        Schema::create('mails', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('mail_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('uid')->nullable();
            $table->string('message_id')->nullable();
            $table->string('in_reply_to')->nullable();
            $table->json('references')->nullable();
            $table->string('thread_key');
            $table->string('subject')->default('');
            $table->string('from_name')->default('');
            $table->string('from_email')->default('');
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->json('reply_to')->nullable();
            $table->json('delivered_to')->nullable();
            $table->timestamp('date')->nullable();
            $table->string('snippet', 200)->default('');
            $table->longText('text_body')->nullable();
            $table->longText('html_body')->nullable();
            $table->boolean('has_attachments')->default(false);
            $table->unsignedBigInteger('size')->default(0);
            $table->boolean('is_read')->default(false);
            $table->boolean('is_archived')->default(false);
            $table->string('direction', 3)->default('in');
            $table->foreignUlid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('project_source', 8)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['mail_folder_id', 'uid']);
            $table->index(['mailbox_id', 'message_id']);
            $table->index(['user_id', 'thread_key']);
            $table->index(['user_id', 'date']);
            $table->index(['project_id']);
        });

        Schema::create('mail_attachments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('mail_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('content_id')->nullable();
            $table->boolean('inline')->default(false);
            $table->string('path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_attachments');
        Schema::dropIfExists('mails');
        Schema::dropIfExists('mail_folders');
    }
};
