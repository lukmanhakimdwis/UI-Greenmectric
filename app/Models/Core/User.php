<?php

namespace App\Models\Core;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Modules\Indikator\Entities\Unit;

use Auth;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

	protected $connection = 'mysql';
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'password',
        'role_aktif',
		'unit_id',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];
	
	public function token()
    {
        return $this->hasOne(OauthToken::class);
    }
	
	public function adminlte_image()
	{
		if (empty($this->avatar) || !\Storage::disk('public_avatar')->exists($this->avatar)) {
			return asset('/assets/img/avatar.png');
		}
		return asset('storage/assets/img/avatar/' . $this->avatar);
	}

	public function adminlte_desc()
	{
		return 'That\'s a nice guy';
	}

	public function adminlte_profile_url()
	{
		return 'users/profile';
	}
	
public function getUnit()
{
    return $this->belongsTo(Unit::class, 'unit_id');
}
	
	public function hasRoleAktif($roleCheck){
		return $this->role_aktif === $roleCheck && $this->hasRole($roleCheck);
	}
}
