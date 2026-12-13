<?php

namespace Database\Seeders;

use App\Models\Donation;
use Illuminate\Database\Seeder;

class DonationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Donation::factory()->count(6)->create();

        Donation::factory()->count(3)->create([
            'status' => Donation::STATUS_SUCCESS,
        ]);
    }
}
