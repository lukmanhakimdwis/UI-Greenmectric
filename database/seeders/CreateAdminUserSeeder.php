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
		
		$permissions = Permission::whereIn('name', [
			'adminlte.darkmode.toggle',
			'logout.perform',
			'dashboard.index',
			'login.show',
			'users.editprofile',
			'users.updateprofile',
		])->pluck('id', 'id')->all();
		
		$role = Role::create(['name' => 'pimpinan']);
		$role->syncPermissions($permissions);
		$role = Role::create(['name' => 'koordinator']);
		$role->syncPermissions($permissions);
		
    }
}