<?php

namespace Database\Seeders;

use App\Enums\EnumAccountStatue;
use App\Enums\ROLES;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class HospitalityAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $storeIds = Store::pluck('id');

        $inventoryManagerRole = Role::firstOrCreate(
            ['name' => ROLES::INVENTORY_MANAGER->value],
            [
                'display_name' => 'Inventory Manager',
                'description' => 'Manages inventory and purchasing',
            ]
        );

        $controllerRole = Role::firstOrCreate(
            ['name' => ROLES::CONTROLLER->value],
            [
                'display_name' => 'Controller',
                'description' => 'Controls and verifies operational activity',
            ]
        );

        $hrRole = Role::firstOrCreate(
            ['name' => ROLES::HR->value],
            [
                'display_name' => 'Human Resources',
                'description' => 'Manages human resources',
            ]
        );

        $accounts = [
            [
                'name' => 'Respachat',
                'email' => 'respachathospitalityconcept@gmail.com',
                'role' => ROLES::INVENTORY_MANAGER->value,
                'role_model' => $inventoryManagerRole,
            ],
            [
                'name' => 'Contrôleur 1',
                'email' => 'controle1hospitalityconcept@gmail.com',
                'role' => ROLES::CONTROLLER->value,
                'role_model' => $controllerRole,
            ],
            [
                'name' => 'Contrôleur 2',
                'email' => 'controle2hospitalityconcept@gmail.com',
                'role' => ROLES::CONTROLLER->value,
                'role_model' => $controllerRole,
            ],
            [
                'name' => 'Contrôleur 3',
                'email' => 'controle3hospitalityconcept@gmail.com',
                'role' => ROLES::CONTROLLER->value,
                'role_model' => $controllerRole,
            ],
            [
                'name' => 'RH',
                'email' => 'rhhospitalityconcept@gmail.com',
                'role' => ROLES::HR->value,
                'role_model' => $hrRole,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make('password'),
                    'role' => $account['role'],
                    'statue' => EnumAccountStatue::ACTIVE->value,
                ]
            );

            $user->update([
                'name' => $account['name'],
                'role' => $account['role'],
                'statue' => EnumAccountStatue::ACTIVE->value,
            ]);

            $user->roles()->syncWithoutDetaching([
                $account['role_model']->id => ['store_id' => null],
            ]);

            foreach ($storeIds as $storeId) {
                $user->roles()->syncWithoutDetaching([
                    $account['role_model']->id => ['store_id' => $storeId],
                ]);

                UserStore::firstOrCreate([
                    'user_id' => $user->id,
                    'store_id' => $storeId,
                ]);
            }
        }
    }
}
