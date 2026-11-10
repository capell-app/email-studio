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
        Schema::create(TableName::resolve('email_suppressions'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained(TableName::resolve('sites'))->nullOnDelete();
            $table->string('site_scope_key', 128)->default('global')->index();
            $table->text('email');
            $table->text('normalized_email');
            $table->string('email_hash', 64)->index();
            $table->string('reason', 64)->index();
            $table->string('source', 64)->default('manual')->index();
            $table->text('notes')->nullable();
            $table->timestamp('suppressed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(
                ['site_scope_key', 'email_hash', 'reason', 'source'],
                TableName::namedIndex('email_suppressions', 'email_suppressions_scope_hash_reason_src_unique'),
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('email_suppressions'));
    }
};
