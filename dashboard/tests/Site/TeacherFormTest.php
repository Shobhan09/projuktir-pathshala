<?php

namespace Tests\Site;

use App\Models\User;
use App\Site\SiteMail;
use App\Site\TeacherForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Mhquickdev\LicenseClient\Http\Middleware\LicenseCheckMiddleware;
use Tests\TestCase;

/* A new teacher: the locked dashboard, the form, and the review of the admin */
class TeacherFormTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $teacher;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dashboard_test', config('database.connections.mysql.database'));
        $this->withoutMiddleware(LicenseCheckMiddleware::class);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        Notification::fake();
        Mail::fake();
        Storage::fake('local');
        config(['website.office_email' => 'office@company.com']);
        $this->admin = User::where('email', 'admin@eduex.com')->first();
        $this->teacher = User::create(['name' => 'Rahim', 'email' => 'rahim@company.com', 'phone' => '01711223344', 'password' => 'secret-1', 'role' => 'instructor', 'is_approved' => false]);
        $this->teacher->markEmailAsVerified();
    }

    public function test_everything_is_locked_before_the_approval(): void
    {
        $this->get('/instructor/application')->assertRedirect(); // not signed in
        $this->actingAs($this->teacher);
        foreach (['dashboard', 'pending', 'courses', 'courses/create', 'batches', 'settings', 'messages', 'earnings', 'support-tickets'] as $page) {
            $this->get("/instructor/$page")->assertRedirect(route('instructor.application'));
        }
        $this->post('/instructor/bundles', [])->assertRedirect(route('instructor.application'));
        $this->getJson('/instructor/courses')->assertForbidden();
        $this->get('/instructor/application')->assertOk()->assertSee('Your account is under review')
            ->assertSee('NID (front side)')->assertSee('instructorSidebar');

        $token = $this->teacher->createToken('app')->plainTextToken;
        app('auth')->forgetGuards();
        $api = $this->withToken($token);
        $api->getJson('/api/instructor/courses')->assertForbidden()->assertJson(['is_approved' => false]);
        $api->postJson('/api/instructor/settings/profile', [])->assertForbidden();
        $api->getJson('/api/instructor/user')->assertOk();
        $this->teacher->update(['is_approved' => true]);
        app('auth')->forgetGuards();
        $api->getJson('/api/instructor/courses')->assertOk();
    }

    public function test_the_teacher_sends_the_form_and_the_admin_reviews_it(): void
    {
        $this->actingAs($this->teacher)->send(['nid' => '123', 'full_name' => ''])->assertSessionHasErrors(['nid', 'full_name']);
        $this->send(['files' => [0 => $this->picture()]])->assertSessionHasErrors(['files.1', 'files.2']);
        // A real file: the type of a fake one comes from its name
        $wrong = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($wrong, '<?php echo 1;');
        $this->send(['files' => [$this->picture(), $this->picture(), new UploadedFile($wrong, 'cv.pdf', 'application/pdf', null, true)]])->assertSessionHasErrors('files.2');
        unlink($wrong);
        $this->send(['files' => [$this->picture(), $this->picture(), UploadedFile::fake()->image('big.png')->size(6000)]])->assertSessionHasErrors('files.2');
        $this->assertSame(0, TeacherForm::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->send(['nid' => '১২৩ ৪৫৬-7890'])->assertSessionHasNoErrors()->assertRedirect(route('instructor.application'));
        $form = TeacherForm::sole();
        $this->assertSame('1234567890', $form->nid);
        $this->assertStringNotContainsString('1234567890', DB::table('site_teacher_forms')->value('nid')); // encrypted
        $this->assertCount(3, Storage::disk('local')->allFiles(TeacherForm::FOLDER));
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'office-teacher-form' && $mail->hasTo('office@company.com')
            && str_contains($mail->render(), "/admin/instructors/{$this->teacher->id}") && ! str_contains($mail->render(), '1234567890'));
        $this->get('/instructor/application')->assertOk()->assertSee('You sent this on')->assertDontSee('1234567890')->assertDontSee('Send for review');
        $this->send(['nid' => '9999999999'])->assertRedirect(); // sent already
        $this->assertSame('1234567890', $form->fresh()->nid);

        // The files are only for the staff
        $file = "/admin/instructor-form/$form->id/files/0";
        $this->get($file)->assertForbidden();
        $this->actingAs(User::where('role', 'student')->first())->get($file)->assertForbidden();
        $this->get('/instructor/application')->assertForbidden();
        $this->actingAs($this->admin)->get($file)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/png');
        $this->get("/admin/instructor-form/$form->id/files/9")->assertNotFound();
        $this->get('/admin/instructors/pending')->assertOk()->assertSee('Form sent')->assertSee('Application Form');
        $this->get("/admin/instructors/{$this->teacher->id}")->assertOk()->assertSee('1234567890')->assertSee('NID (back side)')->assertSee($file);

        // No: the teacher hears why, repairs it and sends it again
        $this->post("/admin/instructors/{$this->teacher->id}/reject", ['reason' => 'The picture is not clear']);
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'teacher-rejected' && $mail->hasTo('rahim@company.com') && str_contains($mail->render(), 'The picture is not clear'));
        $this->actingAs($this->teacher->fresh())->get('/instructor/application')->assertSee('The picture is not clear')->assertSee('Send for review');
        $old = array_column($form->files, 'path');
        $this->send()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);
        $this->assertCount(3, Storage::disk('local')->allFiles());
        $this->assertNull($this->teacher->fresh()->rejection_reason);

        // Yes
        $this->actingAs($this->admin)->post("/admin/instructors/{$this->teacher->id}/approve");
        Mail::assertSent(SiteMail::class, fn ($mail) => $mail->kind === 'teacher-approved');
        $this->actingAs($this->teacher->fresh())->get('/instructor/application')->assertRedirect(route('instructor.dashboard'));
        $this->get('/instructor/dashboard')->assertOk();

        $this->teacher->fresh()->delete();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_admin_chooses_what_the_form_asks_for(): void
    {
        $this->actingAs($this->teacher)->get('/admin/instructor-form')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/instructor-form')->assertOk()->assertSee('Required documents');
        $save = fn (array $form) => $this->put('/admin/instructor-form', $form);
        $save(['isOn' => 1, 'documents' => implode("\n", range(1, 7))])->assertSessionHasErrors('documents');
        $save(['isOn' => 1, 'documents' => " Certificate \r\n\r\nCertificate\r\nPassport"])->assertSessionHasNoErrors();
        $this->assertSame(['isOn' => true, 'documents' => ['Certificate', 'Passport']], TeacherForm::settings());
        $this->actingAs($this->teacher)->get('/instructor/application')->assertSee('Certificate')->assertDontSee('NID (front side)');

        $this->actingAs($this->admin);
        $save(['documents' => ''])->assertSessionHasNoErrors();
        $this->get('/admin/instructors/pending')->assertSee('Email confirmed')->assertDontSee('Form not sent yet');
        $this->actingAs($this->teacher)->get('/instructor/application')->assertSee('under review')->assertDontSee('Send for review');
        $this->send()->assertRedirect();
        $this->assertSame(0, TeacherForm::count());
    }

    public function test_the_admin_sees_who_has_not_confirmed_the_email(): void
    {
        $this->teacher->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->admin)->get('/admin/instructors/pending')->assertSee('Email not confirmed');
        $this->get("/admin/instructors/{$this->teacher->id}")->assertSee('has not opened the link');
    }

    public function test_the_address_can_change_until_it_is_confirmed(): void
    {
        $ask = fn (array $more) => $this->withHeader('X-Dashboard-Key', config('website.key'))->postJson('/api/site/accounts/abcdefabcdefabcdefabcdef', $more + [
            'isNew' => false, 'role' => 'teacher', 'name' => 'New', 'email' => 'wrong@company.com', 'phone' => '01733445566', 'subject' => 'Design', 'experience' => '1',
        ]);
        $ask(['isNew' => true, 'isVerified' => false])->assertOk()->assertJson(['address' => null]);
        $user = User::where('email', 'wrong@company.com')->sole();
        $this->assertFalse($user->hasVerifiedEmail());
        $ask(['isVerified' => false, 'email' => 'student@eduex.com'])->assertConflict();
        $ask(['isVerified' => false, 'email' => 'right@company.com'])->assertOk();
        $address = $ask(['isVerified' => true, 'email' => 'right@company.com'])->assertJson(['status' => 'pending'])->json('address');
        $this->assertSame('right@company.com', $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $ask(['email' => 'other@company.com'])->assertOk();
        $this->assertSame('right@company.com', $user->fresh()->email); // stays
        $this->followingRedirects()->get($address)->assertOk()->assertSee('Your account is under review');
    }

    private function send(array $more = [])
    {
        return $this->from('/instructor/application')->post('/instructor/application', $more + [
            'full_name' => 'Abdur Rahim', 'nid' => '1234567890', 'files' => [$this->picture(), $this->picture(), $this->picture()],
        ]);
    }

    private function picture(): UploadedFile
    {
        return UploadedFile::fake()->image('nid.png');
    }
}
