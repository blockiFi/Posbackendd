<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the columns every page filters on (business, location, dispenser,
 * user, supply). Most of these columns were created without an index, so each
 * lookup scanned the whole table. Indexes only; no data or column type changes.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    private array $indexes = [
        'sales' => [
            'sales_supply_id_idx' => ['supply_id'],
            'sales_dispenser_date_idx' => ['dispenser_id', 'sales_date'],
        ],
        'supplies' => [
            'supplies_business_location_idx' => ['business_id', 'location_id'],
            'supplies_location_idx' => ['location_id'],
            'supplies_dispenser_idx' => ['dispenser_id'],
            'supplies_supplier_idx' => ['supplier_id'],
        ],
        'dispensers' => [
            'dispensers_business_idx' => ['business_id'],
            'dispensers_location_idx' => ['location_id'],
            'dispensers_tank_idx' => ['tank_id'],
        ],
        'tanks' => [
            'tanks_business_location_idx' => ['business_id', 'location_id'],
            'tanks_location_idx' => ['location_id'],
        ],
        'locations' => [
            'locations_business_idx' => ['business_id'],
        ],
        'prices' => [
            'prices_location_active_idx' => ['location_id', 'active'],
        ],
        'business__users' => [
            'business_users_user_idx' => ['user_id'],
            'business_users_business_idx' => ['business_id'],
        ],
        'business__settings' => [
            'business_settings_business_idx' => ['business_id'],
        ],
        'operation__costs' => [
            'operation_costs_business_location_idx' => ['business_id', 'location_id'],
        ],
        'suppliers' => [
            'suppliers_business_idx' => ['business_id'],
        ],
        'sale__reciepts' => [
            'sale_reciepts_sales_idx' => ['sales_id'],
        ],
        'business_user_roles' => [
            'business_user_roles_business_location_idx' => ['business_id', 'location_id'],
        ],
        'businesses' => [
            'businesses_owner_idx' => ['owner_id'],
        ],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (! Schema::hasColumns($table, $columns) || Schema::hasIndex($table, $name)) {
                    continue;
                }
                Schema::table($table, function (Blueprint $t) use ($columns, $name) {
                    $t->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, function (Blueprint $t) use ($name) {
                        $t->dropIndex($name);
                    });
                }
            }
        }
    }
};
