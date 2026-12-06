<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'supplier_code',
    'name',
    'person_in_charge',
    'address',
    'phone_number',
    'is_active',
])]
class Supplier extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * Alasan supplier ini tidak boleh dihapus, atau null kalau boleh.
     */
    public function deletionBlockedReason(): ?string
    {
        if ($this->purchases()->exists()) {
            return "Supplier {$this->name} masih dipakai di transaksi pembelian, jadi tidak dapat dihapus. Nonaktifkan supplier ini sebagai gantinya.";
        }

        return null;
    }
}
