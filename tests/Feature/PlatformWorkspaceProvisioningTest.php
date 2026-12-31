<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformWorkspaceProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_provision_an_agency_workspace(): void
    {
        $platformAdmin = User::query()->create([
            'name' => 'Platform owner',
            'email' => 'platform@example.test',
            'password' => 'a-strong-password-here',
            'platform_admin' => true,
            'active' => true,
        ]);
        $homeWorkspace = Workspace::query()->create([
            'name' => 'Operations',
            'slug' => 'operations',
            'status' => 'active',
        ]);
        $homeWorkspace->users()->attach($platformAdmin->id, ['role' => 'admin']);

        $this->actingAs($platformAdmin)
            ->post(route('platform.workspaces.store'), [
                'company' => 'Bright Path Agency',
                'workspace_type' => 'agency',
                'name' => 'Agency Owner',
                'email' => 'agency-owner@example.test',
                'role' => 'admin',
                'password' => 'temporary-passphrase',
            ])
            ->assertRedirect();

        $agency = Workspace::query()->where('name', 'Bright Path Agency')->firstOrFail();
        $this->assertSame('agency', $agency->type);
        $this->assertNull($agency->parent_id);
        $this->assertDatabaseHas('users', [
            'email' => 'agency-owner@example.test',
            'must_change_password' => true,
        ]);
    }
}
