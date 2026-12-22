<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DepartmentUsersSeeder extends Seeder
{
    public function run(): void
    {
        $validPermissions = array_filter(array_keys(config('permissions')), 'is_string');
        $defaultPassword = (string) config('seeders.departments.default_password', 'Somfix@2026!!');

        $definitions = [
            'sales' => [
                'role_name' => 'Sales',
                'description' => 'Sales pipeline, leads, customers, jobs, demo requests, quotations, and invoices.',
                'permissions' => [
                    'sales.view',
                    'sales.manage',
                    'demo-requests.view',
                    'demo-requests.manage',
                    'finance.view',
                    'finance.manage',
                    'properties.view',
                    'units.view',
                    'tenants.view',
                    'service-list.view',
                    'inventory.view',
                    'work-orders.view',
                    'reports.view',
                ],
                'user' => config('seeders.departments.sales'),
            ],
            'accounting' => [
                'role_name' => 'Accounting',
                'description' => 'Full finance, invoicing, payments, expenses, payroll, owner payouts, and reporting access.',
                'permissions' => [
                    'finance.view',
                    'finance.manage',
                    'reports.view',
                    'sales.view',
                    'properties.view',
                    'units.view',
                    'tenants.view',
                    'leases.view',
                    'service-team.view',
                    'inventory.view',
                    'work-orders.view',
                ],
                'user' => config('seeders.departments.accounting'),
            ],
            'operations' => [
                'role_name' => 'Operations',
                'description' => 'Properties, units, tenants, leases, maintenance, work orders, service team, services, and inventory.',
                'permissions' => [
                    'properties.view',
                    'properties.manage',
                    'units.view',
                    'units.manage',
                    'tenants.view',
                    'tenants.manage',
                    'leases.view',
                    'leases.manage',
                    'maintenance.view',
                    'maintenance.manage',
                    'work-orders.view',
                    'work-orders.manage',
                    'service-team.view',
                    'service-team.manage',
                    'service-list.view',
                    'service-list.manage',
                    'inventory.view',
                    'inventory.manage',
                    'sales.view',
                    'demo-requests.view',
                    'reports.view',
                ],
                'user' => config('seeders.departments.operations'),
            ],
        ];

        foreach ($definitions as $slug => $definition) {
            $permissions = array_values(array_intersect($definition['permissions'], $validPermissions));

            $role = Role::query()->where('slug', $slug)->first()
                ?? Role::query()->where('name', $definition['role_name'])->first()
                ?? new Role;

            $role->name = $definition['role_name'];
            $role->slug = $slug;
            $role->description = $definition['description'];
            $role->permissions = $permissions;
            $role->is_system = false;
            $role->save();

            $userConfig = is_array($definition['user']) ? $definition['user'] : [];
            $name = trim((string) ($userConfig['name'] ?? $definition['role_name'].' User'));
            $email = strtolower(trim((string) ($userConfig['email'] ?? "{$slug}@somfix.so")));
            $explicitPassword = $userConfig['password'] ?? null;
            $password = is_string($explicitPassword) && $explicitPassword !== '' ? $explicitPassword : $defaultPassword;

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException("Invalid email configured for {$slug} user.");
            }

            if (strlen($password) < 12) {
                throw new RuntimeException("Password for {$slug} user must be at least 12 characters.");
            }

            $user = User::query()->firstOrNew(['email' => $email]);
            $user->name = $name;
            $user->role_id = $role->id;
            $user->is_active = true;

            if (! $user->exists || (is_string($explicitPassword) && $explicitPassword !== '')) {
                $user->password = $password;
            }

            if ($user->email_verified_at === null) {
                $user->email_verified_at = now();
            }

            $user->save();
        }
    }
}
