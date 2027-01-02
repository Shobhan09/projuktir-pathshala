<?php

namespace Tests\Site;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\User;
use App\Site\Batch;
use App\Site\Closing;
use App\Site\Roll;
use App\Site\SiteContent;
use App\Site\SiteDetail;
use App\Site\SiteMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mhquickdev\LicenseClient\Http\Middleware\LicenseCheckMiddleware;
use Tests\TestCase;

/* What the admin cancels and closes, and opens again: Closing.php, ClosedAccount.php */
class ClosingTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNT = 'cccccccccccccccccccccccc';

    protected $seed = true;

    private User $admin;

    private User $teacher;

    private Course $course;

    private int $status = 200;

    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dashboard_test', config('database.connections.mysql.database'));
        $this->withoutMiddleware(LicenseCheckMiddleware::class);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->asked[] = [str($request->url())->after('/api/admin')->toString(), $request->data()];

            return Http::response(['orders' => [], 'courses' => []], $this->status);
        });
        Carbon::setTestNow('2026-12-29 12:00:00');
        $this->admin = User::where('role', 'admin')->firstOrFail();
        $this->teacher = User::factory()->create(['role' => 'instructor', 'is_approved' => true]);
        $this->course = Course::create(['instructor_id' => $this->teacher->id, 'title' => 'Web Design', 'pricing_model' => 'paid', 'regular_price' => 900, 'status' => 'published', 'visibility' => 'public',
            'course_category_id' => CourseCategory::firstOrCreate(['slug' => 'web'], ['name' => 'Web', 'is_active' => true])->id]);
        SiteDetail::store('course', $this->course->id, ['type' => 'live']);
    }

    public function test_the_students_of_a_cancelled_batch_move_and_come_back(): void
    {
        [$first, $second, $small] = [$this->open(10), $this->open(10), $this->open(1)];
        [$rahim, $karim] = [$this->student($first), $this->student($first)];

        $this->actingAs($this->admin)->get("/admin/website/closings/create/batch/$first->id")->assertOk()->assertSee($second->name)->assertDontSee($small->name);
        $this->close('batch', $first->id, ['choice' => 'move', 'target' => $second->id, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->close('batch', $first->id, [])->assertSessionHasErrors('choice');
        $this->close('batch', $first->id, ['choice' => 'move', 'target' => $small->id])->assertSessionHasErrors('target');
        $this->close('batch', $first->id, ['choice' => 'move', 'target' => $second->id])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $first->fresh()->state());
        $this->assertSame([$second->id, $second->id], [$this->batchOf($rahim), $this->batchOf($karim)]);
        $this->assertNotContains($first->name, array_column(Batch::forWebsite()[$this->course->id], 'name'));
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'order-batch-cancelled' && $mail->hasTo($rahim->email));
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'teacher-batch-updates' && $mail->hasTo($this->teacher->email));
        $this->close('batch', $first->id, ['choice' => 'wait'])->assertNotFound(); // twice
        $this->get('/admin/website/closings')->assertOk()->assertSee('Not enough students')->assertSee($this->admin->name);

        $small->put($karim->id); // a later decision stays
        $this->reopen('batch');
        $this->assertSame('open', $first->fresh()->state());
        $this->assertSame([$first->id, $small->id], [$this->batchOf($rahim), $this->batchOf($karim)]);
        $this->get('/admin/website/closings?show=past')->assertOk()->assertSee($first->name);
    }

    public function test_the_enrolments_of_a_cancelled_batch_end_and_come_back(): void
    {
        $batch = $this->open(10);
        $student = $this->student($batch);
        $this->close('batch', $batch->id, ['choice' => 'end'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', null], [$this->statusOf($student), $this->batchOf($student)]);
        $this->reopen('batch');
        $this->assertSame(['approved', $batch->id], [$this->statusOf($student), $this->batchOf($student)]);

        $this->close('batch', $batch->id, ['choice' => 'wait']);
        $this->assertSame(['approved', null], [$this->statusOf($student), $this->batchOf($student)]);
    }

    public function test_a_cancelled_course_is_not_on_the_website(): void
    {
        [$full, $empty] = [$this->open(10), $this->open(10)];
        $student = $this->student($full);
        $this->close('course', $this->course->id, ['choice' => 'keep'])->assertSessionHasNoErrors();
        $this->assertFalse(SiteContent::publicCourses()->whereKey($this->course->id)->exists());
        $this->assertSame(['closed', 'cancelled', 'approved'], [$full->fresh()->state(), $empty->fresh()->state(), $this->statusOf($student)]);

        // Only "Open again" brings it back
        $this->actingAs($this->admin)->from('/admin/courses')->put("/admin/courses/{$this->course->id}", []);
        try {
            $this->course->fresh()->update(['status' => 'published']);
            $this->fail('The course came back');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->reopen('course');
        $this->assertTrue(SiteContent::publicCourses()->whereKey($this->course->id)->exists());
        $this->assertSame(['open', 'open'], [$full->fresh()->state(), $empty->fresh()->state()]);

        $this->close('course', $this->course->id, ['choice' => 'end']);
        $this->assertSame(['cancelled', 'cancelled'], [$full->fresh()->state(), $this->statusOf($student)]);
        $this->reopen('course');
        $this->assertSame(['open', 'approved', $full->id], [$full->fresh()->state(), $this->statusOf($student), $this->batchOf($student)]);
    }

    public function test_a_student_is_out_of_one_course(): void
    {
        $batch = $this->open(10);
        $student = $this->student($batch);
        DB::table('site_accounts')->insert(['website_id' => self::ACCOUNT, 'user_id' => $student->id]);
        $id = Enrollment::where('user_id', $student->id)->value('id');
        $this->actingAs($this->admin)->get("/admin/website/batches/students?batch=$batch->id")->assertOk();
        $this->get('/admin/website/batches/students')->assertSee("closings/create/enrolment/$id", false)->assertSee("closings/create/student/$student->id", false);

        $this->status = 503;
        $this->close('enrolment', $id);
        $this->assertSame(['approved', $batch->id, 0], [$this->statusOf($student), $this->batchOf($student), Closing::count()]);

        $this->status = 200;
        $this->close('enrolment', $id);
        $this->assertSame(['cancelled', null], [$this->statusOf($student), $this->batchOf($student)]);
        $this->assertSame(['/users/'.self::ACCOUNT.'/courses/'.$this->course->id, false], [end($this->asked)[0], end($this->asked)[1]['isOpen']]);
        $this->reopen('enrolment');
        $this->assertSame(['approved', $batch->id], [$this->statusOf($student), $this->batchOf($student)]);

        // Approved in "Enrollments" of EduEx: then it is not closed any more
        $this->close('enrolment', $id);
        Enrollment::find($id)->update(['status' => 'approved']);
        $this->assertFalse(Closing::isClosed('enrolment', $id));
    }

    public function test_a_closed_student_can_not_come_in(): void
    {
        $student = $this->student($this->open(10));
        $roll = Roll::of($student->id);
        DB::table('site_accounts')->insert(['website_id' => self::ACCOUNT, 'user_id' => $student->id]);
        $token = $student->createToken('app')->plainTextToken;

        $this->status = 503;
        $this->close('student', $student->id);
        $this->assertFalse(Closing::isClosedUser($student));

        $this->status = 200;
        $this->close('student', $student->id);
        $this->assertSame(['/users/'.self::ACCOUNT.'/account', ['isClosed' => true]], end($this->asked));
        $this->assertSame([$roll, 'approved', 0], [Roll::of($student->id), $this->statusOf($student), DB::table('personal_access_tokens')->count()]);
        $this->actingAs($student)->get('/student/dashboard')->assertRedirect(config('website.url').'/sign-in');
        $this->assertGuest('web');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $again = $student->createToken('app')->plainTextToken;
        $this->withToken($again)->getJson('/api/user')->assertForbidden();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web'); // the request before left another one
        $this->withHeader('X-Dashboard-Key', config('website.key'))->postJson('/api/site/sign-in', ['email' => $student->email, 'password' => 'password'])->assertJson(['status' => 'closed']);
        $this->flushHeaders();

        $this->actingAs($this->admin)->withSession(['impersonating_admin_id' => $this->admin->id])->get('/admin/website/closings')->assertOk();
        $this->actingAs($student)->withSession(['impersonating_admin_id' => $this->admin->id])->get('/student/dashboard')->assertOk(); // "Login as"
        $this->flushSession();
        $this->reopen('student');
        $this->assertSame(['isClosed' => false], end($this->asked)[1]);
        $this->actingAs($student)->get('/student/dashboard')->assertOk();
    }

    public function test_nobody_new_comes_to_a_closed_teacher(): void
    {
        $batch = $this->open(10);
        $student = $this->student($batch);
        $this->actingAs($this->admin)->get('/admin/website/overview')->assertSee("closings/create/teacher/{$this->teacher->id}", false)->assertSee("closings/create/course/{$this->course->id}", false);
        $this->close('teacher', $this->teacher->id);
        $this->assertFalse(SiteContent::publicCourses()->whereKey($this->course->id)->exists());
        $this->assertFalse(Batch::admits($this->course));
        $this->assertSame(['closed', 'approved'], [$batch->fresh()->state(), $this->statusOf($student)]);
        $this->actingAs($this->teacher)->get('/instructor/dashboard')->assertRedirect(config('website.url').'/sign-in');

        $this->reopen('teacher');
        $this->assertTrue(Batch::admits($this->course));
        $this->assertSame('open', $batch->fresh()->state());
    }

    public function test_only_students_and_teachers_and_only_the_admin(): void
    {
        $student = $this->student($this->open(10));
        foreach (['student', 'teacher'] as $kind) {
            $this->actingAs($this->admin)->get("/admin/website/closings/create/$kind/{$this->admin->id}")->assertNotFound();
        }
        $this->get('/admin/website/closings?find='.urlencode(Roll::of($student->id)))->assertOk()->assertSee($student->email);
        $this->get('/admin/website/closings?find='.urlencode($this->admin->email))->assertSee('data-people', false)->assertDontSee('closings/create/', false);
        $this->actingAs($this->teacher)->post("/admin/website/closings/student/$student->id", ['reason' => 'x']);
        $this->assertSame(0, Closing::count());
    }

    private function close(string $kind, int $id, array $form = [])
    {
        $response = $this->actingAs($this->admin)->post("/admin/website/closings/$kind/$id", $form + ['reason' => 'Not enough students']);
        $this->app->terminate(); // the emails

        return $response;
    }

    private function reopen(string $kind): void
    {
        $closing = Closing::where('kind', $kind)->whereNotNull('active_key')->sole();
        $this->actingAs($this->admin)->put("/admin/website/closings/$closing->id/reopen")->assertRedirect();
        $this->assertSame([null, $this->admin->name], [$closing->fresh()->active_key, $closing->fresh()->reopened_by]);
    }

    private function open(int $seats): Batch
    {
        Batch::ensure($this->course->id);

        return Batch::add($this->course->id, ['mode' => 'online', 'status' => 'open', 'days' => [6], 'starts_on' => '2027-01-16', 'ends_on' => '2027-02-15', 'seats' => $seats])->fresh();
    }

    private function student(Batch $batch): User
    {
        $student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $this->course->id, 'status' => 'approved', 'enrolled_at' => now()]);
        $batch->put($student->id);

        return $student;
    }

    private function batchOf(User $student): ?int
    {
        return DB::table('site_batch_students')->where('user_id', $student->id)->value('batch_id');
    }

    private function statusOf(User $student): string
    {
        return Enrollment::where('user_id', $student->id)->value('status');
    }
}
