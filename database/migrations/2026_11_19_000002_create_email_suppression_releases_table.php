<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'email_suppression_releases';

    public function up(): void
    {
        if (TableName::existsAndIsOwned(self::TABLE, basename(__FILE__, '.php'))) {
            return;
        }

        Schema::create(TableName::resolve(self::TABLE), static function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->unsignedBigInteger('suppression_id')->index(TableName::index(self::TABLE, 'suppression_id', 'index'));
            $blueprint->unsignedBigInteger('site_id');
            $blueprint->string('causer_type');
            $blueprint->string('causer_id');
            $blueprint->string('reason', 64);
            $blueprint->dateTime('released_at');
        });
    }

    public function down(): void
    {
        if (TableName::migrationRecorded(basename(__FILE__, '.php'))) {
            Schema::dropIfExists(TableName::resolve(self::TABLE));
        }
    }
};
