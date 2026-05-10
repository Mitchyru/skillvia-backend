<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\PremiumPlan;

class PremiumSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name'         => 'Basic',
                'slug'         => 'basic',
                'description'  => 'Cocok untuk yang baru mulai. Nikmati lebih banyak match dan fitur eksklusif.',
                'price'        => 15000,
                'duration_days'=> 30,
                'sort_order'   => 1,
                'is_active'    => true,
                'features'     => [
                    'unlimited_match',
                    'priority_search',
                    'premium_badge',
                    'extended_chat_history',
                ],
            ],
            [
                'name'         => 'Pro',
                'slug'         => 'pro',
                'description'  => 'Paling populer. Unlock semua fitur dan jadilah yang paling produktif.',
                'price'        => 35000,
                'duration_days'=> 30,
                'sort_order'   => 2,
                'is_active'    => true,
                'features'     => [
                    'unlimited_match',
                    'priority_search',
                    'premium_badge',
                    'extended_chat_history',
                    'advanced_analytics',
                    'certificate_custom_branding',
                    'bonus_xp_2x',
                    'early_access_features',
                ],
            ],
            [
                'name'         => 'Scholar',
                'slug'         => 'scholar',
                'description'  => 'Paket tahunan terbaik. Hemat 50% dibanding Pro bulanan.',
                'price'        => 199000,
                'duration_days'=> 365,
                'sort_order'   => 3,
                'is_active'    => true,
                'features'     => [
                    'unlimited_match',
                    'priority_search',
                    'premium_badge',
                    'extended_chat_history',
                    'advanced_analytics',
                    'certificate_custom_branding',
                    'bonus_xp_2x',
                    'early_access_features',
                    'dedicated_support',
                    'exclusive_scholar_badge',
                    'yearly_skill_report',
                ],
            ],
        ];

        foreach ($plans as $plan) {
            PremiumPlan::firstOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
