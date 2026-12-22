<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DepartmentUsersSeeder;
use Illuminate\Support\Facades\Hash;

it('seeds sales, accounting, and operations roles and verified active users', function () {
    (new DepartmentUsersSeeder)->run();

    $sales = User::query()->where('email', 'sales@somfix.so')->sole();
    $accounting = User::query()->where('email', 'accounting@somfix.so')->sole();
    $operations = User::query()->where('email', 'operations@somfix.so')->sole();

    expect($sales->role->slug)->toBe('sales')
        ->and($sales->role->name)->toBe('Sales')
        ->and($sales->is_active)->toBeTrue()
        ->and($sales->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Somfix@2026!!', $sales->password))->toBeTrue();

    expect($accounting->role->slug)->toBe('accounting')
        ->and($accounting->role->name)->toBe('Accounting')
        ->and($accounting->is_active)->toBeTrue()
        ->and($accounting->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Somfix@2026!!', $accounting->password))->toBeTrue();

    expect($operations->role->slug)->toBe('operations')
        ->and($operations->role->name)->toBe('Operations')
        ->and($operations->is_active)->toBeTrue()
        ->and($operations->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Somfix@2026!!', $operations->password))->toBeTrue();
});

it('does not duplicate department roles or users when run repeatedly', function () {
    (new DepartmentUsersSeeder)->run();
    (new DepartmentUsersSeeder)->run();

    expect(Role::query()->whereIn('slug', ['sales', 'accounting', 'operations'])->count())->toBe(3)
        ->and(User::query()->whereIn('email', ['sales@somfix.so', 'accounting@somfix.so', 'operations@somfix.so'])->count())->toBe(3);
});

it('grants department-appropriate access and blocks admin settings', function () {
    (new DepartmentUsersSeeder)->run();

    $sales = User::query()->where('email', 'sales@somfix.so')->sole();
    $accounting = User::query()->where('email', 'accounting@somfix.so')->sole();
    $operations = User::query()->where('email', 'operations@somfix.so')->sole();

    $this->actingAs($sales);
    $this->get('/sales')->assertOk();
    $this->get('/demo-requests')->assertOk();
    $this->get('/finance/quotations/create')->assertOk();
    $this->get('/properties/create')->assertForbidden();
    $this->get('/settings/users')->assertForbidden();

    $this->actingAs($accounting);
    $this->get('/finance/expenses/create')->assertOk();
    $this->get('/reports')->assertOk();
    $this->get('/properties')->assertOk();
    $this->get('/sales/customers/create')->assertForbidden();
    $this->get('/settings/users')->assertForbidden();

    $this->actingAs($operations);
    $this->get('/properties/create')->assertOk();
    $this->get('/work-orders/create')->assertOk();
    $this->get('/inventory/create')->assertOk();
    $this->get('/finance/expenses/create')->assertForbidden();
    $this->get('/settings/users')->assertForbidden();
});
