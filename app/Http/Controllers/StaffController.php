<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DssRun;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\RestockRequest;
use App\Models\Supplier;
use App\Services\RestockRecommendationService;
use App\Support\HandlesProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    use HandlesProductImage;

    // Menampilkan halaman dashboard staff beserta data produk dan riwayat restock
    public function index()
    {
        $criticalThreshold = 5;

        $products = Product::with(['category', 'productSuppliers.supplier'])->orderBy('id')->get();
        $topProducts = $products->take(5);
        $categories = Category::orderBy('name')->get();

        // Pemasok aktif untuk dropdown pada form pengajuan restock dan
        // form tambah master produk.
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();

        $totalProduk = $products->count();
        $stokKritis = $products->where('stock', '<=', $criticalThreshold)->count();
        $restockPending = RestockRequest::where('status', 'pending')->count();

        // Saran jumlah restock per produk (untuk pintasan Monitoring Stok).
        $restockSuggestions = app(RestockRecommendationService::class)->analyze(
            $products,
            RestockRecommendationService::ANALYSIS_DAYS,
            $this->latestSupplierRanking()
        )['items']->mapWithKeys(fn ($item) => [
            $item['product']->id => [
                'recommended_qty' => max(1, (int) $item['recommended_qty']),
                'recommended_supplier_id' => $item['supplier']?->id,
                'needs_restock' => (bool) $item['needs_restock'],
            ],
        ]);

        $recentRestocks = RestockRequest::with(['product', 'employee'])
            ->latest()
            ->take(5)
            ->get();

        $pendingRestocks = RestockRequest::with(['product', 'employee'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        $allRestocks = RestockRequest::with(['product', 'employee'])
            ->latest()
            ->get();

        $restockRequests = $allRestocks;

        // Audit trail "Riwayat Stok": gabungkan dua jenis aktivitas stok di satu daftar,
        // yaitu pendaftaran master produk baru dan pengajuan restock, lalu urutkan dari terbaru.
        $riwayatStok = collect()
            ->merge($allRestocks->map(fn ($req) => [
                'tanggal' => $req->created_at ?? $req->updated_at,
                'tipe' => 'Pengajuan Restock',
                'produk' => $req->product->name ?? 'Produk N/A',
                'jumlah' => $req->jumlah_restock,
                'status' => $req->status,
                'keterangan' => $req->catatan ?? '-',
            ]))
            ->merge($products->map(fn ($product) => [
                'tanggal' => $product->created_at ?? $product->updated_at,
                'tipe' => 'Produk Baru',
                'produk' => $product->name,
                'jumlah' => null,
                'status' => 'terdaftar',
                'keterangan' => 'Master Data Terdaftar ('.$product->stock.' Pcs)',
            ]))
            // Record tanpa timestamp sama sekali diletakkan di akhir daftar
            ->sortByDesc(fn ($row) => $row['tanggal']?->getTimestamp() ?? 0)
            ->values();

        return view('staff.dashboard', compact(
            'products',
            'topProducts',
            'categories',
            'suppliers',
            'restockRequests',
            'recentRestocks',
            'pendingRestocks',
            'allRestocks',
            'riwayatStok',
            'restockSuggestions',
            'totalProduk',
            'stokKritis',
            'restockPending',
            'criticalThreshold'
        ));
    }

    // Menyimpan produk baru ke tabel products (Monitoring Stok - Staff)
    public function storeProduct(Request $request)
    {
        // Hanya Staff (dan Admin) yang boleh menambah produk.
        abort_unless(in_array(Auth::user()->role, ['staff', 'admin'], true), 403);

        // Stok sengaja tidak diambil dari request: produk baru selalu didaftarkan dengan stok 0.
        // Pengisian stok fisik dilakukan lewat pengajuan restock setelah produk tersimpan.
        $data = $request->validate([
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:100',
            'type' => 'nullable|string|max:50',
            'size' => 'nullable|string|max:10',
            'color' => 'nullable|string|max:30',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'description' => 'nullable|string|max:2000',
            'price' => 'required|numeric|min:0',
            'supplier_id' => [
                'nullable',
                'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'supplier_price' => 'nullable|numeric|min:0',
            'supplier_lead_time_days' => 'nullable|integer|min:1|max:60',
            'supplier_min_order_qty' => 'nullable|integer|min:1',
        ]);

        // Foto produk disimpan ke public/images/produk supaya bisa langsung diakses tanpa storage:link
        $data['image'] = $this->storeProductImage($request->file('image'));

        $product = DB::transaction(function () use ($data) {
            // Kategori boleh dipilih dari datalist atau diketik bebas,
            // sehingga otomatis dibuatkan apabila belum ada di database
            $category = Category::firstOrCreate(['name' => trim($data['category'])]);

            $product = Product::create([
                'category_id' => $category->id,
                'name' => $data['name'],
                'type' => $data['type'] ?? null,
                'size' => $data['size'] ?? null,
                'color' => $data['color'] ?? null,
                'image' => $data['image'] ?? null,
                'description' => $data['description'] ?? null,
                'price' => $data['price'],
                'stock' => 0,
            ]);

            // Relasi pemasok (harga beli, lead time, minimal order) disimpan di
            // tabel product_suppliers dan dipakai analisis DSS.
            $this->syncSupplierOffer($product, $data);

            return $product;
        });

        // Form Tambah Master Produk Baru berada di section Pengajuan Restock, jadi kembalikan ke sana
        // dengan ?produk=<id> agar produk baru otomatis terpilih di dropdown "Pilih Produk".
        return redirect()
            ->to(route('staff.dashboard').'?produk='.$product->id.'#pengajuan-restock')
            ->with('success', 'Produk baru berhasil ditambahkan: '.$product->name
            .'. Stok awal 0, silakan ajukan restock untuk mengisi stok fisik.');
    }

    // Memperbarui master produk yang sudah ada (Monitoring Stok - Staff)
    public function updateProduct(Request $request, Product $product)
    {
        // Saat ini belum ada middleware role, jadi pengecekan dilakukan langsung di controller.
        abort_unless(in_array(Auth::user()->role, ['staff', 'admin'], true), 403);

        $data = $request->validate([
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:100',
            'type' => 'nullable|string|max:50',
            'size' => 'nullable|string|max:10',
            'color' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:2000',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_image' => 'nullable|boolean',
            'price' => 'required|numeric|min:0',
        ]);

        // Stok tidak bisa diubah dari form ini: perubahan stok hanya lewat pengajuan restock.
        $category = Category::firstOrCreate(['name' => trim($data['category'])]);

        $product->update([
            'category_id' => $category->id,
            'name' => $data['name'],
            'type' => $data['type'] ?? null,
            'size' => $data['size'] ?? null,
            'color' => $data['color'] ?? null,
            'description' => $data['description'] ?? null,
            'image' => $this->syncProductImage(
                $request->file('image'),
                $product->image,
                $request->boolean('remove_image')
            ),
            'price' => $data['price'],
        ]);

        return redirect()
            ->to(route('staff.dashboard').'#monitoring-stok')
            ->with('success', 'Produk berhasil diperbarui: '.$product->name.'.');
    }

    /**
     * Data pendukung form restock: pemasok yang menjual produk + harga standar,
     * rekomendasi supplier (SAW DSS -> is_preferred -> harga terendah), dan
     * jumlah saran dari RestockRecommendationService.
     */
    public function restockOptions(Product $product): JsonResponse
    {
        $offers = ProductSupplier::query()
            ->with('supplier:id,name,code,lead_time_days,min_order_qty,is_active')
            ->where('product_id', $product->id)
            ->whereHas('supplier', fn ($q) => $q->where('is_active', true))
            ->get();

        $ranking = $this->latestSupplierRanking();
        $recommendation = app(RestockRecommendationService::class)->analyze(
            Product::query()->whereKey($product->id)->with('productSuppliers.supplier')->get(),
            RestockRecommendationService::ANALYSIS_DAYS,
            $ranking
        );
        $item = $recommendation['items']->first();
        $recommendedSupplier = is_array($item) ? ($item['supplier'] ?? null) : null;
        $recommendedSupplierId = $recommendedSupplier?->id;

        // Fallback rekomendasi bila service tidak memilih (mis. tanpa offer ranking):
        // is_preferred lalu harga terendah.
        if (! $recommendedSupplierId && $offers->isNotEmpty()) {
            $recommendedSupplierId = ($offers->firstWhere('is_preferred', true)
                ?? $offers->sortBy(fn ($o) => [(float) $o->price, (int) $o->lead_time_days])->first())
                ?->supplier_id;
        }

        $supplierOptions = $offers->map(function (ProductSupplier $offer) use ($recommendedSupplierId) {
            $isRecommended = (int) $offer->supplier_id === (int) $recommendedSupplierId;

            return [
                'id' => $offer->supplier_id,
                'name' => $offer->supplier?->name,
                'code' => $offer->supplier?->code,
                'label' => trim(($offer->supplier?->name ?? 'Supplier').' ('.($offer->supplier?->code ?? '-').')')
                    .($isRecommended ? ' — Rekomendasi' : ''),
                'unit_cost' => (float) $offer->price,
                'lead_time_days' => (int) ($offer->lead_time_days ?: ($offer->supplier?->lead_time_days ?: 7)),
                'min_order_qty' => (int) ($offer->min_order_qty ?: ($offer->supplier?->min_order_qty ?: 1)),
                'is_preferred' => (bool) $offer->is_preferred,
                'is_recommended' => $isRecommended,
            ];
        })->sortBy(fn ($o) => [$o['is_recommended'] ? 0 : 1, $o['is_preferred'] ? 0 : 1, $o['unit_cost']])->values();

        $recommendedQty = is_array($item) ? (int) ($item['recommended_qty'] ?? 1) : 1;
        $needsRestock = is_array($item) ? (bool) ($item['needs_restock'] ?? false) : false;

        return response()->json([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => (int) $product->stock,
            ],
            'suppliers' => $supplierOptions,
            'recommended_supplier_id' => $recommendedSupplierId,
            'recommended_qty' => max(1, $recommendedQty),
            'needs_restock' => $needsRestock,
        ]);
    }

    // Memproses pengajuan restock dari formulir web (OAS Function - Staff)
    public function storeRestock(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'jumlah_restock' => 'required|integer|min:1',
            'supplier_id' => [
                'nullable',
                'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'supplier_price' => 'nullable|numeric|min:0',
            'supplier_lead_time_days' => 'nullable|integer|min:1|max:365',
            'supplier_min_order_qty' => 'nullable|integer|min:1',
            'supplier_price_note' => 'nullable|string|max:1000',
        ]);

        $employee = Auth::user()?->employee;

        if ($employee === null) {
            return back()->with('error', 'Akun Anda belum memiliki data karyawan.');
        }

        $product = Product::findOrFail($data['product_id']);
        $offer = null;
        $standardCost = null;
        $submittedCost = null;
        $priceChanged = false;
        $note = trim((string) ($data['supplier_price_note'] ?? ''));
        $noteFieldPresent = $request->exists('supplier_price_note');

        if (! empty($data['supplier_id'])) {
            $offer = ProductSupplier::query()
                ->where('product_id', $product->id)
                ->where('supplier_id', $data['supplier_id'])
                ->first();

            // Validasi server: pemasok harus menjual produk tsb.
            if (! $offer) {
                return back()
                    ->withInput()
                    ->withErrors(['supplier_id' => 'Pemasok yang dipilih tidak menjual produk ini. Pilih pemasok dari daftar produk.']);
            }

            $standardCost = (float) $offer->price;
            $submittedCost = array_key_exists('supplier_price', $data) && $data['supplier_price'] !== null
                ? (float) $data['supplier_price']
                : $standardCost;
            $priceChanged = abs($submittedCost - $standardCost) > 0.00001;

            // Wajibkan alasan saat form baru (field ada) dan harga diubah dari standar.
            if ($priceChanged && $noteFieldPresent && $note === '') {
                return back()
                    ->withInput()
                    ->withErrors(['supplier_price_note' => 'Harga diubah dari harga standar. Isi catatan alasan perubahan harga.']);
            }
        }

        DB::transaction(function () use ($product, $data, $employee, $offer, $standardCost, $submittedCost, $priceChanged, $note, $noteFieldPresent) {
            if ($offer !== null) {
                // Master harga standar (price) dipertahankan sebagai acuan.
                // Form baru (punya field catatan alasan) menyimpan harga aktual sebagai snapshot,
                // bukan menimpa master. Alur lama tanpa field catatan tetap kompatibel.
                $offerPayload = [
                    'lead_time_days' => (int) ($data['supplier_lead_time_days'] ?? $offer->lead_time_days ?? 7),
                    'min_order_qty' => (int) ($data['supplier_min_order_qty'] ?? $offer->min_order_qty ?? 1),
                ];
                if (! $noteFieldPresent && $submittedCost !== null) {
                    $offerPayload['price'] = $submittedCost;
                }
                $offer->update($offerPayload);
            } else {
                // Kompatibilitas alur lama / belum ada master: simpan penawaran.
                $this->syncSupplierOffer($product, $data);
                $offer = ProductSupplier::query()
                    ->where('product_id', $product->id)
                    ->where('supplier_id', $data['supplier_id'] ?? null)
                    ->first();
                $standardCost = $standardCost ?? ($offer ? (float) $offer->price : $submittedCost);
            }

            RestockRequest::create([
                'product_id' => $product->id,
                'employee_id' => $employee->id,
                'jumlah_restock' => (int) $data['jumlah_restock'],
                'status' => 'pending',
                'supplier_id' => $data['supplier_id'] ?? null,
                // Snapshot harga/lead time saat pengajuan (riwayat approval tetap stabil).
                'supplier_unit_cost' => $submittedCost,
                'supplier_lead_time_days' => isset($data['supplier_lead_time_days']) ? (int) $data['supplier_lead_time_days'] : null,
                'standard_unit_cost' => $standardCost,
                'supplier_price_note' => $note !== '' ? $note : null,
                'catatan' => $priceChanged ? 'Harga pengajuan berbeda dari harga standar supplier.' : null,
            ]);
        });

        // redirect()->back() mengembalikan URL tanpa fragment hash, sehingga staff selalu mendarat
        // di tab Dashboard. Arahkan eksplisit agar halaman tetap fokus di tab Pengajuan Restock.
        return redirect()
            ->to(route('staff.dashboard').'#pengajuan-restock')
            ->with('success', 'Pengajuan restock barang berhasil dikirim ke Manager!');
    }

    /**
     * Ranking pemasok terbaru dari run SAW tersimpan (peringkat 1 = terbaik).
     *
     * @return array<int,int>|null
     */
    private function latestSupplierRanking(): ?array
    {
        $run = DssRun::query()
            ->where('type', 'saw')
            ->where('status', 'completed')
            ->latest('id')
            ->first();

        if (! $run) {
            return null;
        }

        $ranking = data_get($run->payload, 'saw.ranking', []);
        if (! is_array($ranking) || $ranking === []) {
            return null;
        }

        $map = [];
        foreach (array_values($ranking) as $index => $supplierId) {
            $map[(int) $supplierId] = $index + 1;
        }

        return $map;
    }

    /**
     * Riwayat Stok (halaman terpisah). Staff boleh melihat/mencari/memfilter;
     * aksi ubah/hapus data restock tidak tersedia untuk staff (admin-only).
     * Asumsi: Riwayat Stok di admin adalah audit trail read-only (RestockRequest);
     * mutasi restock yang ada adalah approval status (admin). Staff ditolak 403
     * bila mencoba endpoint mutasi admin.
     */
    public function riwayatStok(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $query = RestockRequest::with(['product', 'employee'])->latest();

        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($builder) use ($like) {
                $builder->whereRaw('LOWER(catatan) LIKE ?', [$like])
                    ->orWhereHas('product', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like]))
                    ->orWhereHas('employee', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like]));
            });
        }

        $auditTrail = $query->limit(200)->get();

        return view('staff.riwayat-stok', compact('auditTrail', 'search', 'status'));
    }

    /**
     * Simpan atau perbarui penawaran pemasok untuk sebuah produk.
     *
     * Data yang dipakai: supplier_id, supplier_price, supplier_lead_time_days,
     * dan supplier_min_order_qty. Bila supplier tidak dipilih, tidak ada
     * relasi yang dibuat.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncSupplierOffer(Product $product, array $data): void
    {
        if (empty($data['supplier_id'])) {
            return;
        }

        ProductSupplier::updateOrCreate(
            [
                'supplier_id' => (int) $data['supplier_id'],
                'product_id' => $product->id,
            ],
            [
                'price' => (float) ($data['supplier_price'] ?? 0),
                'min_order_qty' => (int) ($data['supplier_min_order_qty'] ?? 1),
                'lead_time_days' => (int) ($data['supplier_lead_time_days'] ?? 7),
                'is_preferred' => false,
            ]
        );
    }
}
