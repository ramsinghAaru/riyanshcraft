<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CourierSettingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('courier_settings')->insert([
            [
                'provider' => 'shiprocket',
                'api_key' => null,
                'api_secret' => null,
                'mode' => 'test',
                'enabled' => false,
            ],
            [
                'provider' => 'xpressbees',
                'api_key' => null,
                'api_secret' => null,
                'mode' => 'test',
                'enabled' => false,
            ],
        ]);
    }
}