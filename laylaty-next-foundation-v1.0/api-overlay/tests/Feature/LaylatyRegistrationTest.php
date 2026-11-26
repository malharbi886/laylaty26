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
        $result = $this->postJson('/auth/register', [
            'name'=>'عميل تجربة','email'=>'sample@example.com','password'=>'SecurePassword123',
            'password_confirmation'=>'SecurePassword123',
        ])->assertCreated();
        $this->assertAuthenticated();
        $user = User::where('email', 'sample@example.com')->firstOrFail();
        // InnoDB sequences do not roll back between transaction-based tests.
        $expected = 'LY-'.str_pad((string) $user->id, 9, '0', STR_PAD_LEFT);
        $result->assertJsonPath('user.membership_number', $expected);
        $this->assertSame($expected, $user->membership_number);
    }

    public function test_short_password_is_rejected(): void
    {
        $this->postJson('/auth/register', [
            'name'=>'عميل تجربة', 'email'=>'sample@example.com',
            'password'=>'12345678','password_confirmation'=>'12345678',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
