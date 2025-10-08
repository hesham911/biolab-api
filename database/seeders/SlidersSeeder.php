<?php

namespace Database\Seeders;

use App\Models\Slider;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SlidersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $sliders = [
            [
                'link' => 'https://example.com/promotion1',
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'link' => 'https://example.com/promotion2',
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'link' => 'https://example.com/promotion3',
                'is_active' => false,
                'sort_order' => 3,
            ],
        ];

        foreach ($sliders as $sliderData) {
            Slider::create($sliderData);
        }
    }
}