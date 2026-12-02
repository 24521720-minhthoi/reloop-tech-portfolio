<?php

namespace App\Repositories\Eloquent;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class UserRepository implements UserRepositoryInterface
{
    public function findById(string $userId): ?User
    {
        return User::with('roles')->find($userId);
    }

    public function findByEmail(string $email): ?User
    {
        return User::with('roles')->where('email', $email)->first();
    }

    public function create(array $data): User
    {
        return User::create($data);
    }

    public function assignRole(User $user, string $roleCode): void
    {
        $role = Role::where('role_code', $roleCode)->first();
        if ($role) {
            UserRole::firstOrCreate([
                'user_id' => $user->user_id,
                'role_id' => $role->role_id,
            ]);
        }
    }

    public function getAllWithRoles(): Collection
    {
        return User::with('roles')->latest()->get();
    }
}
