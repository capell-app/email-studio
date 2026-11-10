<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(TableName::resolve('email_replies'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained(TableName::resolve('sites'))->nullOnDelete();
            $table->string('site_scope_key')->default('global')->index();
            $table->foreignId('email_message_id')->constrained(TableName::resolve('email_messages'))->cascadeOnDelete();
            $table->foreignId('email_recipient_id')->nullable()->constrained(TableName::resolve('email_recipients'))->nullOnDelete();
            $table->string('provider_message_id')->nullable()->index();
            $table->text('from_email');
            $table->text('normalized_from_email');
            $table->string('from_email_hash', 64)->index();
            $table->text('from_name')->nullable();
            $table->text('subject')->nullable();
            $table->longText('body')->nullable();
            $table->longText('provider_payload')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('email_replies'));
    }
};
