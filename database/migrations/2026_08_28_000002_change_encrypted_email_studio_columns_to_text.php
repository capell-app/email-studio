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
        $this->changeEncryptedColumns();
    }

    public function down(): void
    {
        // Encrypted values cannot safely be restored to the original indexed
        // string/JSON schema without risking truncation or invalid JSON.
    }

    private function changeEncryptedColumns(): void
    {
        if (Schema::hasTable(TableName::resolve('email_profiles'))) {
            Schema::table(TableName::resolve('email_profiles'), function (Blueprint $table): void {
                $table->text('provider_settings')->nullable()->change();
                $table->text('from_email')->change();
                $table->text('from_name')->nullable()->change();
                $table->text('reply_to_email')->nullable()->change();
                $table->text('reply_to_name')->nullable()->change();
            });
        }

        if (Schema::hasTable(TableName::resolve('email_messages'))) {
            Schema::table(TableName::resolve('email_messages'), function (Blueprint $table): void {
                $table->text('subject')->change();
                $table->text('preview_text')->nullable()->change();
                $table->longText('context_snapshot')->nullable()->change();
                $table->longText('headers')->nullable()->change();
            });
        }

        if (Schema::hasTable(TableName::resolve('email_recipients'))) {
            Schema::table(TableName::resolve('email_recipients'), function (Blueprint $table): void {
                if (Schema::hasIndex(TableName::resolve('email_recipients'), TableName::namedIndex('email_recipients', 'email_recipients_email_index'))) {
                    $table->dropIndex(TableName::namedIndex('email_recipients', 'email_recipients_email_index'));
                }

                if (Schema::hasIndex(TableName::resolve('email_recipients'), TableName::namedIndex('email_recipients', 'email_recipients_normalized_email_index'))) {
                    $table->dropIndex(TableName::namedIndex('email_recipients', 'email_recipients_normalized_email_index'));
                }

                $table->text('email')->change();
                $table->text('normalized_email')->change();
                $table->text('name')->nullable()->change();
            });
        }

        if (Schema::hasTable(TableName::resolve('email_events'))) {
            Schema::table(TableName::resolve('email_events'), function (Blueprint $table): void {
                $table->longText('provider_payload')->nullable()->change();
            });
        }

        if (Schema::hasTable(TableName::resolve('email_replies'))) {
            Schema::table(TableName::resolve('email_replies'), function (Blueprint $table): void {
                if (Schema::hasIndex(TableName::resolve('email_replies'), TableName::namedIndex('email_replies', 'email_replies_from_email_index'))) {
                    $table->dropIndex(TableName::namedIndex('email_replies', 'email_replies_from_email_index'));
                }

                if (Schema::hasIndex(TableName::resolve('email_replies'), TableName::namedIndex('email_replies', 'email_replies_normalized_from_email_index'))) {
                    $table->dropIndex(TableName::namedIndex('email_replies', 'email_replies_normalized_from_email_index'));
                }

                $table->text('from_email')->change();
                $table->text('normalized_from_email')->change();
                $table->text('from_name')->nullable()->change();
                $table->text('subject')->nullable()->change();
                $table->longText('provider_payload')->nullable()->change();
            });
        }

        if (Schema::hasTable(TableName::resolve('email_suppressions'))) {
            Schema::table(TableName::resolve('email_suppressions'), function (Blueprint $table): void {
                if (Schema::hasIndex(TableName::resolve('email_suppressions'), TableName::namedIndex('email_suppressions', 'email_suppressions_email_index'))) {
                    $table->dropIndex(TableName::namedIndex('email_suppressions', 'email_suppressions_email_index'));
                }

                if (Schema::hasIndex(TableName::resolve('email_suppressions'), TableName::namedIndex('email_suppressions', 'email_suppressions_normalized_email_index'))) {
                    $table->dropIndex(TableName::namedIndex('email_suppressions', 'email_suppressions_normalized_email_index'));
                }

                $table->text('email')->change();
                $table->text('normalized_email')->change();
            });
        }
    }
};
