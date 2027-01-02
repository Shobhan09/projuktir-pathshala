<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* What the admin cancelled or closed, why, and what has to come back when it opens again: app/Site/Closing.php */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_closings', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // batch, course, enrolment, student, teacher
            $table->unsignedBigInteger('item_id');
            $table->string('active_key', 40)->nullable()->unique(); // batch:5, empty when it is open again
            $table->string('title'); // as it was then: the item may be deleted later
            $table->text('reason');
            $table->json('data');
            $table->string('closed_by');
            $table->string('reopened_by')->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'item_id']);
        });
        Schema::table('site_batches', fn (Blueprint $table) => $table->timestamp('cancelled_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('site_batches', fn (Blueprint $table) => $table->dropColumn('cancelled_at'));
        Schema::dropIfExists('site_closings');
    }
};
