<?php

namespace Database\Seeders;

use App\Models\VehicleInspectionChecklistItem;
use Illuminate\Database\Seeder;

class VehicleInspectionChecklistSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            1  => 'Dedicated Transport',
            2  => 'Cleanliness of Vehicle',
            3  => 'Free of dirt and oil',
            4  => 'Free of hazard material transport',
            5  => 'Doors sealing',
            6  => 'Protection from rain',
            7  => 'Tamper proofing of lorry',
            8  => 'Handling',
            9  => 'Signs of insect activities',
            10 => 'Lorry fully covered',
        ];

        foreach ($items as $order => $name) {
            VehicleInspectionChecklistItem::firstOrCreate(
                ['name' => $name],
                ['sort_order' => $order, 'is_critical' => false, 'status' => true]
            );
        }
    }
}
