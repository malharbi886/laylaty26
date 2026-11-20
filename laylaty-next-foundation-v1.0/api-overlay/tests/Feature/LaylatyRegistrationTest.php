<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaylatyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_assigns_membership_number_and_session(): void
    {
        $this->postJson('/auth/register', [
            'name'=>'عميل تجربة','email'=>'sample@example.com','password'=>'SecurePassword123',
            'password_confirmation'=>'SecurePassword123',
        ])->assertCreated()->assertJsonPath('user.membership_number','LY-000000001');
        $this->assertAuthenticated();
        $this->assertSame('LY-000000001', User::first()->membership_number);
    }

    public function test_short_password_is_rejected(): void
    {
        $this->postJson('/auth/register', [
            'name'=>'عميل تجربة', 'email'=>'sample@example.com',
            'password'=>'12345678','password_confirmation'=>'12345678',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
