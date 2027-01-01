<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A block that counts for every site belongs to none, and so does the note that it was lifted. */
return new class extends Migration
{
    private const string TABLE = 'email_suppression_releases';

    public function up(): void
    {
        $table = TableName::resolve(self::TABLE);

        if (Schema::hasColumn($table, 'site_id')) {
            Schema::table($table, static function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('site_id')->nullable()->change();
            });
        }
    }

    /** The column stays nullable: the notes without a site could not be kept otherwise. */
    public function down(): void {}
};
