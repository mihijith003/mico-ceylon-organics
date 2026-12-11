<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');
    }

    public function test_user_can_update_name_and_password_via_account_modal(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        // Update name only
        $this->actingAs($user)->postJson(route('account.update'), ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('name', 'New Name')
            ->assertJsonPath('initials', 'NE');
        $this->assertSame('New Name', $user->fresh()->name);

        // Wrong current password rejected
        $this->actingAs($user)->postJson(route('account.update'), [
            'name'                  => 'New Name',
            'current_password'      => 'wrong',
            'password'              => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertStatus(422);

        // Valid current password updates password
        $this->actingAs($user)->postJson(route('account.update'), [
            'name'                  => 'New Name',
            'current_password'      => 'password',
            'password'              => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertOk();
        $this->assertTrue(Hash::check('new-password123', $user->fresh()->password));
    }
}
