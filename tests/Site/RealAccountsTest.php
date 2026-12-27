<?php

namespace Tests\Site;

use App\Models\User;
use App\Site\RealAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Mhquickdev\LicenseClient\Http\Middleware\LicenseCheckMiddleware;
use Tests\TestCase;

/* Nobody comes in with a made up address, also not through the doors the website does not show */
class RealAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dashboard_test', config('database.connections.mysql.database'));
        $this->withoutMiddleware(LicenseCheckMiddleware::class);
        Mail::fake();
        Notification::fake();
    }

    public function test_the_rules(): void
    {
        foreach (['rahim.uddin@gmail.com', 'Rahim2026@Gmail.com', 'info@projuktirpathshalabd.com', 'rahim@yahoo.com', 'a.b+c@mail.my-company.com.bd'] as $good) {
            $this->assertTrue(RealAccounts::isRealEmail($good), $good);
        }
        foreach (['info@company', '@company.com', 'info@company..com', 'in fo@company.com', 'info@-company.com', "info@company.com\nx", 'short@gmail.com', 'rahim..uddin@gmail.com', 'rahimuddin+1@gmail.com', "rahimuddin@gmail.com\nx", null, ['a']] as $wrong) {
            $this->assertFalse(RealAccounts::isRealEmail($wrong));
        }
        $this->assertTrue(RealAccounts::isRealPhone('+880 1733-662435'));
        foreach (['01711111111', '01712345678', '01987654321', '01233662435', '123', null] as $wrong) {
            $this->assertFalse(RealAccounts::isRealPhone($wrong));
        }
    }

    public function test_every_door_to_sign_up(): void
    {
        $form = [
            'name' => 'Rahim', 'first_name' => 'Rahim', 'last_name' => 'Uddin', 'email' => 'rahim@company',
            'password' => 'local-password', 'password_confirmation' => 'local-password', 'terms' => '1', 'phone' => '01733662435',
        ];
        foreach (['/register', '/become-instructor', '/api/auth/register', '/api/instructor/auth/register'] as $door) {
            $this->postJson($door, $form)->assertUnprocessable()->assertJsonValidationErrors('email');
            $this->postJson($door, ['email' => 'rahim.uddin@gmail.com', 'phone' => '01711111111'] + $form)
                ->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        $this->assertFalse(User::where('email', 'rahim@company')->exists());
        $this->postJson('/api/auth/register', ['email' => 'info@company.com'] + $form)->assertSuccessful();
    }

    public function test_every_door_to_sign_in(): void
    {
        foreach (['student' => '/api/auth/login', 'instructor' => '/api/instructor/auth/login'] as $role => $door) {
            $user = User::where('role', $role)->first();
            $user->forceFill(['password' => bcrypt('local-password'), 'is_approved' => true, 'email_verified_at' => now()])->save();
            foreach (["$role.rahim@gmail.com", "$role@company.com"] as $email) {
                $user->forceFill(['email' => $email])->save();
                $this->postJson($door, ['email' => $email, 'password' => 'local-password'])->assertOk()->assertJsonStructure(['token']);
            }
        }
    }

    public function test_the_staff_keeps_its_own_address(): void
    {
        $admin = User::where('role', 'admin')->first();
        $admin->forceFill(['password' => bcrypt('local-password')])->save();
        $this->post('/login', ['email' => $admin->email, 'password' => 'local-password'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }
}
