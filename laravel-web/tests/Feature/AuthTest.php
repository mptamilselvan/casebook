<?php

namespace Tests\Feature;

use App\Mail\VerifyOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_see_the_email_login_screen(): void
    {
        $this->get('/')
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in with email and password')
            ->assertSee('Email')
            ->assertSee('Password')
            ->assertSee('Create user');
    }

    public function test_verified_user_signs_in_with_email_and_password(): void
    {
        $user = User::factory()->create([
            'email' => 'meera@advocate.test',
            'password' => 'password',
        ]);

        $this->post(route('login.store'), [
            'email' => 'Meera@Advocate.test',
            'password' => 'password',
        ])->assertRedirect(route('cases.index'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('cases.index'))
            ->assertRedirect(route('mode.create'));
        $this->post(route('mode.store'), ['mode' => 'personal'])
            ->assertRedirect(route('cases.index'));
        $this->get(route('cases.index'))
            ->assertOk()
            ->assertSee('Case Book')
            ->assertSee('New Case');
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'meera@advocate.test',
            'password' => 'password',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'meera@advocate.test',
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_create_user_sends_otp_and_verifies_on_the_page(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'email' => 'new.advocate@firm.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect(route('login', [
            'otp' => 1,
            'email' => 'new.advocate@firm.test',
        ]));

        $user = User::query()->where('email', 'new.advocate@firm.test')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at);
        $this->assertGuest();

        $otp = null;
        Mail::assertSent(VerifyOtp::class, function (VerifyOtp $mail) use ($user, &$otp) {
            $otp = $mail->otp;

            return $mail->hasTo($user->email) && strlen($mail->otp) === 6;
        });

        $this->post(route('login.verifyOtp'), [
            'email' => 'new.advocate@firm.test',
            'otp' => $otp,
        ])->assertRedirect(route('cases.index'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->email_otp);
    }

    public function test_email_without_a_dot_after_the_at_sign_is_not_sent(): void
    {
        Mail::fake();

        $this->from(route('login', ['register' => 1]))
            ->post(route('register.store'), [
                'email' => 'advocate@nodot',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ])
            ->assertRedirect(route('login', ['register' => 1]))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 0);
        Mail::assertNothingSent();
    }

    public function test_register_requires_matching_password_confirmation(): void
    {
        Mail::fake();

        $this->from(route('login', ['register' => 1]))
            ->post(route('register.store'), [
                'email' => 'new.advocate@firm.test',
                'password' => 'secret123',
                'password_confirmation' => 'different1',
            ])
            ->assertRedirect(route('login', ['register' => 1]))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseCount('users', 0);
        Mail::assertNothingSent();
    }

    public function test_existing_verified_email_cannot_register_again(): void
    {
        Mail::fake();
        User::factory()->create([
            'email' => 'taken@firm.test',
            'password' => 'password',
        ]);

        $this->post(route('register.store'), [
            'email' => 'taken@firm.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect(route('login', ['register' => 1]))
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }
}
