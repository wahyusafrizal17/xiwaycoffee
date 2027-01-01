<?php

namespace App\Enums;

enum BankAccountKind: string
{
    case Main = 'main';
    case Petty = 'petty';

    public function label(): string
    {
        return match ($this) {
            self::Main => 'Rekening Utama',
            self::Petty => 'Kas Kecil',
        };
    }

    /** BOP tunai diambil dari laci, selain itu dari rekening. */
    public static function forExpense(ExpensePaymentMethod|string|null $method): self
    {
        $value = $method instanceof ExpensePaymentMethod ? $method->value : $method;

        return $value === ExpensePaymentMethod::Cash->value ? self::Petty : self::Main;
    }

    /** Pembayaran order: tunai masuk laci, digital masuk rekening, poin tidak menambah saldo. */
    public static function forPayment(PaymentMethod $method): ?self
    {
        return match ($method) {
            PaymentMethod::Cash => self::Petty,
            PaymentMethod::Qris, PaymentMethod::Card, PaymentMethod::Transfer => self::Main,
            PaymentMethod::Points => null,
        };
    }
}
