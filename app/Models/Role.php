<?php

namespace App\Models;

use App\Cms\Cache\NotOnSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model implements NotOnSite
{
    /** Право-подстановка: роль с ним может всё. */
    public const ALL = '*';

    protected $fillable = ['name', 'label', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function allows(string $permission): bool
    {
        $permissions = $this->permissions ?? [];

        return in_array(self::ALL, $permissions, true) || in_array($permission, $permissions, true);
    }
}
