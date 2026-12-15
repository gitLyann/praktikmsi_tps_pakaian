<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Seeder idempotent untuk harga standar supplier-produk.
 *
 * Tidak membuat skema baru: memakai tabel master yang sudah ada
 * (suppliers, products, product_suppliers). Aman dijalankan berulang.
 */
class SupplierProductPriceSeeder extends Seeder
{
    private const SUPPLIERS = [
        [
            'code' => 'SUP-001',
            'name' => 'Konveksi Bandung Sentosa',
            'contact_name' => 'Andri Saputra',
            'phone' => '0812-2233-4455',
            'email' => 'sales@sentosa-konveksi.test',
            'address' => 'Jl. Cibadak No. 45',
            'city' => 'Bandung',
            'lead_time_days' => 7,
            'min_order_qty' => 25,
            'rating' => 4.50,
        ],
        [
            'code' => 'SUP-002',
            'name' => 'Konveksi Semarang Abadi',
            'contact_name' => 'Siti Nurhaliza',
            'phone' => '0813-5566-7788',
            'email' => 'order@abadi-semarang.test',
            'address' => 'Jl. Pandanaran No. 88',
            'city' => 'Semarang',
            'lead_time_days' => 5,
            'min_order_qty' => 30,
            'rating' => 4.20,
        ],
        [
            'code' => 'SUP-003',
            'name' => 'Konveksi Jakarta Prima',
            'contact_name' => 'Rudi Hartono',
            'phone' => '0815-8899-0011',
            'email' => 'halo@prima-jakarta.test',
            'address' => 'Jl. Tanah Abang II No. 12',
            'city' => 'Jakarta',
            'lead_time_days' => 3,
            'min_order_qty' => 20,
            'rating' => 4.80,
        ],
        [
            'code' => 'SUP-004',
            'name' => 'Konveksi Surabaya Makmur',
            'contact_name' => 'Dewi Lestari',
            'phone' => '0817-3344-2211',
            'email' => 'cs@makmur-sby.test',
            'address' => 'Jl. Dupak No. 17',
            'city' => 'Surabaya',
            'lead_time_days' => 6,
            'min_order_qty' => 35,
            'rating' => 4.00,
        ],
    ];

    public function run(): void
    {
        $category = Category::firstOrCreate(['name' => 'Pakaian']);
        $this->ensureDemoProducts($category->id);

        $suppliers = $this->seedSuppliers();
        $this->seedProductSuppliers($suppliers);
    }

    private function ensureDemoProducts(int $categoryId): void
    {
        $demo = [
            ['name' => 'Kaos Polos Lengan Pendek', 'type' => 'Kaos', 'size' => 'M', 'color' => 'Hitam', 'price' => 75000, 'stock' => 40],
            ['name' => 'Kemeja Flanel Kotak', 'type' => 'Kemeja', 'size' => 'L', 'color' => 'Merah', 'price' => 150000, 'stock' => 30],
            ['name' => 'Celana Chino Slim Fit', 'type' => 'Celana', 'size' => '32', 'color' => 'Krem', 'price' => 185000, 'stock' => 8],
            ['name' => 'Hoodie Fleece Tebal', 'type' => 'Jaket', 'size' => 'XL', 'color' => 'Navy', 'price' => 220000, 'stock' => 6],
            ['name' => 'Polo Shirt Premium', 'type' => 'Kaos', 'size' => 'L', 'color' => 'Putih', 'price' => 120000, 'stock' => 3],
            ['name' => 'Kaos Oversize Unisex', 'type' => 'Kaos', 'size' => 'XL', 'color' => 'Coklat', 'price' => 95000, 'stock' => 5],
            ['name' => 'Jaket Bomber Parasut', 'type' => 'Jaket', 'size' => 'L', 'color' => 'Hijau', 'price' => 260000, 'stock' => 22],
            ['name' => 'Kemeja Linen Lengan Panjang', 'type' => 'Kemeja', 'size' => 'M', 'color' => 'Putih', 'price' => 175000, 'stock' => 14],
            ['name' => 'Celana Jeans Regular', 'type' => 'Celana', 'size' => '30', 'color' => 'Biru Tua', 'price' => 210000, 'stock' => 10],
            ['name' => 'Sweater Rajut Basic', 'type' => 'Sweater', 'size' => 'M', 'color' => 'Abu-abu', 'price' => 165000, 'stock' => 12],
        ];

        foreach ($demo as $item) {
            Product::query()->firstOrCreate(
                ['name' => $item['name']],
                $item + ['category_id' => $categoryId]
            );
        }
    }

    /**
     * @return Collection<int, Supplier>
     */
    private function seedSuppliers(): Collection
    {
        $suppliers = collect();

        foreach (self::SUPPLIERS as $data) {
            $suppliers->push(Supplier::query()->updateOrCreate(
                ['code' => $data['code']],
                $data + ['is_active' => true]
            ));
        }

        return $suppliers;
    }

    /**
     * @param  Collection<int, Supplier>  $suppliers
     */
    private function seedProductSuppliers(Collection $suppliers): void
    {
        $products = Product::query()->orderBy('id')->get();

        foreach ($products as $product) {
            $offset = max(0, ((int) $product->id) - 1) % max($suppliers->count(), 1);
            $picked = collect();

            for ($i = 0; $i < min(3, $suppliers->count()); $i++) {
                $picked->push($suppliers[($offset + $i) % $suppliers->count()]);
            }

            foreach ($picked->values() as $index => $supplier) {
                $ratio = [0.78, 0.68, 0.58][$index] ?? 0.65;

                ProductSupplier::query()->updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'supplier_id' => $supplier->id,
                    ],
                    [
                        'price' => round(((float) $product->price) * $ratio, 2),
                        'min_order_qty' => $supplier->min_order_qty,
                        'lead_time_days' => $supplier->lead_time_days,
                        'is_preferred' => $index === 0,
                    ]
                );
            }
        }
    }
}
