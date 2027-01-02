<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* The batch numbers of a category, for the courses of all teachers together: app/Site/BatchSeries.php.
   The batches we have keep their names */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_batch_series', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->primary(); // 0: courses without a category
            $table->string('code', 8)->unique(); // DM of DM-03
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
        // A course has no code of its own any more. Its row stays: whoever changes its batches locks it
        Schema::table('site_course_codes', fn (Blueprint $table) => $table->string('code', 8)->nullable()->change());
    }

    public function down(): void
    {
        Schema::dropIfExists('site_batch_series');
    }
};
