<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The teacher closed the admission, or finished the batch, before its date
        Schema::table('site_batches', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('finished_at')->nullable();
        });

        // The updates that were sent, so none comes twice: app/Site/BatchUpdates.php
        Schema::create('site_batch_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('site_batches')->cascadeOnDelete();
            $table->string('kind', 40); // ends-3:2027-01-20
            $table->timestamps();
            $table->unique(['batch_id', 'kind']);
        });

        // The quizzes and assignments the students do not see: app/Site/SwitchedOff.php
        Schema::create('site_switched_off', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('item_id');
            $table->timestamps();
            $table->unique(['kind', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_switched_off');
        Schema::dropIfExists('site_batch_updates');
        Schema::table('site_batches', fn (Blueprint $table) => $table->dropColumn(['paused_at', 'finished_at']));
    }
};
