<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_normal_password_change_requires_the_current_password(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->get(route('password.edit'))
            ->assertOk()
            ->assertSee('name="current_password"', false);

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'incorrect-current-password',
                'password' => 'a-new-strong-passphrase',
                'password_confirmation' => 'a-new-strong-passphrase',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('a-strong-password-here', $user->fresh()->password));
    }

    public function test_valid_password_change_updates_the_password(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'a-strong-password-here',
                'password' => 'a-new-strong-passphrase',
                'password_confirmation' => 'a-new-strong-passphrase',
            ])
            ->assertRedirect(route('workspace.dashboard', $user->workspaces()->first()));

        $user->refresh();
        $this->assertTrue(Hash::check('a-new-strong-passphrase', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_forced_password_change_does_not_require_the_temporary_password_again(): void
    {
        $user = $this->createUser(mustChangePassword: true);

        $this->actingAs($user)
            ->get(route('password.edit'))
            ->assertOk()
            ->assertDontSee('name="current_password"', false);

        $this->actingAs($user)
            ->put(route('password.update'), [
                'password' => 'a-new-strong-passphrase',
                'password_confirmation' => 'a-new-strong-passphrase',
            ])
            ->assertRedirect(route('workspace.dashboard', $user->workspaces()->first()));

        $this->assertFalse($user->fresh()->must_change_password);
    }

    private function createUser(bool $mustChangePassword = false): User
    {
        $user = User::query()->create([
            'name' => 'Workspace admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
            'must_change_password' => $mustChangePassword,
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        return $user;
    }
}
