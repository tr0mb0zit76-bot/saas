<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Company (CRM) staff for pickers and staff lists.
 * Never includes Traklo counterparty portal contacts (`users.is_external`).
 */
final class CompanyStaffDirectory
{
    /**
     * Base query: CRM staff seats only (same as settings.users / plan seat limits).
     */
    public static function query(bool $activeOnly = true): Builder
    {
        $query = User::query()->crmStaff();

        if ($activeOnly && Schema::hasColumn('users', 'is_active')) {
            $query->where('users.is_active', true);
        }

        return $query;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function idNameOptions(bool $activeOnly = true): array
    {
        return static::query($activeOnly)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name'])
            ->map(fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Motivation / payroll employee select payload.
     *
     * @return list<array{id: int, name: string, email: string|null, role_name: string|null}>
     */
    public static function optionsWithRole(bool $activeOnly = true): array
    {
        return static::query($activeOnly)
            ->leftJoin('roles', 'roles.id', '=', 'users.role_id')
            ->orderBy('users.name')
            ->get([
                'users.id',
                'users.name',
                'users.email',
                'roles.name as role_name',
            ])
            ->map(fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => $user->email !== null ? (string) $user->email : null,
                'role_name' => $user->role_name !== null ? (string) $user->role_name : null,
            ])
            ->values()
            ->all();
    }
}
