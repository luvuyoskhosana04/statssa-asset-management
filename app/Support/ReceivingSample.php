<?php

namespace App\Support;

class ReceivingSample
{
    public static function receipts(): array
    {
        return [
            ['reference' => 'RCV-20261130-003', 'created_at' => '2026-11-30 14:25:00', 'receiver_name' => 'Tshepo Mokoena', 'item_count' => 5, 'location_name' => 'Head Office', 'asset_tags' => ['SSA000896', 'SSA000897', 'SSA000898', 'SSA000899', 'SSA000900']],
            ['reference' => 'RCV-20261130-002', 'created_at' => '2026-11-30 11:10:00', 'receiver_name' => 'Naledi Dlamini', 'item_count' => 8, 'location_name' => 'Durban Office', 'asset_tags' => array_map(fn ($tag) => 'SSA000'.$tag, range(888, 895))],
            ['reference' => 'RCV-20261130-001', 'created_at' => '2026-11-30 09:15:00', 'receiver_name' => 'Tshepo Mokoena', 'item_count' => 12, 'location_name' => 'Head Office', 'asset_tags' => array_map(fn ($tag) => 'SSA000'.$tag, range(876, 887))],
        ];
    }
}
