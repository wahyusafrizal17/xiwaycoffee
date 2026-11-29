<?php

namespace App\Models;

use App\Models\Concerns\AppliesFillableAttribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Harga jual dengan tanggal berlaku. Yang belum diterapkan (applied_at kosong) adalah harga terjadwal. */
#[Fillable(['product_id', 'user_id', 'old_price', 'price', 'effective_from', 'applied_at', 'notes'])]
class ProductPrice extends Model
{
    use AppliesFillableAttribute;

    protected function casts(): array
    {
        return [
            'old_price' => 'decimal:2',
            'price' => 'decimal:2',
            'effective_from' => 'date',
            'applied_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
