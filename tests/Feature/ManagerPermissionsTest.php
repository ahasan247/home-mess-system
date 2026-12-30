<?php

namespace Tests\Feature;

use App\Helpers\MessHelper;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ManagerPermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Isolated disposable schema; never run against the application's MySQL data.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username');
            $table->string('role');
            $table->string('status');
            $table->string('settlement_status')->default('not_required');
        });

        Schema::create('mess_manager', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('manager_user_id')->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action');
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->text('old_data')->nullable();
            $table->text('new_data')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at');
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Owner', 'username' => 'owner', 'role' => 'admin', 'status' => 'active'],
            ['id' => 2, 'name' => 'First member', 'username' => 'first', 'role' => 'member', 'status' => 'active'],
            ['id' => 3, 'name' => 'Second member', 'username' => 'second', 'role' => 'member', 'status' => 'active'],
            ['id' => 4, 'name' => 'Inactive member', 'username' => 'inactive', 'role' => 'member', 'status' => 'inactive'],
        ]);

        DB::table('mess_manager')->insert(['id' => 1, 'manager_user_id' => 2, 'assigned_by' => 2]);
    }

    public function test_active_member_can_replace_manager_without_changing_admin_role(): void
    {
        $this->withSession(['mess_user_id' => 3])
            ->post(route('manager.claim'))->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('mess_manager', ['id' => 1, 'manager_user_id' => 3]);
        $this->assertDatabaseHas('users', ['id' => 1, 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['id' => 2, 'role' => 'member']);
        $this->assertDatabaseHas('users', ['id' => 3, 'role' => 'member']);
        $this->assertDatabaseCount('mess_manager', 1);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => 3, 'action' => 'manager.claimed']);
    }

    public function test_only_current_manager_can_handover_to_an_active_member(): void
    {
        $this->withSession(['mess_user_id' => 2])
            ->post(route('manager.handover'), ['member_id' => 3])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('mess_manager', ['id' => 1, 'manager_user_id' => 3]);

        $this->withSession(['mess_user_id' => 2])
            ->post(route('manager.handover'), ['member_id' => 1])->assertForbidden();

        $this->withSession(['mess_user_id' => 3])
            ->post(route('manager.handover'), ['member_id' => 4])->assertSessionHasErrors('member_id');

        $this->assertDatabaseHas('mess_manager', ['id' => 1, 'manager_user_id' => 3]);
        $this->assertDatabaseHas('users', ['id' => 1, 'role' => 'admin']);
    }

    public function test_manager_cannot_access_admin_configuration_and_member_cannot_use_manager_actions(): void
    {
        $this->withSession(['mess_user_id' => 2])->get(route('admin.menus.index'))->assertForbidden();
        $this->withSession(['mess_user_id' => 2])->get(route('admin.members.index'))->assertForbidden();
        $this->withSession(['mess_user_id' => 2])->get(route('house.defaults', ['member' => 3]))->assertForbidden();
        $this->withSession(['mess_user_id' => 2])->get(route('house.show', ['member' => 3]))->assertForbidden();
        $this->withSession(['mess_user_id' => 2])->post(route('accounting.opening-meals.save'))->assertForbidden();
        $this->withSession(['mess_user_id' => 2])->post(route('closing.close'))->assertForbidden();
        $this->withSession(['mess_user_id' => 3])->post(route('deposits.store'))->assertForbidden();
        $this->withSession(['mess_user_id' => 3])->post(route('accounting.recalculate'))->assertForbidden();
        $this->withSession(['mess_user_id' => 4])->post(route('manager.claim'))->assertForbidden();
    }

    public function test_manager_can_reach_meal_operation_validation(): void
    {
        $this->withSession(['mess_user_id' => 2])
            ->post(route('deposits.store'))->assertSessionHasErrors('amount');
        $this->withSession(['mess_user_id' => 2])
            ->post(route('accounting.recalculate'))->assertSessionHasErrors('month');
        $this->withSession(['mess_user_id' => 2])
            ->post(route('bazar.cancel', ['bazar' => 1]))->assertSessionHasErrors('cancel_reason');
    }

    public function test_meal_operations_permission_does_not_imply_admin_role(): void
    {
        $this->assertTrue(MessHelper::canManageMealOperations((object) [
            'role' => 'member', 'status' => 'active', 'is_manager' => true,
        ]));
        $this->assertTrue(MessHelper::canManageMealOperations((object) [
            'role' => 'admin', 'status' => 'active', 'is_manager' => false,
        ]));
        $this->assertFalse(MessHelper::canManageMealOperations((object) [
            'role' => 'member', 'status' => 'active', 'is_manager' => false,
        ]));
        $this->assertFalse(MessHelper::canManageMealOperations((object) [
            'role' => 'member', 'status' => 'inactive', 'is_manager' => true,
        ]));
    }
}
