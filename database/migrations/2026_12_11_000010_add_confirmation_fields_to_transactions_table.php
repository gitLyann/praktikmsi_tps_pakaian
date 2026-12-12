<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transactions')) {
            return;
        }

        // Tambah kolom pelacakan konfirmasi/pembatalan (aman dijalankan ulang parsial).
        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('transactions', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('confirmed_at');
            }
            if (! Schema::hasColumn('transactions', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('transactions', 'cancelled_by')) {
                $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');
            }
            if (! Schema::hasColumn('transactions', 'cancel_reason')) {
                $table->string('cancel_reason', 255)->nullable()->after('cancelled_by');
            }
        });

        // Pastikan enum status memuat nilai yang dipakai alur baru.
        // MySQL: ubah enum. SQLite (testing): enum disimpan sebagai TEXT, tidak perlu diubah.
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            // Normalisasi nilai lama yang tidak konsisten (jika ada).
            DB::table('transactions')->where('status', 'selesai')->update(['status' => 'completed']);
            DB::table('transactions')->where('status', 'dibatalkan')->update(['status' => 'cancelled']);

            DB::statement("ALTER TABLE transactions MODIFY COLUMN status ENUM('pending','processing','completed','cancelled') NOT NULL DEFAULT 'pending'");
        }

        // Status pembayaran: pastikan default/konsisten (kolom sudah ada, tidak diubah tipenya).
    }

    public function down(): void
    {
        if (! Schema::hasTable('transactions')) {
            return;
        }

        // Kolom dibiarkan (rollback aman/tanpa kehilangan data). Penyesuaian enum tidak dikembalikan.
    }
};
