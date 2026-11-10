<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An erased suppression keeps only its address hash, so it still blocks mail to that address. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(TableName::resolve('email_suppressions'), function (Blueprint $table): void {
            $table->text('email')->nullable()->change();
            $table->text('normalized_email')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Erased rows have no address to restore, so the columns stay nullable.
    }
};
