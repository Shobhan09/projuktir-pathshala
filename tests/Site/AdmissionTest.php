<?php

namespace Tests\Site;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\User;
use App\Site\Admission;
use App\Site\Batch;
use App\Site\SiteDetail;
use App\Site\SiteMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mhquickdev\LicenseClient\Http\Middleware\LicenseCheckMiddleware;
use Tests\TestCase;

/* A teacher asks for a batch, the admin opens its admission */
class AdmissionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const FORM = [
        'mode' => 'online', 'admission_ends_on' => '2027-01-20', 'starts_on' => '2027-01-29', 'ends_on' => '2027-04-28',
        'days' => ['6', '1', '3'], 'time_from' => '21:00', 'time_to' => '22:30', 'seats' => '2',
        'support' => [['days' => ['6'], 'from' => '15:00', 'to' => '16:00'], ['from' => '', 'to' => '']],
    ];

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dashboard_test', config('database.connections.mysql.database'));
        $this->withoutMiddleware(LicenseCheckMiddleware::class);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        Carbon::setTestNow('2026-12-31 12:00:00');
        config(['website.url' => 'https://site.test', 'website.office_email' => 'office@site.test']);
        $this->admin = User::where('role', 'admin')->firstOrFail();
        $this->teacher = User::where('role', 'instructor')->firstOrFail();
        $this->teacher->forceFill(['is_approved' => true])->save();
    }

    public function test_the_batch_opens_with_the_approval_and_closes_after_its_last_day(): void
    {
        $course = $this->makeCourse();
        $this->ask($course)->assertRedirect('/instructor/batches');
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'office-admission' && $mail->hasTo('office@site.test'));
        $this->assertSame(0, Batch::where('course_id', $course->id)->count());
        $this->assertSame('video', $this->onWebsite($course)['type']); // nothing changes before the approval
        $this->get('/instructor/batches')->assertOk()->assertSee('New online batch')->assertSee('Waiting');

        $admission = Admission::sole();
        $this->actingAs($this->admin)->get('/admin/website/admissions')->assertOk()->assertSee('Figma Design')->assertSee('data-waiting="1"', false);
        $this->get("/admin/website/admissions/$admission->id/edit")->assertOk()->assertSee('value="2027-01-29"', false);
        $this->put("/admin/website/admissions/$admission->id")->assertRedirect('/admin/website/admissions')->assertSessionHasNoErrors();
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'teacher-batch-approved' && $mail->hasTo($this->teacher->email) && $mail->render() !== '');
        foreach (['', '/approved', '/rejected'] as $page) {
            $this->get("/admin/website/admissions$page")->assertOk();
        }

        $shown = $this->onWebsite($course);
        $this->assertSame(['live', 3], [$shown['type'], $shown['months']]); // it was a recorded one without a length
        [$batch] = $shown['batches'];
        $this->assertSame(['GD-01', 1, 'open', 2, 20], [$batch['name'], $batch['number'], $batch['status'], $batch['seatsLeft'], $batch['daysLeft']]);
        $this->assertSame(['শুক্রবার', '20 January 2027', 'Sat · 3:00 PM – 4:00 PM'], [$batch['startDay']['bn'], $batch['admissionEnds']['en'], $batch['support'][0]['en']]);
        $this->assertCount(1, $batch['support']);

        Carbon::setTestNow('2027-01-20 23:00:00'); // 21 January in Dhaka
        [$batch] = $this->onWebsite($course)['batches'];
        $this->assertSame('closed', $batch['status']);
        $this->assertArrayNotHasKey('daysLeft', $batch);
        $this->assertFalse(Batch::firstWhere('name', 'GD-01')->isOpen());
        $this->assertSame('draft', Batch::firstWhere('name', 'GD-02')->status); // for the admin
        $this->get('/admin/website/batches/closed')->assertOk()->assertSee('GD-01');

        // The next batch of the teacher gets that draft
        $this->ask($course, ['admission_ends_on' => '2027-02-10', 'starts_on' => '2027-02-15', 'ends_on' => '2027-05-15'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put('/admin/website/admissions/'.Admission::latest('id')->value('id'))->assertSessionHasNoErrors();
        $this->assertSame(['open', 1], [Batch::firstWhere('name', 'GD-02')->state(), Batch::where(['course_id' => $course->id, 'number' => 2])->count()]);
    }

    public function test_the_last_day_is_open_and_the_seats_close_it_too(): void
    {
        $course = $this->makeCourse();
        $this->ask($course);
        $this->actingAs($this->admin)->put('/admin/website/admissions/'.Admission::value('id'));
        Carbon::setTestNow('2027-01-20 12:00:00');
        $batch = Batch::firstWhere('name', 'GD-01');
        $this->assertSame(['open', 0], [$batch->state(), $batch->daysLeft()]);
        foreach ([1, 2] as $one) {
            Enrollment::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'course_id' => $course->id, 'status' => 'approved', 'enrolled_at' => now()]);
        }
        $this->assertSame('full', $this->onWebsite($course)['batches'][0]['status']);
        $this->assertFalse(Batch::firstWhere('name', 'GD-01')->isOpen());
    }

    public function test_a_wrong_batch_is_refused(): void
    {
        $course = $this->makeCourse();
        foreach ([
            'admission_ends_on' => '2026-12-30', 'ends_on' => '2027-01-28', 'days' => [], 'seats' => '0',
            'support' => [['days' => ['6'], 'from' => '15:00', 'to' => '']],
        ] as $field => $value) {
            $this->ask($course, [$field => $value])->assertSessionHasErrors($field);
        }
        $this->ask($course, ['admission_ends_on' => '2027-01-29'])->assertSessionHasErrors('admission_ends_on'); // the day of the first class
        $this->ask($this->makeCourse('Free one', 'free'))->assertSessionHasErrors('course_id');
        $other = User::factory()->create(['role' => 'instructor', 'is_approved' => true]);
        $this->actingAs($other)->post('/instructor/admissions', self::FORM + ['course_id' => $course->id])->assertSessionHasErrors('course_id');
        $this->assertSame(0, Admission::count());

        $this->ask($course)->assertSessionHasNoErrors();
        $this->ask($course)->assertSessionHasErrors('starts_on'); // it waits already
        $id = Admission::value('id');
        $this->actingAs($other)->get("/instructor/admissions/$id/edit")->assertNotFound();
        $this->delete("/instructor/admissions/$id")->assertNotFound();
        $this->put("/admin/website/admissions/$id")->assertForbidden();
        $this->assertSame('waiting', Admission::value('status'));
    }

    public function test_a_rejected_batch_is_changed_and_sent_again(): void
    {
        $this->ask($this->makeCourse());
        $admission = Admission::sole();
        $this->actingAs($this->admin)->put("/admin/website/admissions/$admission->id/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->put("/admin/website/admissions/$admission->id/reject", ['reason' => 'Too few seats'])->assertSessionHasNoErrors();
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'teacher-batch-rejected' && str_contains($mail->render(), 'Too few seats'));
        $this->put("/admin/website/admissions/$admission->id")->assertSessionHasErrors('status');
        $this->assertSame(0, Batch::count());

        $this->actingAs($this->teacher)->get('/instructor/batches')->assertSee('Too few seats');
        $this->get("/instructor/admissions/$admission->id/edit")->assertOk()->assertSee('Too few seats');
        $this->put("/instructor/admissions/$admission->id", ['seats' => 30] + self::FORM)->assertSessionHasNoErrors();
        $this->assertSame(['waiting', null, 30], [$admission->refresh()->status, $admission->reason, $admission->seats]);

        // The admin can also change it and open it at once. An approved one is closed for the teacher
        $this->actingAs($this->admin)->put("/admin/website/admissions/$admission->id", ['seats' => 40] + self::FORM)->assertSessionHasNoErrors();
        $this->assertSame(['GD-01', 40], [($batch = Batch::sole())->name, $batch->seats]);
        $this->actingAs($this->teacher)->put("/instructor/admissions/$admission->id", self::FORM)->assertForbidden();
    }

    public function test_the_batch_goes_with_the_course(): void
    {
        $this->actingAs($this->teacher)->get('/instructor/courses/create')->assertOk()->assertSee('id="course-batch"', false)->assertSee('course-batch.js');
        $form = [
            'title' => 'Figma Design', 'description' => 'About', 'visibility' => 'public', 'difficulty' => 'beginner', 'pricing_model' => 'paid', 'regular_price' => 100, 'course_type' => 'live',
            'course_category_id' => CourseCategory::firstOrCreate(['slug' => 'design'], ['name' => 'Design', 'is_active' => true])->id, 'course_language_id' => \App\Models\CourseLanguage::value('id'),
        ];
        $wrong = ['batch' => ['online' => ['send' => '1', 'seats' => ''] + self::FORM], 'status' => 'published'] + $form;
        $before = Course::count();
        $this->postJson('/instructor/courses', ['course_type' => '', 'batch' => []] + $wrong)->assertStatus(422)->assertJsonValidationErrors('course_type');
        $this->postJson('/instructor/courses', ['course_type' => 'moon', 'batch' => []] + $wrong)->assertStatus(422)->assertJsonValidationErrors('course_type');
        $this->postJson('/instructor/courses', $wrong)->assertStatus(422)->assertJsonValidationErrors(['batch.online.seats' => 'Online batch: ']);
        $this->assertSame($before, Course::count());

        // A draft can be half full, and the admin does not see it
        $id = $this->postJson('/instructor/courses', ['status' => 'draft'] + $wrong)->assertSuccessful()->json('course.id');
        $this->assertSame(['draft', null], [Admission::sole()->status, Admission::sole()->seats]);
        $this->get("/instructor/courses/$id/edit")->assertOk()->assertSee('name="batch[online][starts_on]" value="2027-01-29"', false);

        $right = ['batch' => ['online' => ['send' => '1'] + self::FORM], 'status' => 'published'] + $form;
        $this->putJson("/instructor/courses/$id", $right)->assertSuccessful();
        $this->assertSame(['waiting', 2], [Admission::sole()->status, Admission::sole()->seats]);

        // The batch first: it opens together with the course
        $this->actingAs($this->admin)->put('/admin/website/admissions/'.Admission::value('id'))->assertSessionHasNoErrors();
        $this->assertNull($this->onWebsite(Course::find($id)));
        Course::find($id)->update(['status' => 'published']);
        $this->assertSame('open', $this->onWebsite(Course::find($id))['batches'][0]['status']);
        $this->actingAs($this->teacher)->get("/instructor/courses/$id/edit")->assertOk()->assertSee("instructor/admissions/create?course=$id", false)->assertDontSee('batch[online]');

        // The type of a course with a batch stays until the batch is finished
        $this->putJson("/instructor/courses/$id", ['course_type' => 'offline', 'status' => 'published'] + $form)->assertStatus(422)->assertJsonValidationErrors('course_type');
        $this->putJson("/instructor/courses/$id", ['course_type' => 'video', 'status' => 'published'] + $form)->assertStatus(422);

        // Recorded: no batch, also when one is sent
        $video = $this->postJson('/instructor/courses', ['course_type' => 'video'] + $right)->assertSuccessful()->json('course.id');
        $this->assertSame(['video', false, 0], [SiteDetail::of('course', $video)['type'], (bool) Course::find($video)->is_live_course, Admission::where('course_id', $video)->count()]);

        // Without a batch, and switched off again
        $id = $this->postJson('/instructor/courses', ['status' => 'draft', 'batch' => ['online' => ['send' => '0'], 'offline' => ['send' => '0']]] + $form)->assertSuccessful()->json('course.id');
        $this->putJson("/instructor/courses/$id", ['status' => 'draft'] + $right)->assertSuccessful();
        $this->assertSame(1, Admission::where('course_id', $id)->count());
        $this->putJson("/instructor/courses/$id", ['status' => 'draft', 'batch' => ['online' => ['send' => '0']]] + $form)->assertSuccessful();
        $this->assertSame(0, Admission::where('course_id', $id)->count());

        // Online and offline together, each with its own first class
        $offline = ['send' => '1', 'mode' => 'online', 'starts_on' => '2027-02-05'] + self::FORM; // "mode" does not count
        $both = fn (array $changes = []) => ['batch' => ['online' => $right['batch']['online'], 'offline' => $changes + $offline], 'course_type' => 'both'] + $right;
        $this->putJson("/instructor/courses/$id", $both(['starts_on' => '']))->assertStatus(422)->assertJsonValidationErrors(['batch.offline.starts_on' => 'Offline batch: ']);
        $this->assertSame(0, Admission::where('course_id', $id)->count());
        $this->putJson("/instructor/courses/$id", $both())->assertSuccessful();
        $this->putJson("/instructor/courses/$id", $both())->assertSuccessful(); // the same two again
        $this->assertSame(['online', 'offline'], Admission::where('course_id', $id)->orderBy('id')->pluck('mode')->all());
        foreach (Admission::where('course_id', $id)->pluck('id') as $admission) {
            $this->actingAs($this->admin)->put("/admin/website/admissions/$admission")->assertSessionHasNoErrors();
        }
        Course::find($id)->update(['status' => 'published']);
        $this->assertSame(
            [['online', '29 January 2027', 'open'], ['offline', '5 February 2027', 'open']],
            array_map(fn ($batch) => [$batch['mode'], $batch['startDate']['en'], $batch['status']], $this->onWebsite(Course::find($id))['batches'])
        );
    }

    private function ask(Course $course, array $changes = [])
    {
        return $this->actingAs($this->teacher)->post('/instructor/admissions', $changes + self::FORM + ['course_id' => $course->id]);
    }

    private function onWebsite(Course $course): ?array
    {
        return collect($this->getJson('/api/site-content')->assertOk()->json('courses'))->firstWhere('id', $course->id);
    }

    private function makeCourse(string $title = 'Figma Design', string $pricing = 'paid'): Course
    {
        return Course::create(['instructor_id' => $this->teacher->id, 'title' => $title, 'pricing_model' => $pricing, 'status' => 'published', 'visibility' => 'public',
            'course_category_id' => CourseCategory::firstOrCreate(['slug' => 'design'], ['name' => 'Design', 'is_active' => true])->id]);
    }
}
