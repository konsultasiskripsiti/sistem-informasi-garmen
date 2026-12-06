<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * Role inti aplikasi. Role ini tidak boleh dihapus atau diganti namanya.
     */
    public const CORE_ROLES = ['owner', 'admin', 'staff'];

    /**
     * Permission yang dipakai langsung oleh route dan menu. Permission ini tidak
     * boleh dihapus atau diganti namanya, dan role owner harus selalu memilikinya,
     * supaya tidak ada yang terkunci dari aplikasi.
     */
    public const CORE_PERMISSIONS = [
        'dashboard.view',
        'suppliers.view',
        'raw-materials.view',
        'products.view',
        'purchases.view',
        'productions.view',
        'sales.view',
        'stock-opname.view',
        'reports.view',
        'users.view',
        'roles.view',
        'permissions.view',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'person_in_charge_id');
    }

    /**
     * Apakah user ini satu-satunya pemegang role owner.
     */
    public function isLastOwner(): bool
    {
        return $this->hasRole('owner')
            && static::query()->role('owner')->whereKeyNot($this->id)->doesntExist();
    }

    /**
     * Alasan user ini tidak boleh dihapus, atau null kalau boleh. User yang masih
     * tercatat di transaksi tidak dihapus supaya riwayatnya tidak ikut hilang.
     */
    public function deletionBlockedReason(): ?string
    {
        if ($this->isLastOwner()) {
            return "User {$this->name} adalah satu-satunya owner dan tidak dapat dihapus.";
        }

        $isUsed = $this->purchases()->exists()
            || RawMaterialStockOpname::query()->where('person_in_charge_id', $this->id)->exists()
            || ProductStockOpname::query()->where('person_in_charge_id', $this->id)->exists();

        if ($isUsed) {
            return "User {$this->name} masih tercatat sebagai PIC pembelian atau stok opname, jadi tidak dapat dihapus. Cabut semua role-nya untuk menonaktifkan akses.";
        }

        return null;
    }
}
