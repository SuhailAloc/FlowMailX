<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SenderSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_admin_can_set_a_verified_sender_identity(): void
    {
        $user = User::query()->create([
            'name' => 'Workspace admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        $this->actingAs($user)
            ->patch(route('workspace.settings.sender.update', $workspace), [
                'sender_name' => 'Northstar Updates',
                'sender_email' => 'campaigns@northstar.example',
            ])
            ->assertRedirect();

        $this->assertSame('Northstar Updates', $workspace->fresh()->sender_name);
        $this->assertSame('campaigns@northstar.example', $workspace->fresh()->sender_email);
    }

    public function test_editor_cannot_change_workspace_sender_identity(): void
    {
        $user = User::query()->create([
            'name' => 'Workspace editor',
            'email' => 'editor@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'editor']);

        $this->actingAs($user)
            ->patch(route('workspace.settings.sender.update', $workspace), [
                'sender_name' => 'Attacker',
                'sender_email' => 'attacker@example.test',
            ])
            ->assertForbidden();

        $this->assertNull($workspace->fresh()->sender_email);
    }
}
