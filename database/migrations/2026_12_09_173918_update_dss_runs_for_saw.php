<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sesuaikan DSS untuk metode SAW.
     *
     * - Tambahkan tipe run `saw`.
     * - Hapus tabel perbandingan pairwise AHP (dss_criteria_comparisons) karena
     *   bobot SAW diinput langsung.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE dss_runs MODIFY type ENUM('ahp', 'vikor', 'restock', 'saw') NOT NULL DEFAULT 'ahp'");

            if (! Schema::hasColumn('dss_runs', 'payload')) {
                Schema::table('dss_runs', function (Blueprint $table) {
                    $table->json('payload')->nullable()->after('notes');
                });
            }
        } elseif ($driver === 'sqlite') {
            $this->rebuildSqliteRunsTable(['ahp', 'vikor', 'restock', 'saw'], "type IN ('ahp','vikor','restock','saw')");
        }

        Schema::dropIfExists('dss_criteria_comparisons');
    }

    public function down(): void
    {
        if (! Schema::hasTable('dss_criteria_comparisons')) {
            Schema::create('dss_criteria_comparisons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('criterion_a_id')->constrained('dss_criteria')->cascadeOnDelete();
                $table->foreignId('criterion_b_id')->constrained('dss_criteria')->cascadeOnDelete();
                $table->decimal('value', 10, 4);
                $table->timestamps();

                $table->unique(['criterion_a_id', 'criterion_b_id'], 'dss_criteria_comparisons_pair_unique');
            });
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE dss_runs MODIFY type ENUM('ahp', 'vikor', 'restock') NOT NULL DEFAULT 'ahp'");
        } elseif ($driver === 'sqlite') {
            $this->rebuildSqliteRunsTable(['ahp', 'vikor', 'restock'], "type IN ('ahp','vikor','restock')");
        }
    }

    /**
     * @param  list<string>  $types
     */
    private function rebuildSqliteRunsTable(array $types, string $where): void
    {
        $columns = collect(DB::select("PRAGMA table_info('dss_runs')"))
            ->pluck('name')
            ->map(fn ($name) => (string) $name)
            ->all();

        $allowed = [
            'id', 'name', 'type', 'status', 'created_by', 'criteria_count',
            'lambda_max', 'ci', 'cr', 'ri', 'is_consistent', 'meta', 'notes',
            'completed_at', 'created_at', 'updated_at',
        ];

        $copyColumns = array_values(array_intersect($allowed, $columns));

        DB::statement('PRAGMA foreign_keys=OFF');
        Schema::create('dss_runs_tmp', function (Blueprint $table) use ($types) {
            $table->id();
            $table->string('name', 120);
            $table->enum('type', $types)->default('ahp');
            $table->enum('status', ['draft', 'completed'])->default('draft');
            $table->foreignId('created_by')->nullable();
            $table->unsignedTinyInteger('criteria_count')->nullable();
            $table->decimal('lambda_max', 12, 6)->nullable();
            $table->decimal('ci', 12, 6)->nullable();
            $table->decimal('cr', 12, 6)->nullable();
            $table->decimal('ri', 12, 6)->nullable();
            $table->boolean('is_consistent')->nullable();
            $table->json('meta')->nullable();
            $table->text('notes')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        $columnList = implode(',', $copyColumns);
        DB::statement("INSERT INTO dss_runs_tmp ({$columnList}) SELECT {$columnList} FROM dss_runs WHERE {$where}");
        Schema::drop('dss_runs');
        Schema::rename('dss_runs_tmp', 'dss_runs');
        DB::statement('PRAGMA foreign_keys=ON');
    }
};
