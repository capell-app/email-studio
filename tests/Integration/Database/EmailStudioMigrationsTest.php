<?php

declare(strict_types=1);

use Capell\EmailStudio\Models\EmailMessage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the email studio tables', function (): void {
    foreach (config('capell-email-studio.tables') as $tableName) {
        expect(Schema::hasTable($tableName))->toBeTrue();
    }
});

it('registers the encrypted column upgrade migration', function (): void {
    expect(DB::table('migrations')
        ->where('migration', 'like', '%change_encrypted_email_studio_columns_to_text')
        ->exists())->toBeTrue();
});

it('upgrades legacy encrypted email columns to storage-safe types', function (): void {
    Schema::table('email_profiles', function (Blueprint $table): void {
        $table->json('provider_settings')->nullable()->change();
        $table->string('from_email')->change();
        $table->string('from_name')->nullable()->change();
        $table->string('reply_to_email')->nullable()->change();
        $table->string('reply_to_name')->nullable()->change();
    });

    Schema::table('email_messages', function (Blueprint $table): void {
        $table->string('subject')->change();
        $table->string('preview_text')->nullable()->change();
        $table->json('context_snapshot')->nullable()->change();
        $table->json('headers')->nullable()->change();
    });

    Schema::table('email_recipients', function (Blueprint $table): void {
        $table->string('email')->change();
        $table->string('normalized_email')->change();
        $table->string('name')->nullable()->change();
        $table->index('email');
        $table->index('normalized_email');
    });

    Schema::table('email_events', function (Blueprint $table): void {
        $table->json('provider_payload')->nullable()->change();
    });

    Schema::table('email_replies', function (Blueprint $table): void {
        $table->string('from_email')->change();
        $table->string('normalized_from_email')->change();
        $table->string('from_name')->nullable()->change();
        $table->string('subject')->nullable()->change();
        $table->json('provider_payload')->nullable()->change();
        $table->index('from_email');
        $table->index('normalized_from_email');
    });

    Schema::table('email_suppressions', function (Blueprint $table): void {
        $table->string('email')->change();
        $table->string('normalized_email')->change();
        $table->index('email');
        $table->index('normalized_email');
    });

    $migration = require dirname(__DIR__, 3) . '/database/migrations/2026_08_28_000002_change_encrypted_email_studio_columns_to_text.php';
    $migration->up();

    $largeTextType = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
        ? 'longtext'
        : 'text';

    expect(Schema::getColumnType('email_profiles', 'provider_settings'))->toBe('text')
        ->and(Schema::getColumnType('email_profiles', 'from_email'))->toBe('text')
        ->and(Schema::getColumnType('email_messages', 'context_snapshot'))->toBe($largeTextType)
        ->and(Schema::getColumnType('email_events', 'provider_payload'))->toBe($largeTextType)
        ->and(Schema::getColumnType('email_replies', 'provider_payload'))->toBe($largeTextType)
        ->and(Schema::getColumnType('email_suppressions', 'email'))->toBe('text')
        ->and(Schema::hasIndex('email_recipients', 'email_recipients_email_index'))->toBeFalse()
        ->and(Schema::hasIndex('email_recipients', 'email_recipients_normalized_email_index'))->toBeFalse()
        ->and(Schema::hasIndex('email_recipients', 'email_recipients_email_hash_index'))->toBeTrue()
        ->and(Schema::hasIndex('email_replies', 'email_replies_from_email_index'))->toBeFalse()
        ->and(Schema::hasIndex('email_replies', 'email_replies_normalized_from_email_index'))->toBeFalse()
        ->and(Schema::hasIndex('email_replies', 'email_replies_from_email_hash_index'))->toBeTrue()
        ->and(Schema::hasIndex('email_suppressions', 'email_suppressions_email_index'))->toBeFalse()
        ->and(Schema::hasIndex('email_suppressions', 'email_suppressions_normalized_email_index'))->toBeFalse()
        ->and(Schema::hasIndex('email_suppressions', 'email_suppressions_email_hash_index'))->toBeTrue();
});

it('re-encrypts serialised failure reasons as the plain text the encrypted cast reads, once', function (): void {
    $wrapped = EmailMessage::factory()->create(['failure_reason' => null]);
    $correct = EmailMessage::factory()->create(['failure_reason' => 'Already correct.']);
    DB::table($wrapped->getTable())->where('id', $wrapped->getKey())->update(['failure_reason' => encrypt('Provider outcome is uncertain after delivery worker interruption.')]);
    $correctBefore = DB::table($correct->getTable())->where('id', $correct->getKey())->value('failure_reason');
    $migration = require dirname(__DIR__, 3) . '/database/migrations/2026_11_23_000001_unwrap_serialised_email_failure_reasons.php';

    $migration->up();

    $repaired = DB::table($wrapped->getTable())->where('id', $wrapped->getKey())->value('failure_reason');
    $migration->up();

    expect($wrapped->refresh()->failure_reason)->toBe('Provider outcome is uncertain after delivery worker interruption.')
        ->and(DB::table($wrapped->getTable())->where('id', $wrapped->getKey())->value('failure_reason'))->toBe($repaired)
        ->and(DB::table($correct->getTable())->where('id', $correct->getKey())->value('failure_reason'))->toBe($correctBefore);
});
