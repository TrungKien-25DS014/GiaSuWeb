<?php

namespace Database\Seeders;

use App\Models\SystemConfig;
use Illuminate\Database\Seeder;

class SystemConfigSeeder extends Seeder
{
    /** Chỉ tạo key còn thiếu – KHÔNG ghi đè giá trị Admin đã chỉnh. */
    public function run(): void
    {
        foreach (config('giasu.defaults') as $key => [$value, $description]) {
            SystemConfig::firstOrCreate(['key' => $key], ['value' => (string) $value, 'description' => $description]);
        }
    }
}
