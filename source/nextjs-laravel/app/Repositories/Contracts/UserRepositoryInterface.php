<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface UserRepositoryInterface
{
    public function findById(string $userId): ?User;

    public function findByEmail(string $email): ?User;

    public function create(array $data): User;

    public function assignRole(User $user, string $roleCode): void;

    public function getAllWithRoles(): Collection;
}
