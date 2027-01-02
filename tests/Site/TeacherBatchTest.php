<?php

namespace Tests\Site;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\CourseTopic;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Site\Batch;
use App\Site\BatchUpdates;
use App\Site\SiteDetail;
use App\Site\SiteMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mhquickdev\LicenseClient\Http\Middleware\LicenseCheckMiddleware;
use Tests\TestCase;

/* What a teacher does with the own batches, quizzes and assignments, and the updates about the batches */
class TeacherBatchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $admin;

    private User $teacher;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dashboard_test', config('database.connections.mysql.database'));
        $this->withoutMiddleware(LicenseCheckMiddleware::class);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        config(['website.url' => 'https://site.test', 'website.office_email' => 'office@site.test']);
        $this->admin = User::where('role', 'admin')->firstOrFail();
        $this->teacher = User::where('role', 'instructor')->firstOrFail();
        $this->teacher->forceFill(['is_approved' => true])->save();
        $this->course = Course::create(['instructor_id' => $this->teacher->id, 'title' => 'Figma Design', 'pricing_model' => 'paid', 'status' => 'published', 'visibility' => 'public',
            'course_category_id' => CourseCategory::firstOrCreate(['slug' => 'design'], ['name' => 'Design', 'is_active' => true])->id]);
        Batch::ensure($this->course->id);
        $this->at('2026-12-31 12:00');
    }

    /* In Dhaka */
    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    private function batch(array $more = []): Batch
    {
        return Batch::add($this->course->id, $more + [
            'mode' => 'online', 'status' => 'open', 'admission_ends_on' => '2027-01-20', 'starts_on' => '2027-01-25', 'ends_on' => '2027-04-25',
            'days' => [6, 1], 'time_from' => '20:00', 'time_to' => '21:30', 'seats' => 6,
        ]);
    }

    private function enroll(): User
    {
        $student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $this->course->id, 'status' => 'approved', 'enrolled_at' => now()]);

        return $student;
    }

    private function act(Batch $batch, string $action)
    {
        return $this->actingAs($this->teacher)->from('/instructor/batches')->put("/instructor/batches/$batch->id/$action")->assertRedirect('/instructor/batches');
    }

    public function test_the_teacher_closes_opens_and_finishes_a_batch(): void
    {
        $batch = $this->batch();
        $state = fn () => $batch->fresh()->state();
        $this->act($batch, 'finish')->assertSessionHas('error'); // not running
        $this->act($batch, 'pause')->assertSessionHas('success');
        $this->assertSame('closed', $state());
        $this->assertFalse($batch->fresh()->isOpen());
        $this->assertSame(1, Batch::count()); // no draft of a next one: it may open again
        $this->assertSame('Batch changed', $this->admin->notifications()->latest()->first()->data['title']);
        $this->get('/instructor/batches')->assertOk()->assertSee('Open admission again')->assertSee('You closed the admission');
        $this->act($batch, 'open');
        $this->assertSame('open', $state());

        $this->at('2027-02-10 12:00');
        $this->assertSame('running', $state());
        $this->get('/instructor/batches')->assertSee('Finish batch')->assertSee("course={$this->course->id}&amp;after=$batch->id", false);
        // The next one while this one is running
        $this->get("/instructor/admissions/create?course={$this->course->id}&after=$batch->id")->assertOk()->assertSee('value="20:00"', false)->assertSee('value="6"', false)->assertSee('name="starts_on" value=""', false);
        $this->act($batch, 'finish');
        $this->assertSame('finished', $state());
        $this->act($batch, 'resume');
        $this->assertSame('running', $state());
        $this->act($batch, 'finish');
        $this->actingAs($this->admin)->get('/admin/website/batches/finished')->assertOk()->assertSee("batches/$batch->id/resume", false);
        $this->put("/admin/website/batches/$batch->id/resume");
        $this->assertSame('running', $state());

        $other = User::factory()->create(['role' => 'instructor', 'is_approved' => true]);
        $this->actingAs($other)->put("/instructor/batches/$batch->id/finish")->assertNotFound();
        $this->assertSame('running', $state());
    }

    public function test_the_teacher_finds_a_batch(): void
    {
        $this->batch();
        $this->batch(['starts_on' => '2026-11-01', 'admission_ends_on' => '2026-10-30', 'ends_on' => '2026-12-01', 'mode' => 'offline', 'has_next' => true]);
        $this->batch(['starts_on' => '2026-12-01', 'admission_ends_on' => '2026-11-30', 'has_next' => true]);
        $see = fn (string $query) => preg_match_all('/data-batch="([^"]+)"/', $this->actingAs($this->teacher)->get("/instructor/batches?$query")->assertOk()->getContent(), $found) ? $found[1] : [];
        $this->assertSame(['GD-01', 'GD-03', 'GD-02'], $see('')); // open, running, finished
        $this->assertSame(['GD-02'], $see('find=gd-02'));
        $this->assertSame(['GD-02'], $see('find=offline'));
        $this->assertSame(['GD-03'], $see('state=running'));
        $this->assertSame([], $see('state=running&find=GD-02'));
        $this->assertCount(3, $see('state=nothing&find=Figma'));
    }

    public function test_the_updates_come_once_and_together(): void
    {
        $sent = fn () => $this->teacher->notifications()->where('data->type', 'course_update')->get()->map(fn ($one) => $one->data['title'])->sort()->values()->all();
        $mails = fn () => Mail::sent(SiteMail::class, fn ($mail) => $mail->kind === 'teacher-batch-updates')->count();
        $this->batch();
        $this->batch(['mode' => 'offline', 'admission_ends_on' => '2027-01-18']);
        $this->assertSame(2, BatchUpdates::sendDue()); // both admissions are open
        $this->assertSame(['GD-01: Admission is open', 'GD-02: Admission is open'], $sent());
        $this->teacher->notifications()->delete();
        Mail::fake();
        $this->assertSame(0, BatchUpdates::sendDue()); // 20 days before
        $this->at('2027-01-13 08:30');
        $this->assertSame(0, BatchUpdates::sendDue()); // too early in the morning
        $this->at('2027-01-13 09:00');
        $this->assertSame(2, BatchUpdates::sendDue());
        $this->assertSame(0, BatchUpdates::sendDue());
        $this->assertSame(['GD-01: Admission ends in 7 days', 'GD-02: Admission ends in 5 days'], $sent());
        $this->assertSame(1, $mails()); // one for both
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->hasTo($this->teacher->email) && str_contains($mail->render(), '6 of 6 seats left') && str_contains($mail->render(), 'GD-02'));

        // The seats, also at night
        $this->at('2027-01-13 23:00');
        $first = Batch::firstWhere('name', 'GD-01');
        $first->put($this->enroll()->id);
        $this->artisan('site:send-replies')->assertSuccessful();
        $this->assertContains('GD-01: Few seats left', $sent());
        foreach (range(1, 5) as $one) {
            $first->put($this->enroll()->id);
        }
        BatchUpdates::sendDue();
        $this->assertContains('GD-01: All seats taken', $sent());

        $this->at('2027-01-17 10:00');
        BatchUpdates::sendDue();
        $this->assertContains('GD-02: Admission ends tomorrow', $sent());
        $this->at('2027-01-19 10:00');
        BatchUpdates::sendDue();
        $this->assertContains('GD-02: Admission is over', $sent());
        $this->assertNotContains('GD-01: Admission ends tomorrow', $sent()); // it is full
        $this->at('2027-01-22 10:00');
        BatchUpdates::sendDue();
        $this->assertContains('GD-01: Classes start in 3 days', $sent());
        $this->at('2027-03-26 10:00');
        $this->assertSame(2, BatchUpdates::sendDue());
        $this->assertContains('GD-01: Last class in 30 days', $sent());
        $this->at('2027-04-10 10:00');
        $this->assertSame(2, BatchUpdates::sendDue());
        $this->assertContains('GD-01: Last class in 15 days', $sent());
        $text = fn () => $this->teacher->notifications()->where('data->title', 'like', 'GD-01: Last class%')->get()->map(fn ($one) => $one->data['message'] ?? $one->data['body'] ?? json_encode($one->data))->implode(' ');
        $this->assertStringContainsString('Time to open the admission of the next batch', $text());
        $next = $this->batch(['admission_ends_on' => '2027-04-30', 'starts_on' => '2027-05-05', 'ends_on' => '2027-08-05']);
        $this->at('2027-04-18 10:00');
        $this->assertSame(3, BatchUpdates::sendDue()); // with the start of the next one
        $this->assertContains('GD-01: Last class in 7 days', $sent());
        $this->assertStringContainsString("The admission of the next batch, $next->name, is open", $text());
        $next->delete();

        // A new last day is told again
        Batch::where('name', 'GD-01')->update(['ends_on' => '2027-05-10']);
        $this->at('2027-05-03 10:00');
        $this->assertSame(1, BatchUpdates::sendDue());
        Batch::query()->update(['finished_at' => now(), 'ends_on' => '2027-05-09']);
        $this->assertSame(0, BatchUpdates::sendDue());
    }

    public function test_the_teacher_and_the_admins_hear_of_every_new_student(): void
    {
        $old = $this->enroll();
        $batch = $this->batch();
        $batch->put($old->id);
        BatchUpdates::know($batch, [$old->id]); // from before the batches
        BatchUpdates::sendDue();
        $told = fn (User $user) => $user->notifications()->where('data->title', 'like', '%new student%')->orWhere(fn ($query) => $query->where('notifiable_id', $user->id)->where('data->title', 'like', '%New student%'))->get()->map(fn ($one) => $one->data['title'])->unique()->values()->all();
        $this->assertSame([], $told($this->teacher));
        $this->assertSame(1, $this->admin->notifications()->where('data->title', 'GD-01: Admission is open')->count());
        $office = fn () => Mail::sent(SiteMail::class, fn ($mail) => $mail->kind === 'office-batch-updates')->count();
        $this->assertSame(1, $office());
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'office-batch-updates' && $mail->hasTo('office@site.test') && str_contains($mail->render(), $this->teacher->name) && str_contains($mail->render(), 'Last day of admission: 20 Jan 2027'));

        $student = $this->enroll();
        $batch->put($student->id);
        $this->assertSame(1, BatchUpdates::sendDue());
        $this->assertSame(0, BatchUpdates::sendDue());
        foreach ([$this->teacher, $this->admin] as $user) {
            $this->assertSame(['GD-01: New student'], $told($user));
            $this->assertStringContainsString("$student->name. 2 students enrolled, 4 of 6 seats left.", json_encode($user->notifications()->get()->pluck('data'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $this->assertSame(1, $office()); // the office had the email about the order

        // Two in the same minute are one update. A cancelled one is none
        foreach ([$this->enroll(), $this->enroll(), $gone = $this->enroll()] as $one) {
            $batch->put($one->id);
        }
        Enrollment::where('user_id', $gone->id)->update(['status' => 'cancelled']);
        $this->assertSame(1, BatchUpdates::sendDue());
        $this->assertContains('GD-01: 2 new students', $told($this->admin));
    }

    public function test_a_short_course_has_only_the_last_reminder(): void
    {
        $this->batch(['starts_on' => '2027-01-02', 'ends_on' => '2027-01-31', 'admission_ends_on' => null]); // 30 days
        $this->at('2027-01-02 10:00');
        $this->assertSame(0, BatchUpdates::sendDue());
        $this->at('2027-01-16 10:00');
        $this->assertSame(1, BatchUpdates::sendDue());
    }

    public function test_the_admin_sees_every_teacher_with_the_courses(): void
    {
        $this->batch(['starts_on' => '2026-12-01', 'admission_ends_on' => '2026-11-30', 'has_next' => true]);
        $this->batch()->put($this->enroll()->id);
        $other = User::factory()->create(['role' => 'instructor', 'is_approved' => true, 'name' => 'Nadia Other']);
        $make = fn (string $title) => Course::create(['instructor_id' => $other->id, 'title' => $title, 'pricing_model' => 'paid', 'status' => 'published', 'visibility' => 'public'])->id;
        SiteDetail::store('course', $closed = $make('Logo Live'), ['type' => 'live']);
        SiteDetail::store('course', $video = $make('SEO Videos'), ['type' => 'video']);
        $see = function (string $path) {
            $page = $this->actingAs($this->admin)->get("/admin/website/overview$path")->assertOk();
            preg_match_all('/data-course="(\d+)"/', $page->getContent(), $found);

            return [$page, array_map('intval', $found[1])];
        };
        [$page, $all] = $see('');
        $this->assertEqualsCanonicalizing([$this->course->id, $closed, $video], array_values(array_intersect($all, [$this->course->id, $closed, $video])));
        $page->assertSee('Nadia Other')->assertSee('GD-01')->assertSee('GD-02')->assertSee('1 enrolled, 5 seats left')->assertSee("batches/create?course=$closed", false);
        $this->assertSame([$this->course->id], $see('/admission')[1]);
        $this->assertSame([$this->course->id], $see('/classes')[1]);
        $this->assertContains($closed, $see('/closed')[1]);
        $this->assertNotContains($video, $see('/closed')[1]);
        $this->assertEqualsCanonicalizing([$closed, $video], $see('?find=nadia')[1]);
        $this->assertSame([$this->course->id], $see('?find=gd-02')[1]);
        $this->get('/admin/website/overview/nothing')->assertNotFound();
        $this->actingAs($this->teacher)->get('/admin/website/overview')->assertStatus(403);
    }

    public function test_a_quiz_and_an_assignment_can_be_off(): void
    {
        $topic = CourseTopic::create(['course_id' => $this->course->id, 'title' => 'Start', 'order' => 0]);
        $quiz = Quiz::create(['course_topic_id' => $topic->id, 'title' => 'Colour quiz', 'passing_score' => 50, 'order' => 0]);
        $task = Assignment::create(['course_topic_id' => $topic->id, 'title' => 'Draw a logo', 'order' => 1]);
        Lesson::create(['course_topic_id' => $topic->id, 'title' => 'Welcome', 'video_type' => 'url', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'order' => 2]);
        $student = $this->enroll();
        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $quiz->id, 'enrollment_id' => Enrollment::where('user_id', $student->id)->value('id'), 'score' => 80, 'passed' => true, 'total_questions' => 1, 'correct_answers' => 1, 'started_at' => now(), 'completed_at' => now()]);
        AssignmentSubmission::create(['user_id' => $student->id, 'assignment_id' => $task->id, 'enrollment_id' => Enrollment::where('user_id', $student->id)->value('id'), 'status' => 'pending', 'submitted_at' => now()]);
        $sees = function () use ($student, $topic) {
            $this->actingAs($student);

            return [$topic->quizzes()->count(), $topic->assignments()->count()];
        };
        $this->assertSame([1, 1], $sees());
        $this->get("/student/courses/{$this->course->id}/access")->assertOk()->assertSee('Colour quiz')->assertSee('Draw a logo');

        $this->actingAs($this->teacher)->get('/instructor/quizzes')->assertOk()->assertSee('On: the students see it.');
        $this->put("/instructor/quizzes/$quiz->id/switch")->assertSessionHas('success');
        $this->put("/instructor/assignments/$task->id/switch");
        $this->get('/instructor/quizzes')->assertOk()->assertSee('Colour quiz')->assertSee('Off: the students');
        $this->get('/instructor/assignments')->assertOk()->assertSee('Draw a logo')->assertSee('Off: the students');

        $this->assertSame([0, 0], $sees());
        $this->get("/student/courses/{$this->course->id}/access")->assertOk()->assertDontSee('Colour quiz')->assertDontSee('Draw a logo');
        $this->get('/student/assignments')->assertOk()->assertSee('Draw a logo'); // what was sent before
        $this->get('/student/quiz-attempts')->assertOk()->assertSee('Colour quiz');
        $this->get('/student/dashboard')->assertOk();
        $this->put("/instructor/quizzes/$quiz->id/switch", ['on' => 1])->assertForbidden();

        $other = User::factory()->create(['role' => 'instructor', 'is_approved' => true]);
        $this->actingAs($other)->put("/instructor/quizzes/$quiz->id/switch", ['on' => 1])->assertNotFound();
        $this->actingAs($this->teacher)->put("/instructor/quizzes/$quiz->id/switch", ['on' => 1]);
        $this->assertSame([1, 0], $sees());
    }
}
