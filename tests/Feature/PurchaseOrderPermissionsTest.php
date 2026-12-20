<?php

declare(strict_types=1);

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(LazilyRefreshDatabase::class);

/**
 * Every permission name for a subject, such as 'purchase order'.
 *
 * @return array<int, string>
 */
function purchasePermissionsFor(string $subject): array
{
    return [
        "view any {$subject}",
        "create {$subject}",
        "view {$subject}",
        "edit {$subject}",
        "delete {$subject}",
        "restore {$subject}",
        "force delete {$subject}",
        "import {$subject}",
        "export {$subject}",
    ];
}

/**
 * The permission names a seeded role holds.
 *
 * @return array<int, string>
 */
function seededRolePermissions(string $role): array
{
    return Role::query()
        ->where('name', $role)
        ->firstOrFail()
        ->permissions
        ->pluck('name')
        ->all();
}

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('every purchase order and purchase order item permission is created', function () {
    $names = Permission::query()->pluck('name')->all();

    expect(array_diff(
        array_merge(purchasePermissionsFor('purchase order'), purchasePermissionsFor('purchase order item')),
        $names
    ))->toBe([]);
});

test('roles hold exactly the purchasing permissions in the role matrix', function (
    string $role,
    array $orders,
    array $items
) {
    $held = seededRolePermissions($role);

    $heldOrders = array_values(array_intersect(purchasePermissionsFor('purchase order'), $held));
    $heldItems = array_values(array_intersect(purchasePermissionsFor('purchase order item'), $held));

    expect($heldOrders)->toEqualCanonicalizing($orders)
        ->and($heldItems)->toEqualCanonicalizing($items);
})->with([
    'Super Admin' => [
        'Super Admin',
        purchasePermissionsFor('purchase order'),
        purchasePermissionsFor('purchase order item'),
    ],
    'Admin' => [
        'Admin',
        purchasePermissionsFor('purchase order'),
        purchasePermissionsFor('purchase order item'),
    ],
    'Manager' => [
        'Manager',
        [
            'view any purchase order',
            'create purchase order',
            'view purchase order',
            'edit purchase order',
            'delete purchase order',
            'restore purchase order',
            'import purchase order',
            'export purchase order',
        ],
        [
            'view any purchase order item',
            'create purchase order item',
            'view purchase order item',
            'edit purchase order item',
            'delete purchase order item',
            'restore purchase order item',
            'import purchase order item',
            'export purchase order item',
        ],
    ],
    'Editor' => [
        'Editor',
        [
            'view any purchase order',
            'create purchase order',
            'view purchase order',
            'edit purchase order',
        ],
        [
            'view any purchase order item',
            'create purchase order item',
            'view purchase order item',
            'edit purchase order item',
            'delete purchase order item',
        ],
    ],
    'Viewer' => [
        'Viewer',
        ['view any purchase order', 'view purchase order'],
        ['view any purchase order item', 'view purchase order item'],
    ],
    'Analyst' => [
        'Analyst',
        ['view any purchase order', 'view purchase order', 'export purchase order'],
        ['view any purchase order item', 'view purchase order item', 'export purchase order item'],
    ],
    'Moderator' => ['Moderator', [], []],
    'Support' => ['Support', [], []],
    'User' => ['User', [], []],
    'Guest' => ['Guest', [], []],
]);

test('only Super Admin and Admin can force delete purchase orders and their lines', function () {
    foreach (['Manager', 'Editor', 'Viewer', 'Analyst', 'Moderator', 'Support', 'User', 'Guest'] as $role) {
        $held = seededRolePermissions($role);

        expect($held)->not->toContain('force delete purchase order')
            ->and($held)->not->toContain('force delete purchase order item');
    }
});
