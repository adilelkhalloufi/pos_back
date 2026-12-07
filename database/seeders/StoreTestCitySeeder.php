<?php

namespace Database\Seeders;

use App\Enums\EnumAccountStatue;
use App\Enums\ROLES;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StoreTestCitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
         
            $stores = Store::query()->get();

            if ($stores->isEmpty()) {
                return;
            }

            Store::query()->update([
                Store::COL_CITY => 'Casa Harris Malabata',
            ]);

            foreach ($stores as $store) {
                $duplicateStore = $store->replicate();

                $duplicateStore->{Store::COL_CITY} = 'Casa Harris playa';
                $duplicateStore->{Store::COL_OWNER_ID} = 1;
                $duplicateStore->{Store::COL_EMAIL} = null;

                $duplicateStore->save();
            }
     

        Store::query()
            ->whereNotNull(Store::COL_CITY)
            ->where(Store::COL_CITY, '!=', '')
            ->get()
            ->groupBy(Store::COL_CITY)
            ->each(function ($cityStores, $city) {
                $this->createCityAccounts((string) $city, $cityStores);
            });
    }

    private function createCityAccounts(string $city, $stores): void
    {
        $city = trim($city);
        $citySlug = Str::slug($city);
        $storeIds = $stores->pluck('id');

        $inventoryManagerRole = Role::firstOrCreate(
            ['name' => ROLES::INVENTORY_MANAGER->value],
            [
                'display_name' => 'Inventory Manager',
                'description' => 'Manages inventory and purchasing',
            ]
        );

        $managerRole = Role::firstOrCreate(
            ['name' => ROLES::MANAGER->value],
            [
                'display_name' => 'Manager',
                'description' => 'Manages store operations',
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
                'name' => "Manager $city",
                'email' => "manager-$citySlug@hospitalityconcept.com",
                'role' => ROLES::MANAGER->value,
                'role_model' => $managerRole,
            ],
            [
                'name' => "Respachat $city",
                'email' => "respachat-$citySlug@hospitalityconcept.com",
                'role' => ROLES::INVENTORY_MANAGER->value,
                'role_model' => $inventoryManagerRole,
            ],
            [
                'name' => "Contrôleur 1 $city",
                'email' => "controle1-$citySlug@hospitalityconcept.com",
                'role' => ROLES::CONTROLLER->value,
                'role_model' => $controllerRole,
            ],
            [
                'name' => "Contrôleur 2 $city",
                'email' => "controle2-$citySlug@hospitalityconcept.com",
                'role' => ROLES::CONTROLLER->value,
                'role_model' => $controllerRole,
            ],
            [
                'name' => "Contrôleur 3 $city",
                'email' => "controle3-$citySlug@hospitalityconcept.com",
                'role' => ROLES::CONTROLLER->value,
                'role_model' => $controllerRole,
            ],
            [
                'name' => "RH $city",
                'email' => "rh-$citySlug@hospitalityconcept.com",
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
