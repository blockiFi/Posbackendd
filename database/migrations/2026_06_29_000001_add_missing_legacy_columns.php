<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brings databases built only from migrations in line with the original
 * database, where these changes were made by hand and never recorded:
 *
 *  - dispensers.active was added (2026_06_30_000001 places a column after it);
 *  - supplies.recieved_by and supplies.delivered_at accept NULL, because a
 *    supply is saved before it has been delivered.
 *
 * Every step checks the current schema first, so this does nothing on a
 * database that already has the changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dispensers') && ! Schema::hasColumn('dispensers', 'active')) {
            Schema::table('dispensers', function (Blueprint $table) {
                // The default keeps any existing dispensers active.
                $table->tinyInteger('active')->default(1)->after('capacity');
            });
        }

        if (Schema::hasTable('supplies')) {
            foreach (Schema::getColumns('supplies') as $column) {
                if (in_array($column['name'], ['recieved_by', 'delivered_at'], true) && ! $column['nullable']) {
                    Schema::table('supplies', function (Blueprint $table) use ($column) {
                        $table->string($column['name'])->nullable()->change();
                    });
                }
            }
        }
    }

    public function down(): void
    {
        // Intentionally empty: on older databases these changes existed before
        // this migration ran, so undoing them could destroy existing data.
    }
};
