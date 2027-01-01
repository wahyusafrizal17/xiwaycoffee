<?php

namespace App\Enums;

enum BankMovementType: string
{
    case Qris = 'qris';
    case CashSale = 'cash_sale';
    case DigitalPayment = 'digital_payment';
    case CashDeposit = 'cash_deposit';
    case Bop = 'bop';
    case FoodSettlement = 'food_settlement';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Qris => 'QRIS',
            self::CashSale => 'Penjualan tunai',
            self::DigitalPayment => 'Kartu / transfer',
            self::CashDeposit => 'Setoran kas',
            self::Bop => 'BOP',
            self::FoodSettlement => 'Setoran makanan',
            self::Adjustment => 'Koreksi',
        };
    }

    public function isCredit(): bool
    {
        return match ($this) {
            self::Qris, self::CashSale, self::DigitalPayment, self::CashDeposit => true,
            self::Bop, self::FoodSettlement => false,
            self::Adjustment => false,
        };
    }
}
