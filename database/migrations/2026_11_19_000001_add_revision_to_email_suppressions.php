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
        $table = TableName::resolve('email_suppressions');

        if (! Schema::hasColumn($table, 'revision')) {
            Schema::table($table, static function (Blueprint $blueprint): void {
                $blueprint->uuid('revision')->nullable();
            });
        }
    }

    public function down(): void
    {
        $table = TableName::resolve('email_suppressions');

        if (Schema::hasColumn($table, 'revision')) {
            Schema::table($table, static function (Blueprint $blueprint): void {
                $blueprint->dropColumn('revision');
            });
        }
    }
};
