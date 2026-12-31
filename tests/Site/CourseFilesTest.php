<?php

namespace Tests\Site;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mhquickdev\LicenseClient\Http\Middleware\LicenseCheckMiddleware;
use Tests\TestCase;

/* The course form knows how big a file can be, and a course without lessons or pictures can be saved */
class CourseFilesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dashboard_test', config('database.connections.mysql.database'));
        $this->withoutMiddleware(LicenseCheckMiddleware::class);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        Notification::fake();
        $this->teacher = User::where('role', 'instructor')->where('is_approved', true)->firstOrFail();
    }

    private function course(): Course
    {
        return Course::create(['instructor_id' => $this->teacher->id, 'title' => 'Draft', 'visibility' => 'public', 'pricing_model' => 'free', 'status' => 'draft']);
    }

    public function test_the_form_has_the_size_check_once(): void
    {
        $course = $this->course();
        $admin = User::where('email', 'admin@eduex.com')->first();
        $pages = [
            [$this->teacher, '/instructor/courses/create'], [$this->teacher, "/instructor/courses/{$course->id}/edit"],
            [$admin, '/admin/website/courses/create'], [$admin, "/admin/website/courses/{$course->id}/edit"],
        ];
        foreach ($pages as [$user, $page]) {
            $html = $this->actingAs($user)->get($page)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'site/course-files.js'), $page);
            $this->assertMatchesRegularExpression('~data-video="[1-9]\d*" data-all="[1-9]\d*"~', $html, $page);
            $this->assertGreaterThan(strpos($html, 'course-builder.js'), strpos($html, 'course-files.js'), $page);
        }
        $this->actingAs($this->teacher)->get('/instructor/courses')->assertOk()->assertDontSee('course-files.js');
    }

    public function test_a_draft_without_lessons_is_saved(): void
    {
        $course = $this->course();
        $this->actingAs($this->teacher)->putJson("/instructor/courses/{$course->id}", [
            'title' => 'Computer Training', 'visibility' => 'public', 'pricing_model' => 'paid', 'regular_price' => 2500, 'status' => 'published',
            'topics' => [['title' => 'New Topic', 'description' => '', 'order' => 0]],
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertSame(['Computer Training', 'pending'], [$course->fresh()->title, $course->fresh()->status]);
    }
}
