<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Replaces the club-scoped "super admin" role with a global users.is_super_admin flag.
 *
 * The role had to be assigned per club (teams) and was made global by a custom
 * roles() override, which made super admin detection depend on the current team.
 */
return new class extends Migration
{
    private string $roleName = 'super admin';

    private string $guardName = 'web';

    private string $userMorphClass = 'App\Models\User';

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('password');
        });

        $roleIds = DB::table('roles')->where('name', $this->roleName)->pluck('id');

        if ($roleIds->isEmpty()) {
            return;
        }

        $superAdminIds = DB::table('model_has_roles')
            ->whereIn('role_id', $roleIds)
            ->where('model_type', $this->userMorphClass)
            ->distinct()
            ->pluck('model_id');

        DB::table('users')->whereIn('id', $superAdminIds)->update(['is_super_admin' => true]);

        DB::table('model_has_roles')->whereIn('role_id', $roleIds)->delete();
        DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
        DB::table('roles')->whereIn('id', $roleIds)->delete();
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('name', $this->roleName)->value('id')
            ?? DB::table('roles')->insertGetId([
                'name' => $this->roleName,
                'guard_name' => $this->guardName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $clubIds = DB::table('clubs')->pluck('id');

        DB::table('users')->where('is_super_admin', true)->pluck('id')
            ->each(function ($userId) use ($roleId, $clubIds) {
                foreach ($clubIds as $clubId) {
                    DB::table('model_has_roles')->insertOrIgnore([
                        'club_id' => $clubId,
                        'role_id' => $roleId,
                        'model_type' => $this->userMorphClass,
                        'model_id' => $userId,
                    ]);
                }
            });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });
    }
};
