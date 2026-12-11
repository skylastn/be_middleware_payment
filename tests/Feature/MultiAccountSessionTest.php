<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\AdminOtpMail;
use App\Model\Entity\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MultiAccountSessionTest extends TestCase
{
    private function login(string $email): string
    {
        $this->postJson('/api/login/request-otp', ['email' => $email])->assertOk();

        $code = Mail::sent(AdminOtpMail::class)->last()->code;

        return $this->postJson('/api/login/verify-otp', ['email' => $email, 'code' => $code])
            ->assertOk()
            ->json('token');
    }

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Multi Account',
            'email' => 'multi-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);
    }

    public function test_signing_in_a_second_account_keeps_the_first_token_alive(): void
    {
        Mail::fake();

        $first = $this->makeUser();
        $second = $this->makeUser();

        $firstToken = $this->login($first->email);
        $secondToken = $this->login($second->email);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$firstToken)
            ->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('user.email', $first->email);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$secondToken)
            ->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('user.email', $second->email);

        $first->tokens()->delete();
        $second->tokens()->delete();
        $first->forceDelete();
        $second->forceDelete();
    }

    public function test_signing_in_the_same_account_again_revokes_the_previous_token(): void
    {
        Mail::fake();

        $user = $this->makeUser();

        $oldToken = $this->login($user->email);
        $newToken = $this->login($user->email);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$oldToken)
            ->getJson('/api/admin/me')
            ->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$newToken)
            ->getJson('/api/admin/me')
            ->assertOk();

        $user->tokens()->delete();
        $user->forceDelete();
    }
}
