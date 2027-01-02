<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* New updates: "Admission is open" and "New student" (app/Site/BatchUpdates.php). The batches and students from before
   are not news, so they count as sent */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("INSERT IGNORE INTO site_batch_updates (batch_id, kind, created_at, updated_at)
            SELECT id, 'began', now(), now() FROM site_batches WHERE status = 'open'");
        DB::statement("INSERT IGNORE INTO site_batch_updates (batch_id, kind, created_at, updated_at)
            SELECT batch_id, CONCAT('student:', user_id), now(), now() FROM site_batch_students");
    }

    public function down(): void
    {
        DB::table('site_batch_updates')->where('kind', 'began')->orWhere('kind', 'like', 'student:%')->delete();
    }
};
