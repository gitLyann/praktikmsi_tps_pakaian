<?php

namespace Database\Seeders;

use App\Models\Chatbot;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Mengisi pengetahuan awal KMS: kategori, SOP, aturan, panduan, dan FAQ publik.
 *
 * Seeder bersifat idempoten (kunci: slug) sehingga aman dijalankan berulang.
 * FAQ publik disalin dari tabel `chatbots` tanpa menghapus atau mengubah data
 * chatbot lama.
 */
class KnowledgeSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()->where('role', 'admin')->orderBy('id')->value('id');

        $categories = [
            'transaksi' => $this->upsertCategory(
                'transaksi',
                'Transaksi & Pembayaran',
                'SOP konfirmasi, pembayaran, dan pembatalan transaksi penjualan.',
                1
            ),
            'operasional-stok' => $this->upsertCategory(
                'operasional-stok',
                'Operasional Stok',
                'Panduan pengajuan restock dan pemantauan ketersediaan barang.',
                2
            ),
            'retur-layanan' => $this->upsertCategory(
                'retur-layanan',
                'Retur & Layanan',
                'Aturan retur, penukaran, dan penanganan keluhan pelanggan.',
                3
            ),
            'panduan-pelanggan' => $this->upsertCategory(
                'panduan-pelanggan',
                'Panduan Pelanggan',
                'Panduan ukuran dan pertanyaan umum pelanggan.',
                4
            ),
        ];

        $articles = [
            [
                'slug' => 'sop-konfirmasi-transaksi',
                'category' => $categories['transaksi'],
                'title' => 'SOP Konfirmasi Transaksi',
                'type' => 'sop',
                'visibility' => 'internal',
                'related_feature' => 'transaksi',
                'summary' => 'Langkah baku memverifikasi pembayaran dan menyelesaikan transaksi pelanggan.',
                'body' => <<<'MD'
# Tujuan

Memastikan setiap transaksi pelanggan dikonfirmasi setelah pembayaran diterima, sehingga status transaksi dan stok selalu akurat.

## Ruang Lingkup

Berlaku untuk seluruh staf kasir yang menangani transaksi penjualan di La Mamora.

## Langkah

1. Buka menu **Transaksi Penjualan**.
2. Cari transaksi berstatus `pending` berdasarkan tanggal atau nama pelanggan.
3. Cocokkan nominal pembayaran dengan total transaksi dan kode referensi pembayaran.
4. Klik **Konfirmasi** setelah pembayaran benar-benar diterima.
5. Serahkan barang kepada pelanggan, lalu klik **Selesai** agar transaksi berstatus `completed`.

## Larangan

- Jangan menandai transaksi selesai sebelum dana diterima.
- Jangan mengubah total transaksi secara manual; ajukan koreksi ke Manager bila ada selisih.

## Bukti

Transaksi yang sudah selesai akan muncul pada dashboard Manager dan dihitung pada laporan omzet harian.
MD,
            ],
            [
                'slug' => 'sop-pembatalan-transaksi',
                'category' => $categories['transaksi'],
                'title' => 'SOP Pembatalan Transaksi',
                'type' => 'sop',
                'visibility' => 'internal',
                'related_feature' => 'transaksi',
                'summary' => 'Prosedur membatalkan transaksi beserta alasan dan pencatatan stoknya.',
                'body' => <<<'MD'
# Tujuan

Menjaga agar pembatalan transaksi tercatat dengan alasan yang jelas dan stok produk kembali sesuai.

## Kapan Transaksi Dibatalkan

- Pelanggan membatalkan sebelum barang diserahkan.
- Pembayaran tidak diterima sampai batas waktu.
- Terjadi kesalahan input yang tidak dapat dikoreksi.

## Langkah

1. Buka detail transaksi pada menu **Transaksi Penjualan**.
2. Pastikan transaksi belum berstatus `completed`.
3. Klik **Batalkan**, lalu isi alasan pembatalan secara singkat dan jelas.
4. Periksa kembali stok produk; stok otomatis dikembalikan oleh sistem.
5. Catat nomor transaksi pada buku kendala harian bila pembatalan terjadi karena masalah pembayaran.

## Setelah Pembatalan

Transaksi berstatus `cancelled` tidak dihitung sebagai omzet. Manager dapat meninjau alasannya melalui dashboard eksekutif.
MD,
            ],
            [
                'slug' => 'sop-pengajuan-restock',
                'category' => $categories['operasional-stok'],
                'title' => 'SOP Pengajuan Restock',
                'type' => 'sop',
                'visibility' => 'internal',
                'related_feature' => 'restock',
                'summary' => 'Langkah mengajukan restock barang dari pemasok hingga disetujui Manager.',
                'body' => <<<'MD'
# Tujuan

Memastikan pengajuan restock dibuat berdasarkan kondisi stok nyata dan diproses melalui persetujuan Manager.

## Langkah

1. Buka **Dashboard Staff** dan pilih section **Monitoring Stok**.
2. Catat produk dengan stok kritis beserta jumlah yang dibutuhkan.
3. Pindah ke section **Pengajuan Restock**, lalu pilih produk dan jumlah restock.
4. Pilih pemasok yang sesuai beserta harga beli, lead time, dan minimal order.
5. Klik **Kirim Pengajuan ke Manager**.
6. Pantau status pengajuan pada tabel pengajuan pending.

## Ketentuan

- Satu pengajuan hanya untuk satu produk.
- Jangan mengajukan jumlah di bawah minimal order pemasok.
- Bila pemasok belum terdaftar, tambahkan melalui **Master Supplier** terlebih dahulu.

## Tindak Lanjut

Manager menyetujui atau menolak pengajuan. Pengajuan yang disetujui menjadi dasar pemesanan barang ke pemasok.
MD,
            ],
            [
                'slug' => 'aturan-retur-penukaran',
                'category' => $categories['retur-layanan'],
                'title' => 'Aturan Retur & Penukaran',
                'type' => 'aturan',
                'visibility' => 'publik',
                'related_feature' => null,
                'summary' => 'Ketentuan retur dan penukaran produk yang berlaku untuk pelanggan La Mamora.',
                'body' => <<<'MD'
# Ketentuan Umum

- Retur atau penukaran diajukan maksimal **7 hari** setelah barang diterima.
- Barang harus dalam kondisi belum dipakai, belum dicuci, dan label masih menempel.
- Sertakan bukti pembelian berupa nomor pesanan.

# Produk yang Dapat Ditukar

1. Ukuran tidak sesuai.
2. Warna atau model yang dikirim berbeda dari pesanan.
3. Produk cacat produksi.

# Produk yang Tidak Dapat Ditukar

- Produk diskon akhir atau barang sale dengan keterangan *no return*.
- Pakaian dalam dan aksesoris kecantikan karena alasan kebersihan.
- Barang yang sudah diubah ukurannya oleh penjahit.

# Prosedur

1. Hubungi layanan pelanggan melalui kontak resmi.
2. Sertakan foto produk dan bukti pembelian.
3. Tunggu konfirmasi ketersediaan stok pengganti.
4. Kirim barang ke alamat retur yang diberikan.

# Catatan

Biaya pengiriman retur ditanggung pelanggan, kecuali kesalahan pengiriman berasal dari La Mamora.
MD,
            ],
            [
                'slug' => 'panduan-ukuran-pakaian',
                'category' => $categories['panduan-pelanggan'],
                'title' => 'Panduan Ukuran Pakaian',
                'type' => 'panduan',
                'visibility' => 'publik',
                'related_feature' => null,
                'summary' => 'Cara mengukur badan dan memilih ukuran pakaian yang tepat sebelum membeli.',
                'body' => <<<'MD'
# Cara Mengukur

1. **Lingkar dada**: ukur bagian dada terbesar dengan meteran sejajar lantai.
2. **Lingkar pinggang**: ukur bagian pinggang terkecil tanpa menarik meteran.
3. **Panjang badan**: ukur dari bahu sampai ujung pakaian yang diinginkan.
4. **Lingkar lengan**: ukur bagian lengan terbesar saat tangan rileks.

# Tabel Ukuran

| Ukuran | Lingkar Dada (cm) | Lingkar Pinggang (cm) | Panjang Badan (cm) |
| --- | --- | --- | --- |
| S | 86 - 90 | 66 - 70 | 66 |
| M | 90 - 96 | 70 - 76 | 68 |
| L | 96 - 102 | 76 - 82 | 70 |
| XL | 102 - 108 | 82 - 88 | 72 |

# Tips

- Jika hasil ukur berada di antara dua ukuran, pilih ukuran yang lebih besar.
- Perhatikan keterangan bahan: bahan katun cenderung menyusut sedikit setelah dicuci.
- Untuk potongan *oversize*, pertimbangkan memilih satu ukuran lebih kecil.
MD,
            ],
        ];

        foreach ($articles as $article) {
            $this->upsertArticle($article, $adminId);
        }

        $this->seedPublicFaqs($categories['panduan-pelanggan'], $adminId);
    }

    private function upsertCategory(string $slug, string $name, string $description, int $sortOrder): int
    {
        $category = KnowledgeCategory::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'description' => $description,
                'sort_order' => $sortOrder,
            ]
        );

        return (int) $category->getKey();
    }

    /**
     * @param  array<string, mixed>  $article
     */
    private function upsertArticle(array $article, ?int $adminId): void
    {
        $existing = KnowledgeArticle::query()->where('slug', $article['slug'])->first();

        KnowledgeArticle::query()->updateOrCreate(
            ['slug' => $article['slug']],
            [
                'knowledge_category_id' => $article['category'],
                'title' => $article['title'],
                'type' => $article['type'],
                'visibility' => $article['visibility'],
                'status' => 'published',
                'summary' => $article['summary'],
                'body' => $article['body'],
                'related_feature' => $article['related_feature'],
                'published_at' => $existing?->published_at ?? now(),
                'created_by' => $existing?->created_by ?? $adminId,
                'updated_by' => $adminId,
            ]
        );
    }

    /**
     * Salin FAQ publik dari tabel chatbots menjadi artikel KMS.
     *
     * Tabel chatbots tidak diubah dan tidak dihapus; data lama tetap menjadi
     * sumber chatbot yang sudah berjalan.
     */
    private function seedPublicFaqs(int $categoryId, ?int $adminId): void
    {
        $usedSlugs = [];

        foreach (Chatbot::query()->orderBy('id')->get() as $chatbot) {
            $firstQuery = trim(explode(',', (string) $chatbot->queries)[0]);
            $base = 'faq-'.(Str::slug($firstQuery) ?: 'umum');
            $slug = $base;
            $suffix = 2;

            while (in_array($slug, $usedSlugs, true)) {
                $slug = $base.'-'.$suffix++;
            }

            $usedSlugs[] = $slug;

            $this->upsertArticle([
                'slug' => $slug,
                'category' => $categoryId,
                'title' => 'FAQ: '.($firstQuery !== '' ? ucfirst($firstQuery) : 'Pertanyaan Umum'),
                'type' => 'faq',
                'visibility' => 'publik',
                'related_feature' => null,
                'summary' => 'Pertanyaan yang sering diajukan pelanggan La Mamora.',
                'body' => $this->markdownFromPlainText((string) $chatbot->replies),
            ], $adminId);
        }
    }

    /**
     * Ubah teks biasa multi-baris menjadi Markdown dengan hard line break,
     * supaya daftar langkah pada jawaban chatbot tetap terbaca.
     */
    private function markdownFromPlainText(string $text): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];

        return collect($lines)
            ->map(fn (string $line) => rtrim($line).'  ')
            ->implode("\n");
    }
}
