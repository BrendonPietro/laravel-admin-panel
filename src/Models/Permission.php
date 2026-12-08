<?php

namespace BrendonPietro\AdminPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A permission granted to roles, named "{module}.{action}" (e.g. orders.view).
 * The available permissions are declared in code (AdminPanel::permissions()).
 *
 * @property int $id
 * @property string $name
 */
class Permission extends Model
{
    protected $fillable = ['name'];

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}
