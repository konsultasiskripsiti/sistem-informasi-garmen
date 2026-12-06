<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Foreign key dari transaksi ke data master: [tabel => [kolom => tabel referensi]].
     *
     * Sebelumnya semua memakai cascadeOnDelete, sehingga menghapus supplier, user,
     * bahan baku, atau product ikut menghapus riwayat transaksinya tanpa
     * mengoreksi stok. Dengan restrict, database menolak penghapusan itu.
     * Relasi induk ke detail (mis. purchases -> purchase_items) dan resep
     * product (product_raw_material) tetap cascade.
     */
    private const FOREIGN_KEYS = [
        'purchases' => ['supplier_id' => 'suppliers', 'person_in_charge_id' => 'users'],
        'purchase_items' => ['raw_material_id' => 'raw_materials'],
        'productions' => ['product_id' => 'products'],
        'production_items' => ['raw_material_id' => 'raw_materials'],
        'sale_items' => ['product_id' => 'products'],
        'raw_material_stock_opnames' => ['raw_material_id' => 'raw_materials', 'person_in_charge_id' => 'users'],
        'product_stock_opnames' => ['product_id' => 'products', 'person_in_charge_id' => 'users'],
    ];

    public function up(): void
    {
        $this->setOnDelete('restrict');
    }

    public function down(): void
    {
        $this->setOnDelete('cascade');
    }

    private function setOnDelete(string $action): void
    {
        foreach (self::FOREIGN_KEYS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $action) {
                foreach ($columns as $column => $referencedTable) {
                    $blueprint->dropForeign([$column]);
                    $blueprint->foreign($column)->references('id')->on($referencedTable)->onDelete($action);
                }
            });
        }
    }
};
