<?php

namespace BrendonPietro\AdminPanel\Tests\Auth;

use BrendonPietro\AdminPanel\Auth\AdminPanelUser;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use AdminPanelUser;
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return ['two_factor_confirmed_at' => 'datetime'];
    }
}
