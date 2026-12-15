<?php

use App\Http\Controllers\Admin\EisController as AdminEisController;
use App\Http\Controllers\Admin\EsController;
use App\Http\Controllers\Admin\EsExternalFactorController;
use App\Http\Controllers\Admin\ExpertRuleController;
use App\Http\Controllers\Admin\KnowledgeController as AdminKnowledgeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\DssAnalysisController;
use App\Http\Controllers\DssScoreController;
use App\Http\Controllers\DssSupplierController;
use App\Http\Controllers\ExpertConsultationController;
use App\Http\Controllers\KnowledgeHelpController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ManagerController;
use App\Http\Controllers\MateriController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\Staff\EisController as StaffEisController;
use App\Http\Controllers\Staff\KnowledgeController as StaffKnowledgeController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SupplierMasterController;
use App\Http\Controllers\TokoController;
use App\Http\Controllers\TransaksiController;
use Illuminate\Support\Facades\Route;

// Halaman Utama / Landing Page
Route::get('/', LandingController::class)->name('landing');

// Route Auth
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/demo-login/{role}', [DemoLoginController::class, 'login'])
    ->whereIn('role', ['pelanggan', 'staff', 'manager'])
    ->name('demo.login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [AuthController::class, 'register']);

// Niat "tambah ke keranjang" dari tamu: simpan dulu, lalu arahkan ke login
Route::post('/toko/keranjang/niat/{product}', [CartController::class, 'intent'])->name('toko.cart.intent');

// Pusat Bantuan publik (KMS): hanya artikel terbit dengan visibilitas publik.
Route::get('/bantuan', [KnowledgeHelpController::class, 'index'])->name('kms.help');
Route::get('/bantuan/{article:slug}', [KnowledgeHelpController::class, 'show'])->name('kms.help.show');

// Expert System - Konsultasi Gaya (guest/pelanggan)
Route::get('/toko/konsultasi', [ExpertConsultationController::class, 'start'])->name('toko.konsultasi.mulai');
Route::post('/toko/konsultasi/jawab', [ExpertConsultationController::class, 'answer'])->name('toko.konsultasi.jawab');
Route::post('/toko/konsultasi/kembali', [ExpertConsultationController::class, 'back'])->name('toko.konsultasi.kembali');
Route::get('/toko/konsultasi/hasil', [ExpertConsultationController::class, 'result'])->name('toko.konsultasi.hasil');
Route::post('/toko/konsultasi/ulang', [ExpertConsultationController::class, 'restart'])->name('toko.konsultasi.ulang');

// Halaman Berdasarkan Role (Hanya bisa dibuka jika sudah login)
Route::middleware(['auth'])->group(function () {
    // Peta materi & TPS (read-only) - staff dan admin
    Route::middleware('role:staff,admin')->group(function () {
        Route::get('/peta-materi', [MateriController::class, 'index'])->name('materi.peta');
        Route::get('/staff/transaksi', [TransaksiController::class, 'index'])->name('staff.transaksi');
        Route::get('/staff/transaksi/{transaction}', [TransaksiController::class, 'show'])->name('staff.transaksi.show');

        // KMS: staf dan manager dapat membaca Pusat Pengetahuan.
        Route::get('/staff/kms', [StaffKnowledgeController::class, 'index'])->name('staff.kms.index');
        Route::get('/staff/kms/{article:slug}', [StaffKnowledgeController::class, 'show'])->name('staff.kms.show');
        Route::post('/staff/kms/{article:slug}/baca', [StaffKnowledgeController::class, 'read'])->name('staff.kms.read');
        Route::post('/staff/kms/{article:slug}/masukan', [StaffKnowledgeController::class, 'storeFeedback'])->name('staff.kms.feedback.store');
    });

    // Konfirmasi transaksi oleh staf (bukan admin/pelanggan)
    Route::middleware('role:staff')->group(function () {
        Route::post('/staff/transaksi/{transaction}/confirm', [TransaksiController::class, 'confirm'])->name('staff.transaksi.confirm');
        Route::post('/staff/transaksi/{transaction}/complete', [TransaksiController::class, 'complete'])->name('staff.transaksi.complete');
        Route::post('/staff/transaksi/{transaction}/cancel', [TransaksiController::class, 'cancel'])->name('staff.transaksi.cancel');
    });

    // Keranjang pelanggan
    Route::middleware(['role:pelanggan'])->group(function () {
        Route::get('/toko/keranjang', [CartController::class, 'index'])->name('toko.cart');
        Route::post('/toko/keranjang/tambah/{product}', [CartController::class, 'add'])->name('toko.cart.add');
        Route::post('/toko/keranjang/update/{cart}', [CartController::class, 'update'])->name('toko.cart.update');
        Route::post('/toko/keranjang/hapus/{cart}', [CartController::class, 'remove'])->name('toko.cart.remove');
        Route::post('/toko/keranjang/kosongkan', [CartController::class, 'clear'])->name('toko.cart.clear');
        Route::post('/toko/keranjang/checkout', [CartController::class, 'checkout'])->name('toko.cart.checkout');
    });

    // Halaman Pembeli / Catalog Pakaian (TPS)
    Route::get('/toko', [TokoController::class, 'index'])->name('toko.index');

    // Riwayat Pesanan Saya (transaksi milik user yang login)
    Route::get('/toko/pesanan', [TokoController::class, 'pesanan'])->name('toko.pesanan');

    // Purchase Transaction
    Route::post('/toko/buy/{product_id}', [TokoController::class, 'buyProduct'])->name('toko.buy');

    // Detail produk (foto + deskripsi lengkap)
    Route::get('/toko/produk/{product}', [TokoController::class, 'show'])->name('toko.show');

    // Produk Favorit: daftar & aksi tambah/hapus favorit
    Route::get('/toko/favorit', [TokoController::class, 'favorit'])->name('toko.favorit');
    Route::post('/toko/favorit/{product}', [TokoController::class, 'toggleFavorite'])->name('toko.favorit.toggle');

    // Pengaturan akun untuk staff & admin.
    Route::middleware(['role:staff,admin'])->group(function () {
        Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings.index');
    });

    // Dashboard Kasir & Form Restock
    Route::middleware(['role:staff,admin'])->group(function () {
        Route::get('/staff/dashboard', [StaffController::class, 'index'])->name('staff.dashboard');
        Route::get('/staff/riwayat-stok', [StaffController::class, 'riwayatStok'])->name('staff.riwayat-stok');
        Route::get('/staff/restock/options/{product}', [StaffController::class, 'restockOptions'])->name('staff.restock.options');
        Route::post('/staff/restock', [StaffController::class, 'storeRestock'])->name('staff.restock.store');
        Route::post('/staff/products', [StaffController::class, 'storeProduct'])->name('staff.products.store');
        // Update master produk oleh Staff (ubah deskripsi, foto, harga, kategori, dll.)
        Route::put('/staff/products/{product}', [StaffController::class, 'updateProduct'])->name('staff.products.update');
    });

    // EIS - staf hanya dapat melihat kinerjanya sendiri.
    Route::middleware(['role:staff'])->group(function () {
        Route::get('/staff/eis/kinerja-saya', [StaffEisController::class, 'index'])->name('staff.eis.index');
        Route::get('/staff/eis/data/{name}', [StaffEisController::class, 'data'])->name('staff.eis.data')->where('name', '[a-z-]+');
    });

    // Dashboard Admin/Manager & Approval OAS
    Route::middleware(['role:admin'])->group(function () {
        Route::get('/admin/dashboard', [ManagerController::class, 'index'])->name('admin.dashboard');
        Route::put('/admin/restock/{id}', [ManagerController::class, 'updateStatus'])->name('admin.restock.update');

        // Kelola produk oleh Manager: ubah dan hapus (RUD).
        // Penambahan master produk dilakukan lewat dashboard Staff, jadi tidak ada
        // route POST /admin/products di sini.
        Route::put('/admin/products/{product}', [ManagerController::class, 'updateProduct'])->name('admin.products.update');
        Route::delete('/admin/products/{product}', [ManagerController::class, 'destroyProduct'])->name('admin.products.destroy');
    });

    // DSS - Penilaian pemasok oleh Staff (Kasir)
    Route::middleware(['role:staff,admin'])->group(function () {
        Route::get('/staff/dss', [DssScoreController::class, 'index'])->name('staff.dss');
        Route::post('/staff/dss/skor', [DssScoreController::class, 'store'])->name('staff.dss.scores.store');
        Route::post('/staff/dss/restock', [DssScoreController::class, 'restockRequest'])->name('staff.dss.restock.store');
    });

    // DSS - Analisis & hasil ranking oleh Admin (Manager)
    Route::middleware(['role:admin'])->group(function () {
        Route::get('/admin/dss', [DssAnalysisController::class, 'summary'])->name('admin.dss');
        Route::get('/admin/dss/pemasok', [DssAnalysisController::class, 'suppliers'])->name('admin.dss.suppliers.data');
        Route::post('/admin/dss/analisis', [DssAnalysisController::class, 'run'])->name('admin.dss.run');
        Route::post('/admin/dss/bobot', [DssAnalysisController::class, 'saveWeights'])->name('admin.dss.weights.store');
        Route::post('/admin/dss/restock', [DssAnalysisController::class, 'restockRequest'])->name('admin.dss.restock.store');

        // Kelola data pemasok DSS (master pemasok + penawaran produk).
        Route::post('/admin/dss/pemasok', [DssSupplierController::class, 'store'])->name('admin.dss.suppliers.store');
        Route::put('/admin/dss/pemasok/{supplier}', [DssSupplierController::class, 'update'])->name('admin.dss.suppliers.update');
        Route::delete('/admin/dss/pemasok/{supplier}', [DssSupplierController::class, 'destroy'])->name('admin.dss.suppliers.destroy');
        Route::post('/admin/dss/pemasok/{supplier}/aktif', [DssSupplierController::class, 'toggle'])->name('admin.dss.suppliers.toggle');
        Route::post('/admin/dss/pemasok/{supplier}/penawaran', [DssSupplierController::class, 'storeOffer'])->name('admin.dss.suppliers.offers.store');
        Route::delete('/admin/dss/pemasok/{supplier}/penawaran/{offer}', [DssSupplierController::class, 'destroyOffer'])->name('admin.dss.suppliers.offers.destroy');

        // Expert System (ES) - Aturan Pakar & riwayat konsultasi
        Route::get('/admin/es/aturan-pakar', [ExpertRuleController::class, 'index'])->name('admin.es.rules.index');
        Route::post('/admin/es/aturan-pakar/{rule}/toggle', [ExpertRuleController::class, 'toggle'])->name('admin.es.rules.toggle');

        // Executive System (ES) - dashboard & data JSON
        Route::get('/admin/es', [EsController::class, 'index'])->name('admin.es');
        Route::get('/admin/es/data/summary', [EsController::class, 'summary'])->name('admin.es.data.summary');
        Route::get('/admin/es/data/charts/{name}', [EsController::class, 'chart'])->name('admin.es.data.chart')->where('name', '[a-z0-9\-]+');
        Route::get('/admin/es/data/alerts', [EsController::class, 'alerts'])->name('admin.es.data.alerts');
        Route::get('/admin/es/data/integration', [EsController::class, 'integration'])->name('admin.es.data.integration');
        Route::get('/admin/es/data/target', [EsController::class, 'target'])->name('admin.es.data.target');
        Route::get('/admin/es/data/factors', [EsController::class, 'factors'])->name('admin.es.data.factors');
        Route::get('/admin/es/drilldown/{type}', [EsController::class, 'drilldown'])
            ->whereIn('type', ['revenue', 'transactions', 'pending_orders', 'cancelled_orders', 'stock', 'supplier'])
            ->name('admin.es.drilldown');
        Route::post('/admin/es/target', [EsController::class, 'storeTarget'])->name('admin.es.target.store');

        // Faktor eksternal ES (dikelola Manager).
        Route::post('/admin/es/factors', [EsExternalFactorController::class, 'store'])->name('admin.es.factors.store');
        Route::put('/admin/es/factors/{factor}', [EsExternalFactorController::class, 'update'])->name('admin.es.factors.update');
        Route::patch('/admin/es/factors/{factor}', [EsExternalFactorController::class, 'update']);
        Route::delete('/admin/es/factors/{factor}', [EsExternalFactorController::class, 'destroy'])->name('admin.es.factors.destroy');

        // KMS - Manager mengelola artikel, kategori, penerbitan, dan masukan staf.
        Route::get('/admin/kms', [AdminKnowledgeController::class, 'index'])->name('admin.kms');
        Route::get('/admin/kms/artikel/baru', [AdminKnowledgeController::class, 'create'])->name('admin.kms.articles.create');
        Route::post('/admin/kms/artikel', [AdminKnowledgeController::class, 'store'])->name('admin.kms.articles.store');
        Route::get('/admin/kms/artikel/{article:slug}', [AdminKnowledgeController::class, 'show'])->name('admin.kms.articles.show');
        Route::get('/admin/kms/artikel/{article:slug}/ubah', [AdminKnowledgeController::class, 'edit'])->name('admin.kms.articles.edit');
        Route::put('/admin/kms/artikel/{article:slug}', [AdminKnowledgeController::class, 'update'])->name('admin.kms.articles.update');
        Route::delete('/admin/kms/artikel/{article:slug}', [AdminKnowledgeController::class, 'destroy'])->name('admin.kms.articles.destroy');
        Route::post('/admin/kms/artikel/{article:slug}/terbitkan', [AdminKnowledgeController::class, 'publish'])->name('admin.kms.articles.publish');
        Route::post('/admin/kms/artikel/{article:slug}/tarik', [AdminKnowledgeController::class, 'draft'])->name('admin.kms.articles.draft');
        Route::post('/admin/kms/kategori', [AdminKnowledgeController::class, 'storeCategory'])->name('admin.kms.categories.store');
        Route::put('/admin/kms/kategori/{category}', [AdminKnowledgeController::class, 'updateCategory'])->name('admin.kms.categories.update');
        Route::delete('/admin/kms/kategori/{category}', [AdminKnowledgeController::class, 'destroyCategory'])->name('admin.kms.categories.destroy');
        Route::get('/admin/kms/masukan', [AdminKnowledgeController::class, 'feedback'])->name('admin.kms.feedback');
        Route::post('/admin/kms/masukan/{feedback}', [AdminKnowledgeController::class, 'reviewFeedback'])->name('admin.kms.feedback.review');

        // EIS - Kinerja Staf (admin/manager melihat seluruh staf).
        Route::get('/admin/eis', [AdminEisController::class, 'index'])->name('admin.eis');
        Route::get('/admin/eis/data/{name}', [AdminEisController::class, 'data'])->name('admin.eis.data')->where('name', '[a-z-]+');
        Route::get('/admin/eis/staf/{employee}', [AdminEisController::class, 'detail'])->name('admin.eis.detail');
        Route::post('/admin/eis/target', [AdminEisController::class, 'storeTarget'])->name('admin.eis.target.store');
        Route::post('/admin/eis/bobot', [AdminEisController::class, 'saveWeights'])->name('admin.eis.weights.store');
        Route::post('/admin/eis/sync', [AdminEisController::class, 'sync'])->name('admin.eis.sync');
        Route::post('/admin/eis/exception/{exception}/resolve', [AdminEisController::class, 'resolveException'])->name('admin.eis.exception.resolve');
    });

    // Master Supplier - data pemasok untuk admin & staff.
    // Hapus hanya boleh dilakukan admin, staff boleh tambah dan ubah.
    Route::middleware(['role:staff,admin'])->group(function () {
        Route::get('/master-supplier', [SupplierMasterController::class, 'index'])->name('supplier.master');
        Route::post('/master-supplier', [SupplierMasterController::class, 'store'])->name('supplier.master.store');
        Route::post('/master-supplier/offers', [SupplierMasterController::class, 'storeOffer'])->name('supplier.master.offers.store');
        Route::put('/master-supplier/offers/{productSupplier}', [SupplierMasterController::class, 'updateOffer'])->name('supplier.master.offers.update');
        Route::delete('/master-supplier/offers/{productSupplier}', [SupplierMasterController::class, 'destroyOffer'])->name('supplier.master.offers.destroy');
        Route::put('/master-supplier/{supplier}', [SupplierMasterController::class, 'update'])->name('supplier.master.update');
        Route::delete('/master-supplier/{supplier}', [SupplierMasterController::class, 'destroy'])
            ->middleware('role:admin')
            ->name('supplier.master.destroy');
    });

    // Chatbot API
    Route::post('/chatbot/message', [ChatbotController::class, 'message'])->name('chatbot.message');

});
