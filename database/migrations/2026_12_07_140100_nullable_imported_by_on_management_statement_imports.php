<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('management_statement_imports')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            // SQLite test DB: recreate is heavy; skip — tests that need null imported_by use MySQL CI or tolerate.
            return;
        }

        DB::statement('ALTER TABLE management_statement_imports DROP FOREIGN KEY management_statement_imports_imported_by_foreign');
        DB::statement('ALTER TABLE management_statement_imports MODIFY imported_by BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE management_statement_imports ADD CONSTRAINT management_statement_imports_imported_by_foreign FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE SET NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('management_statement_imports')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE management_statement_imports DROP FOREIGN KEY management_statement_imports_imported_by_foreign');
        DB::statement('ALTER TABLE management_statement_imports MODIFY imported_by BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE management_statement_imports ADD CONSTRAINT management_statement_imports_imported_by_foreign FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE CASCADE');
    }
};
