<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A stale-delivery claim wrote email_messages.failure_reason with encrypt(), which serialises the
 * value before encrypting it, while the column's encrypted cast reads with decryptString. Those
 * rows read back as `s:65:"..."`. This re-encrypts each such reason as the plain string the cast
 * expects. Values that do not decrypt or are not a serialised string are left alone, so it is safe
 * to run again; down() keeps the corrected values because the wrapped form was never valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        $configured = Config::get('capell-email-studio.tables.messages');
        $table = TableName::resolve(is_string($configured) ? $configured : 'email_messages');

        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'failure_reason')) {
            return;
        }

        DB::table($table)->whereNotNull('failure_reason')->select(['id', 'failure_reason'])->eachById(
            static function (object $row) use ($table): void {
                $reason = self::unwrap($row->failure_reason);

                if ($reason !== null) {
                    DB::table($table)->where('id', $row->id)->where('failure_reason', $row->failure_reason)
                        ->update(['failure_reason' => Crypt::encryptString($reason)]);
                }
            },
            500,
        );
    }

    public function down(): void
    {
        // Intentionally irreversible: see the class comment.
    }

    private static function unwrap(mixed $stored): ?string
    {
        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            $decrypted = Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }

        if (preg_match('/^s:\d+:".*";$/s', $decrypted) !== 1) {
            return null;
        }

        $value = unserialize($decrypted, ['allowed_classes' => false]);

        return is_string($value) ? $value : null;
    }
};
