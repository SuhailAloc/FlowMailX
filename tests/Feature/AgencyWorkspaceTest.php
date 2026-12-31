<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgencyWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_agency_admin_can_create_and_open_a_separate_client_workspace(): void
    {
        [$agency, $agencyAdmin] = $this->makeAgency();

        $this->actingAs($agencyAdmin)
            ->post(route('workspace.clients.store', $agency), [
                'company' => 'Northstar Retail',
                'name' => 'Northstar Admin',
                'email' => 'northstar-admin@example.test',
                'password' => 'temporary-passphrase',
            ])
            ->assertRedirect();

        $client = Workspace::query()->where('parent_id', $agency->id)->firstOrFail();
        $clientAdmin = User::query()->where('email', 'northstar-admin@example.test')->firstOrFail();
        $this->assertSame('company', $client->type);
        $this->assertSame('Northstar Retail', $client->name);
        $this->assertTrue($clientAdmin->must_change_password);
        $this->assertSame('admin', $clientAdmin->workspaces()->whereKey($client->id)->firstOrFail()->pivot->role);

        $this->get(route('workspace.clients', $agency))->assertOk()->assertSee('Northstar Retail');
        $this->get(route('workspace.dashboard', $client))->assertOk();
    }

    public function test_only_agency_administrators_can_open_their_child_workspaces(): void
    {
        [$agency, $agencyAdmin] = $this->makeAgency();
        $client = Workspace::query()->create([
            'name' => 'Client',
            'slug' => 'client-workspace',
            'status' => 'active',
            'type' => 'company',
            'parent_id' => $agency->id,
        ]);
        $viewer = User::query()->create([
            'name' => 'Agency viewer',
            'email' => 'agency-viewer@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $agency->users()->attach($viewer->id, ['role' => 'viewer']);

        $this->actingAs($agencyAdmin)->get(route('workspace.dashboard', $client))->assertOk();
        $this->actingAs($viewer)->get(route('workspace.dashboard', $client))->assertForbidden();
    }

    public function test_regular_company_cannot_create_client_workspaces(): void
    {
        $workspace = Workspace::query()->create([
            'name' => 'Company',
            'slug' => 'regular-company',
            'status' => 'active',
            'type' => 'company',
        ]);
        $admin = User::query()->create([
            'name' => 'Company admin',
            'email' => 'company-admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace->users()->attach($admin->id, ['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('workspace.clients.store', $workspace), [
                'company' => 'Not allowed',
                'name' => 'Client Admin',
                'email' => 'client@example.test',
                'password' => 'temporary-passphrase',
            ])
            ->assertNotFound();
    }

    private function makeAgency(): array
    {
        $admin = User::query()->create([
            'name' => 'Agency admin',
            'email' => 'agency-admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $agency = Workspace::query()->create([
            'name' => 'Studio North',
            'slug' => 'studio-north',
            'status' => 'active',
            'type' => 'agency',
        ]);
        $agency->users()->attach($admin->id, ['role' => 'admin']);

        return [$agency, $admin];
    }
}
