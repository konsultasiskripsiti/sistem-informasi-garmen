<?php

use App\Models\Product;
use App\Models\Production;
use App\Models\Purchase;
use App\Models\RawMaterial;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->owner = User::factory()->create(['name' => 'Owner Utama']);
    $this->owner->assignRole('owner');

    $this->actingAs($this->owner);
});

function makeSupplier(array $attributes = []): Supplier
{
    static $number = 0;
    $number++;

    return Supplier::create([
        'supplier_code' => 'KDS'.$number,
        'name' => 'Supplier '.$number,
        'person_in_charge' => 'Budi',
        'address' => 'Bandung',
        'phone_number' => '0812',
        'is_active' => true,
        ...$attributes,
    ]);
}

function makeRawMaterial(float $quantity = 0): RawMaterial
{
    static $number = 0;
    $number++;

    return RawMaterial::create([
        'raw_material_code' => 'RM'.$number,
        'name' => 'Kain '.$number,
        'unit' => 'Meter',
        'quantity' => $quantity,
    ]);
}

function makeProduct(RawMaterial $rawMaterial, float $perUnit = 2, int $price = 50000, int $stock = 0): Product
{
    $product = Product::create([
        'name' => 'Kemeja',
        'size' => 'M',
        'unit' => 'Pcs',
        'unit_price' => $price,
        'stock_quantity' => $stock,
    ]);
    $product->rawMaterials()->attach($rawMaterial->id, ['quantity' => $perUnit]);

    return $product;
}

function purchasePayload(Supplier $supplier, User $pic, RawMaterial $rawMaterial, float $quantity): array
{
    return [
        'purchase_date' => '2026-12-01',
        'supplier_id' => $supplier->id,
        'person_in_charge_id' => $pic->id,
        'details' => [['raw_material_id' => $rawMaterial->id, 'quantity' => $quantity, 'unit_price' => 1000]],
    ];
}

function productionPayload(Product $product, int $quantity): array
{
    return ['production_date' => '2026-12-02', 'product_id' => $product->id, 'production_quantity' => $quantity];
}

// Kunci JSON seperti yang dihasilkan @js() di Blade (tanda kutip dienkode sebagai \u0022).
function jsKey(string $key): string
{
    $quote = chr(92).'u0022';

    return $quote.$key.$quote.':';
}

function salePayload(array $details, string $buyer = 'Andi'): array
{
    return [
        'invoice_number' => 'INV-001',
        'sale_date' => '2026-12-03',
        'buyer_name' => $buyer,
        'details' => $details,
    ];
}

// --- Sorting ---------------------------------------------------------------

test('list pages can be sorted descending', function () {
    User::factory()->create(['name' => 'Aaa User']);
    User::factory()->create(['name' => 'Zzz User']);

    $this->get('/users?sort=name&direction=desc')->assertOk()->assertSeeInOrder(['Zzz User', 'Owner Utama', 'Aaa User']);
    $this->get('/users?sort=name&direction=asc')->assertOk()->assertSeeInOrder(['Aaa User', 'Owner Utama', 'Zzz User']);
});

// --- Dashboard -------------------------------------------------------------

test('dashboard ignores impossible dates instead of crashing', function () {
    $this->get('/dashboard?date_from=2026-13-45&date_to=2026-02-31')->assertOk();
});

// --- Purchases -------------------------------------------------------------

test('a purchase whose material was already used cannot be deleted', function () {
    $rawMaterial = makeRawMaterial();
    $product = makeProduct($rawMaterial, perUnit: 2);
    $this->post('/purchases', purchasePayload(makeSupplier(), $this->owner, $rawMaterial, 10))->assertSessionHasNoErrors();
    $this->post('/productions', productionPayload($product, 4))->assertSessionHasNoErrors();
    $purchase = Purchase::first();

    $this->delete("/purchases/{$purchase->id}")->assertSessionHas('error');

    expect((float) $rawMaterial->fresh()->quantity)->toBe(2.0);
    expect(Purchase::count())->toBe(1);

    // Setelah produksinya dibatalkan, pembelian boleh dihapus dan stok kembali 0.
    $this->delete('/productions/'.Production::first()->id)->assertSessionMissing('error');
    $this->delete("/purchases/{$purchase->id}")->assertSessionMissing('error');

    expect((float) $rawMaterial->fresh()->quantity)->toBe(0.0);
    expect(Purchase::count())->toBe(0);
});

test('a purchase cannot be reduced below what was already used', function () {
    $rawMaterial = makeRawMaterial();
    $product = makeProduct($rawMaterial, perUnit: 2);
    $supplier = makeSupplier();
    $this->post('/purchases', purchasePayload($supplier, $this->owner, $rawMaterial, 10));
    $this->post('/productions', productionPayload($product, 4)); // pakai 8 m, sisa 2 m
    $purchase = Purchase::first();

    $this->patch("/purchases/{$purchase->id}", purchasePayload($supplier, $this->owner, $rawMaterial, 5))
        ->assertSessionHasErrors('details');
    expect((float) $rawMaterial->fresh()->quantity)->toBe(2.0);
    expect((float) $purchase->items()->first()->quantity)->toBe(10.0);

    $this->patch("/purchases/{$purchase->id}", purchasePayload($supplier, $this->owner, $rawMaterial, 12))
        ->assertSessionHasNoErrors();
    expect((float) $rawMaterial->fresh()->quantity)->toBe(4.0);
});

test('editing a purchase still lists its supplier after it was deactivated', function () {
    $supplier = makeSupplier(['name' => 'Supplier Lama']);
    $this->post('/purchases', purchasePayload($supplier, $this->owner, makeRawMaterial(), 10));
    $supplier->update(['is_active' => false]);

    $this->get('/purchases/'.Purchase::first()->id.'/edit')->assertOk()->assertSee('Supplier Lama');
});

// --- Sales -----------------------------------------------------------------

test('editing a sale keeps the original price of existing items', function () {
    $product = makeProduct(makeRawMaterial(), price: 50000, stock: 10);
    $otherProduct = makeProduct(makeRawMaterial(), price: 20000, stock: 9);
    $this->post('/sales', salePayload([['product_id' => $product->id, 'quantity' => 2]]))->assertSessionHasNoErrors();
    $sale = Sale::first();

    $product->update(['unit_price' => 60000]);

    // Form edit menampilkan harga saat transaksi dan stok termasuk qty penjualan ini.
    $this->get("/sales/{$sale->id}/edit")
        ->assertOk()
        ->assertSee(jsKey('unit_price').'50000,', false)
        ->assertSee(jsKey('stock_quantity').'10}', false);

    $this->patch("/sales/{$sale->id}", salePayload([
        ['product_id' => $product->id, 'quantity' => 2],
        ['product_id' => $otherProduct->id, 'quantity' => 1],
    ], buyer: 'Andi Revisi'))->assertSessionHasNoErrors();

    $sale->refresh();
    expect($sale->buyer_name)->toBe('Andi Revisi');
    expect((int) $sale->items()->where('product_id', $product->id)->first()->unit_price)->toBe(50000);
    expect($sale->total_amount)->toBe(2 * 50000 + 20000);
    expect($product->fresh()->stock_quantity)->toBe(8);
});

test('a sale cannot take more stock than available', function () {
    $product = makeProduct(makeRawMaterial(), stock: 3);

    $this->post('/sales', salePayload([['product_id' => $product->id, 'quantity' => 4]]))->assertSessionHasErrors('details');

    expect($product->fresh()->stock_quantity)->toBe(3);
    expect(Sale::count())->toBe(0);
});

// --- Productions -----------------------------------------------------------

test('editing a production keeps the recipe recorded in the transaction', function () {
    $rawMaterial = makeRawMaterial(100);
    $product = makeProduct($rawMaterial, perUnit: 2);
    $this->post('/productions', productionPayload($product, 5))->assertSessionHasNoErrors(); // pakai 10 m
    $production = Production::first();

    $product->rawMaterials()->updateExistingPivot($rawMaterial->id, ['quantity' => 3]);

    // Form edit menampilkan resep transaksi (2/unit) dan stok termasuk bahan yang dipakai.
    $this->get("/productions/{$production->id}/edit")
        ->assertOk()
        ->assertSee(jsKey('bom_quantity').'2,', false)
        ->assertSee(jsKey('stock').'100}', false);

    $this->patch("/productions/{$production->id}", [...productionPayload($product, 5), 'notes' => 'revisi'])
        ->assertSessionHasNoErrors();

    expect((float) $rawMaterial->fresh()->quantity)->toBe(90.0);
    expect((float) $production->items()->first()->quantity_used)->toBe(10.0);
    expect($product->fresh()->stock_quantity)->toBe(5);
});

test('deleting a production whose output was sold shows an error', function () {
    $product = makeProduct(makeRawMaterial(100), perUnit: 2);
    $this->post('/productions', productionPayload($product, 5));
    $this->post('/sales', salePayload([['product_id' => $product->id, 'quantity' => 3]]));

    $this->delete('/productions/'.Production::first()->id)
        ->assertRedirect(route('productions.index'))
        ->assertSessionHas('error');

    expect(Production::count())->toBe(1);
    expect($product->fresh()->stock_quantity)->toBe(2);
});

// --- Deleting master data --------------------------------------------------

test('master data used by transactions cannot be deleted', function () {
    $rawMaterial = makeRawMaterial();
    $product = makeProduct($rawMaterial, stock: 5);
    $usedSupplier = makeSupplier();
    $unusedSupplier = makeSupplier();
    $staff = User::factory()->create();
    $staff->assignRole('staff');

    $this->post('/purchases', purchasePayload($usedSupplier, $staff, $rawMaterial, 10));
    $this->post('/sales', salePayload([['product_id' => $product->id, 'quantity' => 1]]));

    $this->delete("/suppliers/{$usedSupplier->id}")->assertSessionHas('error');
    $this->delete("/users/{$staff->id}")->assertSessionHas('error');
    $this->delete("/raw-materials/{$rawMaterial->id}")->assertSessionHas('error');
    $this->delete("/products/{$product->id}")->assertSessionHas('error');

    $this->delete('/suppliers', ['supplier_ids' => [$usedSupplier->id, $unusedSupplier->id]])->assertSessionHas('error');

    expect(Supplier::whereKey($usedSupplier->id)->exists())->toBeTrue();
    expect(Supplier::whereKey($unusedSupplier->id)->exists())->toBeFalse();
    expect(User::whereKey($staff->id)->exists())->toBeTrue();
    expect(RawMaterial::whereKey($rawMaterial->id)->exists())->toBeTrue();
    expect(Product::whereKey($product->id)->exists())->toBeTrue();
    expect(Purchase::count())->toBe(1);
    expect(Sale::first()->items()->count())->toBe(1);
});

test('the database itself refuses to delete master data with history', function () {
    $supplier = makeSupplier();
    $this->post('/purchases', purchasePayload($supplier, $this->owner, makeRawMaterial(), 10));

    expect(fn () => $supplier->delete())->toThrow(QueryException::class);
    expect(Purchase::count())->toBe(1);
});

// --- Users, roles and permissions ------------------------------------------

test('the last owner cannot be deleted or lose the owner role', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $this->delete("/users/{$this->owner->id}")->assertSessionHas('error');
    $this->patch("/users/{$this->owner->id}", [
        'name' => $this->owner->name,
        'email' => $this->owner->email,
        'roles' => ['admin'],
    ])->assertSessionHasErrors('roles');

    expect($this->owner->fresh()->hasRole('owner'))->toBeTrue();
});

test('the last owner cannot delete their own account from the profile page', function () {
    $this->delete('/profile', ['password' => 'password'])->assertSessionHasErrorsIn('userDeletion', 'password');

    expect($this->owner->fresh())->not->toBeNull();
});

test('core permissions cannot be deleted or renamed', function () {
    $core = Permission::findByName('users.view');
    $custom = Permission::create(['name' => 'custom.view', 'guard_name' => 'web']);

    $this->delete("/user-permissions/{$core->id}")->assertSessionHas('error');
    $this->patch("/user-permissions/{$core->id}", ['name' => 'users.lihat'])->assertSessionHasErrors('name');
    $this->delete('/user-permissions', ['permission_ids' => [$core->id, $custom->id]])->assertSessionHas('error');

    expect(Permission::whereKey($core->id)->value('name'))->toBe('users.view');
    expect(Permission::whereKey($custom->id)->exists())->toBeFalse();
});

test('the owner role must keep every core permission', function () {
    $owner = Role::findByName('owner');

    $this->patch("/user-roles/{$owner->id}", [
        'name' => 'owner',
        'permissions' => array_values(array_diff(User::CORE_PERMISSIONS, ['users.view'])),
    ])->assertSessionHasErrors('permissions');

    expect($owner->fresh()->hasPermissionTo('users.view'))->toBeTrue();
});

// --- Reports ---------------------------------------------------------------

test('stock report shows the latest stock opname for each item', function () {
    $rawMaterial = makeRawMaterial(10);
    $this->post('/stock-opname/raw-materials', [
        'opname_date' => '2026-12-04 10:00',
        'raw_material_id' => $rawMaterial->id,
        'physical_quantity' => 7,
    ])->assertSessionHasNoErrors();

    $this->get('/reports/view?report_type=raw-material-stocks')
        ->assertOk()
        ->assertSee($rawMaterial->name)
        ->assertSee('-3.00');
});
