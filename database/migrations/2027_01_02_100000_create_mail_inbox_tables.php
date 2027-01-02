<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_accounts')) {
            Schema::create('mail_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('label', 120);
                $table->string('email', 255);
                $table->string('imap_host', 255)->default('imap.gmail.com');
                $table->unsignedSmallInteger('imap_port')->default(993);
                $table->string('username', 255);
                $table->text('password_encrypted');
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('last_uid')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_drafts')) {
            Schema::create('email_drafts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('mail_account_id')->nullable()->index();
                $table->string('message_id', 255)->index();
                $table->string('from_name', 200)->nullable();
                $table->string('from_email', 255)->nullable();
                $table->string('subject', 500)->nullable();
                $table->longText('body_text')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->json('parsed_data')->nullable();
                $table->json('attachments')->nullable();
                $table->unsignedBigInteger('converted_case_id')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_drafts');
        Schema::dropIfExists('mail_accounts');
    }
};
