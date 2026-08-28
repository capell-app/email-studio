<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'email_profiles' => ['provider_settings', 'from_email', 'from_name', 'reply_to_email', 'reply_to_name'],
            'email_messages' => ['subject', 'preview_text', 'rendered_html', 'rendered_text', 'context_snapshot', 'headers', 'failure_reason'],
            'email_recipients' => ['email', 'normalized_email', 'name', 'failure_reason'],
            'email_events' => ['provider_payload'],
            'email_replies' => ['from_email', 'normalized_from_email', 'from_name', 'subject', 'body', 'provider_payload'],
            'email_suppressions' => ['email', 'normalized_email', 'notes'],
        ];

        foreach ($tables as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $this->prepareEncryptedColumns($table);

            DB::table($table)->orderBy('id')->chunkById(100, function (Collection $rows) use ($table, $columns): void {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($columns as $column) {
                        $value = $row->{$column} ?? null;
                        if (! is_string($value) || $value === '' || $this->isEncrypted($value)) {
                            continue;
                        }
                        $updates[$column] = Crypt::encryptString($value);
                    }
                    if ($updates !== []) {
                        DB::table($table)->where('id', $row->id)->update($updates);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Encryption is intentionally irreversible at the schema-migration layer.
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function prepareEncryptedColumns(string $table): void
    {
        if ($table === 'email_profiles') {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->text('provider_settings')->nullable()->change();
                $blueprint->text('from_email')->change();
                $blueprint->text('from_name')->nullable()->change();
                $blueprint->text('reply_to_email')->nullable()->change();
                $blueprint->text('reply_to_name')->nullable()->change();
            });
        }

        if ($table === 'email_messages') {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->text('subject')->change();
                $blueprint->text('preview_text')->nullable()->change();
                $blueprint->longText('context_snapshot')->nullable()->change();
                $blueprint->longText('headers')->nullable()->change();
            });
        }

        if ($table === 'email_recipients') {
            Schema::table($table, function (Blueprint $blueprint): void {
                if (Schema::hasIndex('email_recipients', 'email_recipients_email_index')) {
                    $blueprint->dropIndex('email_recipients_email_index');
                }
                if (Schema::hasIndex('email_recipients', 'email_recipients_normalized_email_index')) {
                    $blueprint->dropIndex('email_recipients_normalized_email_index');
                }
                $blueprint->text('email')->change();
                $blueprint->text('normalized_email')->change();
                $blueprint->text('name')->nullable()->change();
            });
        }

        if ($table === 'email_events') {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->longText('provider_payload')->nullable()->change();
            });
        }

        if ($table === 'email_replies') {
            Schema::table($table, function (Blueprint $blueprint): void {
                if (Schema::hasIndex('email_replies', 'email_replies_from_email_index')) {
                    $blueprint->dropIndex('email_replies_from_email_index');
                }
                if (Schema::hasIndex('email_replies', 'email_replies_normalized_from_email_index')) {
                    $blueprint->dropIndex('email_replies_normalized_from_email_index');
                }
                $blueprint->text('from_email')->change();
                $blueprint->text('normalized_from_email')->change();
                $blueprint->text('from_name')->nullable()->change();
                $blueprint->text('subject')->nullable()->change();
                $blueprint->longText('provider_payload')->nullable()->change();
            });
        }

        if ($table === 'email_suppressions') {
            Schema::table($table, function (Blueprint $blueprint): void {
                if (Schema::hasIndex('email_suppressions', 'email_suppressions_email_index')) {
                    $blueprint->dropIndex('email_suppressions_email_index');
                }
                if (Schema::hasIndex('email_suppressions', 'email_suppressions_normalized_email_index')) {
                    $blueprint->dropIndex('email_suppressions_normalized_email_index');
                }
                $blueprint->text('email')->change();
                $blueprint->text('normalized_email')->change();
            });
        }
    }
};
