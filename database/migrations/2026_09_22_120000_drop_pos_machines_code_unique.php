<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos_machines')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('pos_machines'));
        $uniqueCodeIndex = $indexes->first(
            fn (array $index): bool => ($index['unique'] ?? false)
                && ! ($index['primary'] ?? false)
                && $index['columns'] === ['code'],
        );

        if ($uniqueCodeIndex === null) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $indexName = $uniqueCodeIndex['name'];

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "'.$indexName.'"');

            return;
        }

        Schema::table('pos_machines', function ($table) use ($indexName): void {
            $table->dropUnique($indexName);
        });
    }

    public function down(): void
    {
        // Intentionally empty: restoring a unique index would block soft-deleted code reuse.
    }
};
