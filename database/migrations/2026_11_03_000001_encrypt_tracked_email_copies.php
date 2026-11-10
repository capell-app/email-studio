<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mail Tracker stored each tracked email's recipient, subject, headers and body in plain
 * text. They are encrypted at rest; an address hash keeps privacy lookups working.
 */
return new class extends Migration
{
    private const array ENCRYPTED_COLUMNS = ['headers', 'subject', 'content', 'recipient_email', 'recipient_name'];

    public function up(): void
    {
        if (! Schema::hasTable('sent_emails')) {
            return;
        }

        Schema::table('sent_emails', function (Blueprint $table): void {
            if (! Schema::hasColumn('sent_emails', 'recipient_email_hash')) {
                $table->string('recipient_email_hash', 64)->nullable()->index();
            }

            // Encryption lengthens each value beyond the original column sizes.
            $table->text('subject')->nullable()->change();
            $table->longText('content')->nullable()->change();
            $table->text('recipient_email')->nullable()->change();
            $table->text('recipient_name')->nullable()->change();
        });

        DB::table('sent_emails')->orderBy('id')->chunkById(100, function (Collection $rows): void {
            foreach ($rows as $row) {
                $updates = [];
                $recipient = $row->recipient_email ?? null;

                if (is_string($recipient) && $recipient !== '' && ! $this->isEncrypted($recipient)) {
                    $updates['recipient_email_hash'] = hash('sha256', mb_strtolower(trim($recipient)));
                }

                foreach (self::ENCRYPTED_COLUMNS as $column) {
                    $value = $row->{$column} ?? null;

                    if (is_string($value) && $value !== '' && ! $this->isEncrypted($value)) {
                        $updates[$column] = Crypt::encryptString($value);
                    }
                }

                if ($updates !== []) {
                    DB::table('sent_emails')->where('id', $row->id)->update($updates);
                }
            }
        });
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
