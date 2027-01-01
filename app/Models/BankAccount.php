<?php

namespace App\Models;

use App\Enums\BankAccountKind;
use App\Models\Concerns\AppliesFillableAttribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['outlet_id', 'kind', 'name'])]
class BankAccount extends Model
{
    use AppliesFillableAttribute;

    protected function casts(): array
    {
        return ['kind' => BankAccountKind::class];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(BankMovement::class);
    }
}
