<?php

namespace Tests;

use App\Cms\Settings;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Пользователь с ролью, у которой есть только перечисленные права. */
    protected function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create([
            'name' => 'role-'.uniqid(),
            'label' => 'Тестовая роль',
            'permissions' => $permissions,
        ]);

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    protected function admin(): User
    {
        return $this->userWithPermissions([Role::ALL]);
    }

    protected function setting(array $values): void
    {
        app(Settings::class)->set($values);
    }
}
