<?php

namespace Database\Seeders;

use App\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StoreTestCitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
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
        });
    }
}
