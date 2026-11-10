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
        Schema::create(TableName::resolve('email_profiles'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained(TableName::resolve('sites'))->nullOnDelete();
            $table->string('site_scope_key')->default('global')->index();
            $table->string('name');
            $table->string('provider')->index();
            $table->string('webhook_endpoint_token_hash')->nullable()->unique();
            $table->text('from_email');
            $table->text('from_name')->nullable();
            $table->text('reply_to_email')->nullable();
            $table->text('reply_to_name')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('track_opens')->default(true);
            $table->boolean('track_clicks')->default(true);
            // Laravel's encrypted:array cast stores an encrypted string, not JSON.
            $table->text('provider_settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('email_profiles'));
    }
};
