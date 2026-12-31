<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Every address a course has had on the website, /courses/advanced-excel-with-ai: app/Site/CourseAddress.php */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_course_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 100)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_course_addresses');
    }
};
