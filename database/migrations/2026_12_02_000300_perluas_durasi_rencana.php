<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'transaksi';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE rencana DROP CONSTRAINT IF EXISTS ck_rencana_durasi;
            ALTER TABLE rencana
                ADD CONSTRAINT ck_rencana_durasi CHECK (durasi_jam BETWEEN 1 AND 24);
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        if ($db->table('rencana')->whereNotIn('durasi_jam', [2, 4, 6, 8])->exists()) {
            throw new RuntimeException('Durasi rencana kustom masih tersimpan. Ubah durasinya sebelum membatalkan migrasi.');
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE rencana DROP CONSTRAINT IF EXISTS ck_rencana_durasi;
            ALTER TABLE rencana
                ADD CONSTRAINT ck_rencana_durasi CHECK (durasi_jam IN (2, 4, 6, 8));
        SQL);
    }
};
