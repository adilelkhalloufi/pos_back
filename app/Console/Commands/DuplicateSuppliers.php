<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\Suppliers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DuplicateSuppliers extends Command
{
    protected $signature = 'suppliers:duplicate
        {source-store-id : Store to copy suppliers from}
        {target-store-id : Store to copy suppliers to}
        {--dry-run : Show what would be duplicated without saving anything}';

    protected $description = 'Duplicate all suppliers from one store to another store.';

    public function handle(): int
    {
        $sourceStoreId = (int) $this->argument('source-store-id');
        $targetStoreId = (int) $this->argument('target-store-id');

        if ($sourceStoreId === $targetStoreId) {
            $this->error('Source and target store IDs must be different.');
            return self::FAILURE;
        }

        if (! Store::whereKey($sourceStoreId)->exists()) {
            $this->error("Source store #{$sourceStoreId} not found.");
            return self::FAILURE;
        }

        if (! Store::whereKey($targetStoreId)->exists()) {
            $this->error("Target store #{$targetStoreId} not found.");
            return self::FAILURE;
        }

        $suppliers = Suppliers::where(Suppliers::COL_STORE_ID, $sourceStoreId)->get();

        if ($suppliers->isEmpty()) {
            $this->warn("No suppliers found for source store #{$sourceStoreId}.");
            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->warn('DRY RUN: no suppliers will be created.');
        }

        $created = 0;
        $skipped = 0;

        DB::beginTransaction();

        try {
            foreach ($suppliers as $supplier) {
                $attributes = $this->copyableAttributes($supplier);

                $existing = Suppliers::where(Suppliers::COL_STORE_ID, $targetStoreId)
                    ->where(function ($query) use ($attributes) {
                        foreach ($attributes as $column => $value) {
                            if ($value === null) {
                                $query->whereNull($column);
                            } else {
                                $query->where($column, $value);
                            }
                        }
                    })
                    ->exists();

                if ($existing) {
                    $skipped++;
                    $this->comment("Skipped existing supplier: {$supplier->company_name} (source ID: {$supplier->id})");
                    continue;
                }

                $copiedAttributes = $attributes;
                $copiedAttributes[Suppliers::COL_STORE_ID] = $targetStoreId;

                if (! $this->option('dry-run')) {
                    Suppliers::create($copiedAttributes);
                }

                $created++;
                $this->info("Duplicated supplier: {$supplier->company_name} (source ID: {$supplier->id})");
            }

            if ($this->option('dry-run')) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $exception) {
            DB::rollBack();
            $this->error('Failed to duplicate suppliers: ' . $exception->getMessage());
            return self::FAILURE;
        }

        $this->newLine();
        $this->info(($this->option('dry-run') ? 'Would create' : 'Created') . ": {$created} supplier(s)");
        $this->comment("Skipped existing: {$skipped} supplier(s)");

        return self::SUCCESS;
    }

    private function copyableAttributes(Suppliers $supplier): array
    {
        return [
            Suppliers::COL_FIRST_NAME => $supplier->first_name,
            Suppliers::COL_LAST_NAME => $supplier->last_name,
            Suppliers::COL_COMPANY_NAME => $supplier->company_name,
            Suppliers::COL_EMAIL => $supplier->email,
            Suppliers::COL_PHONE => $supplier->phone,
            Suppliers::COL_ADDRESS => $supplier->address,
            Suppliers::COL_CITY => $supplier->city,
            Suppliers::COL_COUNTRY => $supplier->country,
            Suppliers::COL_ZIP_CODE => $supplier->zip_code,
            Suppliers::COL_USER_ID => $supplier->user_id,
        ];
    }
}
