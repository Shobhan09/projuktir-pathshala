<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* The batches the teachers ask for, and the last day of an admission: app/Site/Admission.php */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_batches', function (Blueprint $table) {
            $table->date('admission_ends_on')->nullable()->after('status'); // empty: until the first day
            $table->json('support')->nullable()->after('time_to'); // [{ days, from, to }]
        });

        Schema::create('site_admissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('site_batches')->nullOnDelete(); // after the approval
            $table->string('status', 10); // draft, waiting, approved, rejected
            $table->text('reason')->nullable(); // of the rejection
            $table->unsignedInteger('number')->nullable(); // a draft can be without everything
            $table->string('mode', 10)->default('online');
            $table->date('admission_ends_on')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->json('days');
            $table->string('time_from', 5)->nullable();
            $table->string('time_to', 5)->nullable();
            $table->json('support')->nullable();
            $table->unsignedInteger('seats')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_admissions');
        Schema::table('site_batches', fn (Blueprint $table) => $table->dropColumn(['admission_ends_on', 'support']));
    }
};
