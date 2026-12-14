<?php

namespace Database\Seeders;

use App\Enums\DiscountKind;
use App\Enums\DiscountScope;
use App\Enums\DiscountType;
use App\Models\Discount;
use Illuminate\Database\Seeder;

/**
 * Idempotent. The Senior Citizen / PWD discount: 20% with VAT disregarded,
 * as the client confirmed 2026-12-14 (D-197; was 12%, D-068). It starts switched ON (user request 2026-11-07,
 * D-175); the owner can turn it off under Discounts. An existing row is left
 * as it is, so re-seeding never undoes the owner's choice.
 */
class DiscountSeeder extends Seeder
{
    public function run(): void
    {
        if (Discount::query()->where('kind', DiscountKind::SeniorPwd)->exists()) {
            return;
        }

        (new Discount)->forceFill([
            'code' => 'SCPWD',
            'name' => 'Senior Citizen / PWD',
            'kind' => DiscountKind::SeniorPwd,
            'discount_type' => DiscountType::Percentage,
            'value' => '20.00',
            'scope' => DiscountScope::Order,
            'requires_approval' => false,
            'is_active' => true,
        ])->save();
    }
}
