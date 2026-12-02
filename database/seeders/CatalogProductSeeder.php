<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\RestockRequest;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CatalogProductSeeder extends Seeder
{
    /**
     * Seed katalog produk dummy yang lengkap: produk, gambar, relasi pemasok,
     * dan riwayat restock approved yang dibagi rata ke beberapa staff.
     *
     * Idempoten: aman dijalankan berulang. Produk existing tidak diubah
     * selain mengisi kolom image jika masih kosong.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $categories = Category::query()->whereIn('name', ['Atasan', 'Celana', 'Outer', 'Bahan kain', 'Aksesori'])
                ->get()->keyBy('name');
            $suppliers = Supplier::query()->where('is_active', true)->orderBy('id')->get()->values();
            $employees = Employee::query()->orderBy('id')->get()->values();

            if ($categories->count() < 5 || $suppliers->isEmpty() || $employees->isEmpty()) {
                $this->command?->warn('CatalogProductSeeder dilewati: kategori/supplier/employee belum lengkap.');

                return;
            }

            $this->seedExistingImages();
            $this->seedCatalogProducts($categories, $suppliers, $employees);
        });
    }

    private function seedExistingImages(): void
    {
        $images = [
            'Jeans Modern' => 'seed-jeans-modern',
            'Gaul Totebag' => 'seed-gaul-totebag',
            'Flanel outer pria' => 'seed-flanel-outer-pria',
            'Jeans Cutbray' => 'seed-jeans-cutbray',
            'Produk Demo EIS' => 'seed-produk-demo-eis',
        ];

        foreach ($images as $name => $base) {
            $image = $this->resolveSeedImage($base);
            if ($image === null) {
                continue;
            }

            Product::query()->where('name', $name)
                ->where(function ($q) {
                    $q->whereNull('image')->orWhere('image', '');
                })
                ->update(['image' => $image]);
        }
    }

    /**
     * @param  Collection<string, Category>  $categories
     * @param  Collection<int, Supplier>  $suppliers
     * @param  Collection<int, Employee>  $employees
     */
    private function seedCatalogProducts($categories, $suppliers, $employees): void
    {
        $items = $this->catalogItems();
        foreach ($items as $index => $item) {
            $category = $categories[$item['category']];
            $image = $this->resolveSeedImage($item['image_base']) ?? ('images/produk/'.$item['image_base'].'.jpg');

            $product = Product::updateOrCreate(
                ['name' => $item['name']],
                [
                    'category_id' => $category->id,
                    'name' => $item['name'],
                    'type' => $item['type'],
                    'size' => $item['size'],
                    'color' => $item['color'],
                    'image' => $image,
                    'description' => $item['description'],
                    'price' => $item['price'],
                    'stock' => $item['stock'],
                ]
            );

            $supplier = $suppliers[$index % $suppliers->count()];
            $supplier2 = $suppliers[($index + 2) % $suppliers->count()];
            $this->upsertOffer($product, $supplier, $item['price'], true, $index);
            $this->upsertOffer($product, $supplier2, $item['price'], false, $index + 1);

            $employee = $employees[$index % $employees->count()];
            $qty = max(10, (int) round($item['stock'] * 0.6));
            $catatan = '[SEED KATALOG] Diterima oleh '.$employee->name.' dari '.$supplier->name.' untuk pengisian stok katalog.';
            RestockRequest::query()->firstOrCreate(
                ['product_id' => $product->id, 'employee_id' => $employee->id, 'catatan' => $catatan],
                [
                    'product_id' => $product->id,
                    'employee_id' => $employee->id,
                    'supplier_id' => $supplier->id,
                    'jumlah_restock' => $qty,
                    'status' => 'approved',
                    'catatan' => $catatan,
                ]
            );
        }
    }

    private function upsertOffer(Product $product, Supplier $supplier, float $sellPrice, bool $preferred, int $seed): void
    {
        $ratio = $preferred ? 0.62 : 0.70;
        ProductSupplier::updateOrCreate(
            ['product_id' => $product->id, 'supplier_id' => $supplier->id],
            [
                'price' => round($sellPrice * $ratio, 2),
                'min_order_qty' => $supplier->min_order_qty ?? (10 + ($seed % 3) * 5),
                'lead_time_days' => $supplier->lead_time_days ?? (3 + ($seed % 5)),
                'is_preferred' => $preferred,
                'notes' => $preferred ? 'Pemasok utama katalog seed.' : 'Pemasok alternatif katalog seed.',
            ]
        );
    }

    private function resolveSeedImage(string $base): ?string
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $relative = 'images/produk/'.$base.'.'.$ext;
            if (is_file(public_path($relative))) {
                return $relative;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function catalogItems(): array
    {
        return [
            // ATASAN (8)
            ['category' => 'Atasan', 'name' => 'Kemeja Linen Putih', 'type' => 'Kemeja', 'size' => 'L', 'color' => 'Putih', 'price' => 185000, 'stock' => 32, 'image_base' => 'seed-kemeja-linen-putih', 'description' => 'Kemeja linen lengan panjang warna putih, adem dan rapi untuk kerja atau acara santai.'],
            ['category' => 'Atasan', 'name' => 'Kaos Oversize Hitam', 'type' => 'Kaos', 'size' => 'XL', 'color' => 'Hitam', 'price' => 99000, 'stock' => 48, 'image_base' => 'seed-kaos-oversize-hitam', 'description' => 'Kaos oversize cotton combed warna hitam dengan potongan santai dan nyaman dipakai harian.'],
            ['category' => 'Atasan', 'name' => 'Blouse Satin Cream', 'type' => 'Blouse', 'size' => 'M', 'color' => 'Cream', 'price' => 165000, 'stock' => 27, 'image_base' => 'seed-blouse-satin-cream', 'description' => 'Blouse satin warna cream dengan jatuh elegan, cocok untuk tampilan feminin dan formal ringan.'],
            ['category' => 'Atasan', 'name' => 'Kemeja Flanel Merah', 'type' => 'Kemeja', 'size' => 'L', 'color' => 'Merah', 'price' => 175000, 'stock' => 24, 'image_base' => 'seed-kemeja-flanel-merah', 'description' => 'Kemeja flanel kotak merah yang hangat, cocok untuk gaya kasual dan outer ringan.'],
            ['category' => 'Atasan', 'name' => 'Kaos Polo Navy', 'type' => 'Polo', 'size' => 'M', 'color' => 'Navy', 'price' => 129000, 'stock' => 36, 'image_base' => 'seed-kaos-polo-navy', 'description' => 'Kaos polo warna navy dengan kerah rapi, bahan breathable untuk aktivitas harian.'],
            ['category' => 'Atasan', 'name' => 'Sweater Rajut Abu', 'type' => 'Sweater', 'size' => 'L', 'color' => 'Abu-abu', 'price' => 199000, 'stock' => 20, 'image_base' => 'seed-sweater-rajut-abu', 'description' => 'Sweater rajut abu-abu lembut dengan tekstur hangat untuk cuaca dingin atau ruang ber-AC.'],
            ['category' => 'Atasan', 'name' => 'Kemeja Batik Cokelat', 'type' => 'Kemeja', 'size' => 'M', 'color' => 'Cokelat', 'price' => 210000, 'stock' => 18, 'image_base' => 'seed-kemeja-batik-cokelat', 'description' => 'Kemeja batik motif cokelat elegan, cocok untuk acara formal maupun semi-formal.'],
            ['category' => 'Atasan', 'name' => 'Tank Top Rib Hijau', 'type' => 'Tank Top', 'size' => 'S', 'color' => 'Hijau', 'price' => 79000, 'stock' => 40, 'image_base' => 'seed-tank-top-rib-hijau', 'description' => 'Tank top rib warna hijau dengan bahan stretch nyaman, cocok sebagai inner atau outfit santai.'],

            // CELANA (8)
            ['category' => 'Celana', 'name' => 'Celana Chino Beige', 'type' => 'Chino', 'size' => '32', 'color' => 'Beige', 'price' => 189000, 'stock' => 30, 'image_base' => 'seed-celana-chino-beige', 'description' => 'Celana chino beige dengan potongan slim fit, nyaman untuk kerja dan kegiatan kasual.'],
            ['category' => 'Celana', 'name' => 'Celana Jeans Biru Tua', 'type' => 'Jeans', 'size' => '32', 'color' => 'Biru Tua', 'price' => 220000, 'stock' => 34, 'image_base' => 'seed-celana-jeans-biru-tua', 'description' => 'Jeans denim biru tua potongan regular, kuat dan mudah dipadukan dengan berbagai atasan.'],
            ['category' => 'Celana', 'name' => 'Celana Kulot Hitam', 'type' => 'Kulot', 'size' => 'L', 'color' => 'Hitam', 'price' => 159000, 'stock' => 26, 'image_base' => 'seed-celana-kulot-hitam', 'description' => 'Celana kulot hitam berbahan jatuh, memberi siluet longgar yang nyaman dan stylish.'],
            ['category' => 'Celana', 'name' => 'Celana Jogger Abu', 'type' => 'Jogger', 'size' => 'M', 'color' => 'Abu-abu', 'price' => 145000, 'stock' => 38, 'image_base' => 'seed-celana-jogger-abu', 'description' => 'Celana jogger abu-abu dengan pinggang elastis, cocok untuk aktivitas santai dan olahraga ringan.'],
            ['category' => 'Celana', 'name' => 'Celana Pendek Kargo Hijau', 'type' => 'Cargo', 'size' => 'L', 'color' => 'Hijau', 'price' => 135000, 'stock' => 29, 'image_base' => 'seed-celana-pendek-kargo-hijau', 'description' => 'Celana pendek kargo hijau dengan kantong fungsional, praktis untuk kegiatan outdoor.'],
            ['category' => 'Celana', 'name' => 'Celana Formal Hitam', 'type' => 'Formal', 'size' => '32', 'color' => 'Hitam', 'price' => 210000, 'stock' => 22, 'image_base' => 'seed-celana-formal-hitam', 'description' => 'Celana formal hitam potongan rapi, ideal untuk kantor, presentasi, dan acara resmi.'],
            ['category' => 'Celana', 'name' => 'Celana Linen Putih', 'type' => 'Linen', 'size' => 'M', 'color' => 'Putih', 'price' => 175000, 'stock' => 25, 'image_base' => 'seed-celana-linen-putih', 'description' => 'Celana linen putih ringan dan adem, cocok untuk gaya santai musim panas.'],
            ['category' => 'Celana', 'name' => 'Celana Training Navy', 'type' => 'Training', 'size' => 'L', 'color' => 'Navy', 'price' => 125000, 'stock' => 33, 'image_base' => 'seed-celana-training-navy', 'description' => 'Celana training navy bahan stretch, nyaman untuk olahraga maupun aktivitas harian.'],

            // OUTER (8)
            ['category' => 'Outer', 'name' => 'Jaket Denim Biru', 'type' => 'Jaket', 'size' => 'L', 'color' => 'Biru', 'price' => 275000, 'stock' => 21, 'image_base' => 'seed-jaket-denim-biru', 'description' => 'Jaket denim biru klasik dengan kancing depan, mudah dipadukan untuk gaya kasual.'],
            ['category' => 'Outer', 'name' => 'Hoodie Zip Hitam', 'type' => 'Hoodie', 'size' => 'XL', 'color' => 'Hitam', 'price' => 245000, 'stock' => 28, 'image_base' => 'seed-hoodie-zip-hitam', 'description' => 'Hoodie zip hitam berbahan fleece lembut, hangat dan nyaman untuk sehari-hari.'],
            ['category' => 'Outer', 'name' => 'Cardigan Rajut Cream', 'type' => 'Cardigan', 'size' => 'M', 'color' => 'Cream', 'price' => 225000, 'stock' => 19, 'image_base' => 'seed-cardigan-rajut-cream', 'description' => 'Cardigan rajut cream dengan tekstur lembut, memberi kesan hangat dan rapi.'],
            ['category' => 'Outer', 'name' => 'Jaket Bomber Hijau Army', 'type' => 'Bomber', 'size' => 'L', 'color' => 'Hijau Army', 'price' => 289000, 'stock' => 17, 'image_base' => 'seed-jaket-bomber-hijau-army', 'description' => 'Jaket bomber hijau army dengan resleting kuat dan fit modern untuk tampilan streetwear.'],
            ['category' => 'Outer', 'name' => 'Blazer Formal Abu', 'type' => 'Blazer', 'size' => 'L', 'color' => 'Abu-abu', 'price' => 350000, 'stock' => 15, 'image_base' => 'seed-blazer-formal-abu', 'description' => 'Blazer formal abu-abu dengan potongan tailored, cocok untuk meeting dan acara profesional.'],
            ['category' => 'Outer', 'name' => 'Vest Puffer Navy', 'type' => 'Vest', 'size' => 'M', 'color' => 'Navy', 'price' => 235000, 'stock' => 20, 'image_base' => 'seed-vest-puffer-navy', 'description' => 'Vest puffer navy ringan dan hangat, ideal sebagai layer tambahan saat cuaca sejuk.'],
            ['category' => 'Outer', 'name' => 'Coach Jacket Cokelat', 'type' => 'Jaket', 'size' => 'L', 'color' => 'Cokelat', 'price' => 265000, 'stock' => 16, 'image_base' => 'seed-coach-jacket-cokelat', 'description' => 'Coach jacket cokelat dengan kancing snap, tampilan kasual yang bersih dan fungsional.'],
            ['category' => 'Outer', 'name' => 'Kimono Outer Motif Hitam', 'type' => 'Kimono', 'size' => 'All Size', 'color' => 'Hitam', 'price' => 195000, 'stock' => 23, 'image_base' => 'seed-kimono-outer-motif-hitam', 'description' => 'Kimono outer motif hitam dengan bahan jatuh, cocok untuk layer outfit kasual maupun semi-formal.'],

            // BAHAN KAIN (8)
            ['category' => 'Bahan kain', 'name' => 'Kain Katun Combed Putih', 'type' => 'Katun', 'size' => 'per meter', 'color' => 'Putih', 'price' => 45000, 'stock' => 60, 'image_base' => 'seed-kain-katun-combed-putih', 'description' => 'Kain katun combed putih per meter, halus dan adem untuk kaos atau kemeja.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Linen Natural Beige', 'type' => 'Linen', 'size' => 'per meter', 'color' => 'Beige', 'price' => 65000, 'stock' => 42, 'image_base' => 'seed-kain-linen-natural-beige', 'description' => 'Kain linen natural beige per meter dengan tekstur alami, cocok untuk kemeja dan dress santai.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Denim Indigo', 'type' => 'Denim', 'size' => 'per meter', 'color' => 'Indigo', 'price' => 75000, 'stock' => 38, 'image_base' => 'seed-kain-denim-indigo', 'description' => 'Kain denim indigo tebal per meter, kuat untuk jaket, celana, atau tas.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Rayon Motif Bunga', 'type' => 'Rayon', 'size' => 'per meter', 'color' => 'Merah', 'price' => 55000, 'stock' => 45, 'image_base' => 'seed-kain-rayon-motif-bunga', 'description' => 'Kain rayon motif bunga merah per meter, jatuh dan nyaman untuk blouse atau dress.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Wool Abu', 'type' => 'Wool', 'size' => 'per meter', 'color' => 'Abu-abu', 'price' => 120000, 'stock' => 25, 'image_base' => 'seed-kain-wool-abu', 'description' => 'Kain wool abu-abu per meter, hangat dan cocok untuk blazer, jas, atau outer musim dingin.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Batik Tulis Cokelat', 'type' => 'Batik', 'size' => 'per meter', 'color' => 'Cokelat', 'price' => 150000, 'stock' => 20, 'image_base' => 'seed-kain-batik-tulis-cokelat', 'description' => 'Kain batik tulis cokelat per meter dengan motif klasik, cocok untuk busana formal etnik.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Satin Hitam', 'type' => 'Satin', 'size' => 'per meter', 'color' => 'Hitam', 'price' => 70000, 'stock' => 35, 'image_base' => 'seed-kain-satin-hitam', 'description' => 'Kain satin hitam per meter dengan permukaan mengkilap elegan untuk dress dan blouse.'],
            ['category' => 'Bahan kain', 'name' => 'Kain Flanel Kotak Biru', 'type' => 'Flanel', 'size' => 'per meter', 'color' => 'Biru', 'price' => 60000, 'stock' => 40, 'image_base' => 'seed-kain-flanel-kotak-biru', 'description' => 'Kain flanel kotak biru per meter, hangat dan cocok untuk kemeja kasual.'],

            // AKSESORI (8)
            ['category' => 'Aksesori', 'name' => 'Topi Baseball Hitam', 'type' => 'Topi', 'size' => 'All Size', 'color' => 'Hitam', 'price' => 85000, 'stock' => 50, 'image_base' => 'seed-topi-baseball-hitam', 'description' => 'Topi baseball hitam dengan adjustable strap, cocok untuk gaya kasual harian.'],
            ['category' => 'Aksesori', 'name' => 'Tas Selempang Kulit Cokelat', 'type' => 'Tas', 'size' => 'M', 'color' => 'Cokelat', 'price' => 245000, 'stock' => 22, 'image_base' => 'seed-tas-selempang-kulit-cokelat', 'description' => 'Tas selempang kulit sintetis cokelat dengan kompartemen rapi untuk kebutuhan harian.'],
            ['category' => 'Aksesori', 'name' => 'Ikat Pinggang Kulit Hitam', 'type' => 'Sabuk', 'size' => 'All Size', 'color' => 'Hitam', 'price' => 95000, 'stock' => 44, 'image_base' => 'seed-ikat-pinggang-kulit-hitam', 'description' => 'Ikat pinggang kulit hitam dengan buckle metal, cocok untuk formal maupun kasual.'],
            ['category' => 'Aksesori', 'name' => 'Syal Rajut Abu', 'type' => 'Syal', 'size' => 'All Size', 'color' => 'Abu-abu', 'price' => 75000, 'stock' => 37, 'image_base' => 'seed-syal-rajut-abu', 'description' => 'Syal rajut abu-abu lembut dan hangat, aksesori nyaman untuk cuaca sejuk.'],
            ['category' => 'Aksesori', 'name' => 'Dompet Kulit Cokelat Tua', 'type' => 'Dompet', 'size' => 'S', 'color' => 'Cokelat Tua', 'price' => 135000, 'stock' => 31, 'image_base' => 'seed-dompet-kulit-cokelat-tua', 'description' => 'Dompet kulit cokelat tua dengan slot kartu dan uang yang praktis.'],
            ['category' => 'Aksesori', 'name' => 'Kacamata Hitam Kotak', 'type' => 'Kacamata', 'size' => 'All Size', 'color' => 'Hitam', 'price' => 110000, 'stock' => 28, 'image_base' => 'seed-kacamata-hitam-kotak', 'description' => 'Kacamata hitam frame kotak warna hitam, melindungi mata sekaligus menunjang gaya.'],
            ['category' => 'Aksesori', 'name' => 'Jam Tangan Kanvas Navy', 'type' => 'Jam Tangan', 'size' => 'All Size', 'color' => 'Navy', 'price' => 320000, 'stock' => 18, 'image_base' => 'seed-jam-tangan-kanvas-navy', 'description' => 'Jam tangan strap kanvas navy dengan dial minimalis, cocok untuk pemakaian harian.'],
            ['category' => 'Aksesori', 'name' => 'Kaos Kaki Motif Putih', 'type' => 'Kaos Kaki', 'size' => 'All Size', 'color' => 'Putih', 'price' => 35000, 'stock' => 80, 'image_base' => 'seed-kaos-kaki-motif-putih', 'description' => 'Kaos kaki motif putih bahan katun lembut, nyaman dipakai sepanjang hari.'],
        ];
    }
}
