<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Gives a test its own in-memory SQLite database holding only the tables
// Analysis & Planning data needs (built with the real migration).
// It never touches the MySQL test database.
trait ApSqliteScaffold
{
    protected function bootApTables(): void
    {
        config([
            'database.connections.ap_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'ap_test',
        ]);
        DB::purge('ap_test');

        Schema::create('companies', fn ($t) => $t->id());
        Schema::create('users', fn ($t) => $t->id());
        DB::table('companies')->insert([['id' => 1], ['id' => 2]]);
        DB::table('users')->insert([['id' => 7]]);

        (require base_path('database/migrations/2026_30_06_000032_create_ap_data_tables.php'))->up();
    }

    // Same in-memory database, plus the Financial Studies tables (migrations 000033 and 000035).
    // Companies 3 and 4 exist as well, so a test can check that one company never sees another's studies.
    protected function bootFsTables(): void
    {
        $this->bootApTables();
        DB::table('companies')->insert([['id' => 3], ['id' => 4]]);
        DB::table('users')->insert([['id' => 8]]);
        (require base_path('database/migrations/2026_30_06_000033_create_fs_studies_tables.php'))->up();
        (require base_path('database/migrations/2026_30_06_000035_create_fs_share_links_table.php'))->up();
        // share links keep an encrypted copy of the token; the test brings its own key, so it never depends on .env
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32)), 'app.cipher' => 'AES-256-CBC']);
        app()->forgetInstance('encrypter');
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('encrypter');
    }
}
