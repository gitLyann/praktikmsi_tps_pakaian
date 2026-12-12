<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\DssCriterion;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class DssSeeder extends Seeder
{
    /**
     * Master data pemasok.
     * Nilai lead time dan minimum order dipakai DSS untuk menghitung
     * safety stock, reorder point, dan pembulatan jumlah pemesanan.
     */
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
            'min_order_qty' => 50,
            'rating' => 4.20,
        ],
        [
            'code' => 'SUP-003',
            'name' => 'Garment Surabaya Jaya',
            'contact_name' => 'Budi Hartono',
            'phone' => '0815-8899-0011',
            'email' => 'cs@surabaya-jaya.test',
            'address' => 'Jl. Rungkut Industri No. 12',
            'city' => 'Surabaya',
            'lead_time_days' => 10,
            'min_order_qty' => 20,
            'rating' => 4.00,
        ],
        [
            'code' => 'SUP-004',
            'name' => 'Textile Solo Mandiri',
            'contact_name' => 'Rina Wulandari',
            'phone' => '0821-3344-5566',
            'email' => 'manager@solo-mandiri.test',
            'address' => 'Jl. Slamet Riyadi No. 201',
            'city' => 'Solo',
            'lead_time_days' => 4,
            'min_order_qty' => 30,
            'rating' => 4.70,
        ],
    ];

    /**
     * Kriteria AHP/SAW standar untuk pemilihan pemasok pakaian.
     * - Bobot adalah bobot acuan (dipakai langsung oleh SAW); total = 1.0000.
     * - `type` menentukan arah normalisasi: cost (lebih kecil lebih baik) /
     *   benefit (lebih besar lebih baik).
     */
    private const CRITERIA = [
        [
            'code' => 'harga',
            'name' => 'Harga',
            'description' => 'Harga beli per unit dari pemasok. Kriteria cost: semakin murah semakin baik.',
            'type' => 'cost',
            'weight' => 0.30,
            'sort_order' => 1,
        ],
        [
            'code' => 'kualitas',
            'name' => 'Kualitas Produk',
            'description' => 'Mutu bahan/jahitan dan tingkat kecacatan. Kriteria benefit.',
            'type' => 'benefit',
            'weight' => 0.25,
            'sort_order' => 2,
        ],
        [
            'code' => 'lead_time',
            'name' => 'Lead Time',
            'description' => 'Waktu pengiriman dari pemesanan sampai barang diterima (hari). Kriteria cost.',
            'type' => 'cost',
            'weight' => 0.18,
            'sort_order' => 3,
        ],
        [
            'code' => 'reputasi',
            'name' => 'Reputasi Pemasok',
            'description' => 'Rekam jejak ketepatan pengiriman dan konsistensi. Kriteria benefit.',
            'type' => 'benefit',
            'weight' => 0.12,
            'sort_order' => 4,
        ],
        [
            'code' => 'moq',
            'name' => 'Minimum Order',
            'description' => 'Minimum pembelian per order. Kriteria cost: semakin kecil semakin baik.',
            'type' => 'cost',
            'weight' => 0.08,
            'sort_order' => 5,
        ],
        [
            'code' => 'layanan',
            'name' => 'Layanan & Dukungan',
            'description' => 'Kecepatan respon dan layanan purna jual. Kriteria benefit.',
            'type' => 'benefit',
            'weight' => 0.07,
            'sort_order' => 6,
        ],
    ];

    /**
     * Seeder data dasar DSS: pemasok, penawaran produk, dan kriteria SAW.
     *
     * Idempoten: dijalankan berkali-kali tidak menggandakan data.
     */
    public function run(): void
    {
        $this->ensureDemoProducts();

        $suppliers = $this->seedSuppliers();
        $this->seedProductSuppliers($suppliers);
        $this->seedCriteria();
    }

    /**
     * Membuat produk contoh bila tabel produk masih kosong.
     */
    private function ensureDemoProducts(): void
    {
        if (Product::query()->exists()) {
            return;
        }

        $category = Category::firstOrCreate(['name' => 'Kaos']);

        $demo = [
            ['name' => 'Kemeja Hitam Polos', 'type' => 'Kemeja', 'size' => 'M', 'color' => 'Hitam', 'price' => 150000, 'stock' => 24],
            ['name' => 'Kaos Polos Navy', 'type' => 'Kaos', 'size' => 'L', 'color' => 'Navy', 'price' => 75000, 'stock' => 40],
            ['name' => 'Jeans Modern Slim', 'type' => 'Celana', 'size' => '32', 'color' => 'Biru', 'price' => 180000, 'stock' => 18],
        ];

        foreach ($demo as $item) {
            Product::firstOrCreate(
                ['name' => $item['name']],
                array_merge($item, ['category_id' => $category->id])
            );
        }
    }

    /**
     * Menyimpan master pemasok.
     *
     * @return Collection<int, Supplier>
     */
    private function seedSuppliers(): Collection
    {
        $collection = collect();

        foreach (self::SUPPLIERS as $data) {
            $collection->push(Supplier::updateOrCreate(
                ['code' => $data['code']],
                array_merge($data, ['is_active' => true])
            ));
        }

        return $collection;
    }

    /**
     * Menghubungkan setiap produk dengan 2-3 pemasok beserta harga belinya.
     *
     * @param  Collection<int, Supplier>  $suppliers
     */
    private function seedProductSuppliers(Collection $suppliers): void
    {
        $products = Product::orderBy('id')->get();

        foreach ($products as $product) {
            $offset = ($product->id - 1) % max($suppliers->count(), 1);
            $picked = collect();

            for ($i = 0; $i < min(3, $suppliers->count()); $i++) {
                $picked->push($suppliers[($offset + $i) % $suppliers->count()]);
            }

            foreach ($picked->values() as $index => $supplier) {
                $ratio = [0.78, 0.68, 0.58][$index] ?? 0.65;

                ProductSupplier::updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'supplier_id' => $supplier->id,
                    ],
                    [
                        'price' => round($product->price * $ratio, 2),
                        'min_order_qty' => $supplier->min_order_qty,
                        'lead_time_days' => $supplier->lead_time_days,
                        'is_preferred' => $index === 0,
                        'notes' => null,
                    ]
                );
            }
        }
    }

    /**
     * Menyimpan kriteria SAW beserta bobot (total 1.0000).
     */
    private function seedCriteria(): void
    {
        foreach (self::CRITERIA as $data) {
            DssCriterion::updateOrCreate(
                ['code' => $data['code']],
                array_merge($data, ['is_active' => true])
            );
        }
    }
}
