<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Mail\PhpMailerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested_via_phpmailer(): void
    {
        $user = User::factory()->create();

        $mailerMock = $this->mock(PhpMailerService::class);
        $mailerMock->shouldReceive('sendPasswordReset')
            ->once()
            ->withArgs(function ($email, $name, $resetUrl) use ($user) {
                return $email === $user->email && ! empty($resetUrl) && str_contains($resetUrl, '/reset-password/');
            })
            ->andReturn(true);

        $response = $this->post('/forgot-password', ['email' => $user->email]);

        $response->assertSessionHas('status', __(Password::RESET_LINK_SENT));
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->get('/reset-password/'.$token.'?email='.urlencode($user->email));

        $response->assertStatus(200);
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
    }
}
