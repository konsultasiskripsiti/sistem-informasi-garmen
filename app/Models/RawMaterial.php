<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'raw_material_code',
    'name',
    'quantity',
    'unit',
    'description',
])]
class RawMaterial extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_raw_material')
            ->withPivot('quantity')
            ->withTimestamps();
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function productionItems(): HasMany
    {
        return $this->hasMany(ProductionItem::class);
    }

    public function stockOpnames(): HasMany
    {
        return $this->hasMany(RawMaterialStockOpname::class);
    }

    /**
     * Alasan bahan baku ini tidak boleh dihapus, atau null kalau boleh.
     */
    public function deletionBlockedReason(): ?string
    {
        if ($this->products()->exists()) {
            return "Bahan baku {$this->name} masih dipakai di resep product, jadi tidak dapat dihapus.";
        }

        if ($this->purchaseItems()->exists() || $this->productionItems()->exists() || $this->stockOpnames()->exists()) {
            return "Bahan baku {$this->name} masih dipakai di transaksi atau stok opname, jadi tidak dapat dihapus.";
        }

        return null;
    }
}
