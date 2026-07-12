<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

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
};
