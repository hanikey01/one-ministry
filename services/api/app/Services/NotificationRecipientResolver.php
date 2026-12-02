<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class NotificationRecipientResolver
{
    /**
     * Resolve current, active grants at delivery-enqueue time. Installation-wide
     * grants and exact resource grants are accepted; role names are never used
     * as notification audiences. Duplicate users and addresses are collapsed.
     *
     * @return Collection<int, object{id:string,name:string,email:string}>
     */
    public function forPermission(string $permission, string $scopeType = 'installation', ?string $scopeId = null): Collection
    {
        return DB::table('users')
            ->join('user_role_assignments', 'user_role_assignments.user_id', '=', 'users.id')
            ->leftJoin('role_permissions', 'role_permissions.role_key', '=', 'user_role_assignments.role_key')
            ->whereNotNull('users.email')
            ->whereNull('user_role_assignments.revoked_at')
            ->where(fn ($query) => $query->whereNull('user_role_assignments.expires_at')->orWhere('user_role_assignments.expires_at', '>', now()))
            ->where(fn ($query) => $query->where('role_permissions.permission_key', $permission)->orWhere('user_role_assignments.role_key', 'super_administrator'))
            ->where(function ($query) use ($scopeType, $scopeId): void {
                $query->where(fn ($query) => $query->where('user_role_assignments.scope_type', 'installation')->whereNull('user_role_assignments.scope_id'));
                if ($scopeType !== 'installation' && $scopeId !== null) {
                    $query->orWhere(fn ($query) => $query->where('user_role_assignments.scope_type', $scopeType)->where('user_role_assignments.scope_id', $scopeId));
                }
            })
            ->select(['users.id', 'users.name', 'users.email'])
            ->get()
            ->unique(fn ($user) => strtolower(trim((string) $user->email)))
            ->values();
    }

    /** @return Collection<int, object{id:string,name:string,email:string}> */
    public function forDepartmentManagers(string $departmentId): Collection
    {
        $scoped = DB::table('users')
            ->join('people', 'people.user_id', '=', 'users.id')
            ->join('department_memberships', 'department_memberships.person_id', '=', 'people.id')
            ->where('department_memberships.department_id', $departmentId)
            ->where('department_memberships.status', 'active')
            ->whereIn('department_memberships.role', ['coordinator', 'executive'])
            ->whereNotNull('users.email')->get(['users.id', 'users.name', 'users.email']);

        return $this->forPermission('departments.manage', 'department', $departmentId)
            ->concat($scoped)->unique(fn ($user) => strtolower(trim((string) $user->email)))->values();
    }
}
