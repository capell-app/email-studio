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
        Schema::create(TableName::resolve('email_messages'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained(TableName::resolve('sites'))->nullOnDelete();
            $table->string('site_scope_key')->default('global')->index();
            $table->foreignId('email_profile_id')->constrained(TableName::resolve('email_profiles'))->restrictOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained(TableName::resolve('email_templates'))->nullOnDelete();
            $table->foreignId('email_template_variant_id')->nullable()->constrained(TableName::resolve('email_template_variants'))->nullOnDelete();
            $table->string('status')->index();
            $table->text('subject');
            $table->text('preview_text')->nullable();
            $table->longText('rendered_html')->nullable();
            $table->longText('rendered_text')->nullable();
            $table->longText('context_snapshot')->nullable();
            $table->longText('headers')->nullable();
            $table->string('triggered_by_type')->nullable();
            $table->unsignedBigInteger('triggered_by_id')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('email_messages'));
    }
};
