<?php

namespace Database\Seeders;

use App\Models\Core\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

use Hash;
use DB;

class CreateAdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        \Artisan::call('permission:create-permission-routes');

        $user = User::create([
            'name' => 'Administrator',
			'email' => 'ncadvertise@gmail.com',
			'username' => 'super',
			'password' => Hash::make('admin!@#123'),
            'role_aktif' => 'admin',
        ]);
        
  

        $role = Role::create(['name' => 'admin']);
        
        $permissions = Permission::pluck('id','id')->all();
   
        $role->syncPermissions($permissions);
     
        $user->assignRole([$role->id]);
		
		$pimpinanPermissions = Permission::whereIn('name', [
			'adminlte.darkmode.toggle',
			'logout.perform',
			'dashboard.index',
			'login.show',
			'users.editprofile',
			'users.updateprofile',
			'laporan.index',
			'laporan.preview',
			'laporan.download',
			'assessment.bukti',
		])->pluck('id', 'id')->all();

		$koordinatorPermissions = Permission::whereIn('name', [
			'adminlte.darkmode.toggle',
			'logout.perform',
			'dashboard.index',
			'login.show',
			'users.editprofile',
			'users.updateprofile',
			'assessment.index',
			'assessment.create',
			'assessment.store',
			'assessment.reload-previous',
			'assessment.export',
			'assessment.riwayat',
			'assessment.bukti',
			'laporan.index',
			'laporan.preview',
			'laporan.download',
		])->pluck('id', 'id')->all();

		$role = Role::create(['name' => 'pimpinan']);
		$role->syncPermissions($pimpinanPermissions);
		$role = Role::create(['name' => 'koordinator']);
		$role->syncPermissions($koordinatorPermissions);
		
    }
}