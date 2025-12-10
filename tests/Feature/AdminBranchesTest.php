<?php

namespace Tests\Feature;

use App\Enum\AdminTypesEnum;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminBranchesTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Branch $branch1;

    protected Branch $branch2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'type' => AdminTypesEnum::SUPERADMIN->value,
            'email' => 'superadmin@test.com',
        ]);

        $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'api']);
        $superAdminRole->givePermissionTo([
            'admin-create',
            'admin-update',
            'admin-show',
            'admin-delete',
        ]);
        $this->superAdmin->assignRole($superAdminRole);

        $this->branch1 = Branch::factory()->create(['name_en' => 'Branch 1', 'name_ar' => 'فرع 1']);
        $this->branch2 = Branch::factory()->create(['name_en' => 'Branch 2', 'name_ar' => 'فرع 2']);
    }

    public function test_super_admin_can_create_branch_admin_with_branches(): void
    {
        Sanctum::actingAs($this->superAdmin);

        $response = $this->postJson('/api/v1/dashboard/admins', [
            'name' => 'Branch Admin',
            'email' => 'branchadmin@test.com',
            'username' => 'branchadmin',
            'type' => AdminTypesEnum::BranchADMIN->value,
            'branches' => [$this->branch1->id, $this->branch2->id],
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('users', [
            'email' => 'branchadmin@test.com',
            'type' => AdminTypesEnum::BranchADMIN->value,
        ]);
        $this->assertDatabaseHas('branch_user', [
            'user_id' => User::where('email', 'branchadmin@test.com')->first()->id,
            'branch_id' => $this->branch1->id,
        ]);
        $this->assertDatabaseHas('branch_user', [
            'user_id' => User::where('email', 'branchadmin@test.com')->first()->id,
            'branch_id' => $this->branch2->id,
        ]);
    }

    public function test_super_admin_can_create_super_admin_without_branches(): void
    {
        Sanctum::actingAs($this->superAdmin);

        $response = $this->postJson('/api/v1/dashboard/admins', [
            'name' => 'Another Super Admin',
            'email' => 'superadmin2@test.com',
            'username' => 'superadmin2',
            'type' => AdminTypesEnum::SUPERADMIN->value,
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('users', [
            'email' => 'superadmin2@test.com',
            'type' => AdminTypesEnum::SUPERADMIN->value,
        ]);
    }

    public function test_branch_admin_creation_fails_without_branches(): void
    {
        Sanctum::actingAs($this->superAdmin);

        $response = $this->postJson('/api/v1/dashboard/admins', [
            'name' => 'Branch Admin',
            'email' => 'branchadmin3@test.com',
            'username' => 'branchadmin3',
            'type' => AdminTypesEnum::BranchADMIN->value,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['branches']);
    }

    public function test_branch_admin_can_update_branches(): void
    {
        Sanctum::actingAs($this->superAdmin);

        $branchAdmin = User::factory()->create([
            'type' => AdminTypesEnum::BranchADMIN->value,
            'email' => 'branchadmin4@test.com',
        ]);
        $branchAdmin->adminBranches()->attach($this->branch1->id, [
            'assigned_by' => $this->superAdmin->id,
            'assigned_at' => now(),
        ]);

        $response = $this->postJson("/api/v1/dashboard/admins/{$branchAdmin->id}", [
            'name' => $branchAdmin->name,
            'branches' => [$this->branch2->id],
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $branchAdmin->id,
            'branch_id' => $this->branch1->id,
        ]);
        $this->assertDatabaseHas('branch_user', [
            'user_id' => $branchAdmin->id,
            'branch_id' => $this->branch2->id,
        ]);
    }

    public function test_branch_admin_can_select_current_branch(): void
    {
        $branchAdmin = User::factory()->create([
            'type' => AdminTypesEnum::BranchADMIN->value,
            'email' => 'branchadmin5@test.com',
        ]);
        $branchAdmin->adminBranches()->attach([$this->branch1->id, $this->branch2->id], [
            'assigned_by' => $this->superAdmin->id,
            'assigned_at' => now(),
        ]);

        Sanctum::actingAs($branchAdmin);

        $response = $this->postJson('/api/v1/dashboard/admins/select-branch', [
            'branch_id' => $this->branch1->id,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'id' => $branchAdmin->id,
            'current_branch_id' => $this->branch1->id,
        ]);
    }

    public function test_branch_admin_cannot_select_unassociated_branch(): void
    {
        $branchAdmin = User::factory()->create([
            'type' => AdminTypesEnum::BranchADMIN->value,
            'email' => 'branchadmin6@test.com',
        ]);
        $branchAdmin->adminBranches()->attach($this->branch1->id, [
            'assigned_by' => $this->superAdmin->id,
            'assigned_at' => now(),
        ]);

        Sanctum::actingAs($branchAdmin);

        $response = $this->postJson('/api/v1/dashboard/admins/select-branch', [
            'branch_id' => $this->branch2->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['branch_id']);
    }

    public function test_super_admin_cannot_select_branch(): void
    {
        Sanctum::actingAs($this->superAdmin);

        $response = $this->postJson('/api/v1/dashboard/admins/select-branch', [
            'branch_id' => $this->branch1->id,
        ]);

        $response->assertStatus(403);
    }
}
