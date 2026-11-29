<?php

namespace App\Models;

use App\Models\Concerns\AppliesFillableAttribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id', 'user_id', 'old_purchase_price', 'new_purchase_price', 'old_pack_size', 'new_pack_size',
    'old_cost', 'new_cost', 'reason',
])]
class ProductCostHistory extends Model
{
    use AppliesFillableAttribute;

    protected function casts(): array
    {
        return [
            'old_purchase_price' => 'decimal:2',
            'new_purchase_price' => 'decimal:2',
            'old_pack_size' => 'decimal:4',
            'new_pack_size' => 'decimal:4',
            'old_cost' => 'decimal:6',
            'new_cost' => 'decimal:6',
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
