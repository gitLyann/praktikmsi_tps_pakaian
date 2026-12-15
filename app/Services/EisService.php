<?php

namespace App\Services;

use App\Models\DimStaff;
use App\Models\DssSupplierScore;
use App\Models\EisCriterion;
use App\Models\EisException;
use App\Models\Employee;
use App\Models\EtlRun;
use App\Models\FactStaffDaily;
use App\Models\RestockRequest;
use App\Models\StaffActivityLog;
use App\Models\StaffPerformanceSnapshot;
use App\Models\StaffTarget;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class EisService
{
    public function __construct(
        private readonly SawService $saw,
        private readonly EisActivityLogger $logger,
    ) {}

    public function normalizePeriod(?string $period): string
    {
        if ($period === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            return now()->format('Y-m');
        }

        $parsed = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
        $oldest = now()->startOfMonth()->subMonths((int) config('eis.filter.max_months', 24));

        return $parsed->lt($oldest) || $parsed->gt(now()->startOfMonth())
            ? now()->format('Y-m')
            : $parsed->format('Y-m');
    }

    private function periodAnchor(string $period): Carbon
    {
        return Carbon::createFromFormat('Y-m', $this->normalizePeriod($period))->startOfMonth();
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodBounds(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m', $period)->startOfMonth();

        return [$start, (clone $start)->endOfMonth()];
    }

    /**
     * Daftar staf aktif dari dimensi EIS (koneksi eis).
     */
    public function activeStaff(): Collection
    {
        return DimStaff::query()->orderBy('name')->get();
    }

    public function resolveStaff(int $employeeId): ?DimStaff
    {
        return DimStaff::query()->find($employeeId);
    }

    /**
     * Sumber karyawan staf dari database utama (untuk ETL/sync).
     */
    public function sourceEmployees(): Collection
    {
        $staffUserIds = User::query()->where('role', 'staff')->pluck('id');

        return Employee::query()
            ->whereIn('user_id', $staffUserIds)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function staffOverview(string $period): array
    {
        $period = $this->normalizePeriod($period);
        [$start, $end] = $this->periodBounds($period);

        $snapshots = StaffPerformanceSnapshot::query()
            ->where('period', $period)
            ->get()
            ->keyBy('employee_id');

        $staff = $this->activeStaff();
        $best = $snapshots->sortBy('rank')->first(fn ($row) => $row->rank !== null);
        $bestStaff = $best ? $staff->firstWhere('id', $best->employee_id) : null;

        $pendingCount = Transaction::query()->where('status', Transaction::STATUS_PENDING)->count();
        $pendingStale = Transaction::query()
            ->where('status', Transaction::STATUS_PENDING)
            ->where('created_at', '<=', now()->subHours(24))
            ->count();
        $cancelledCount = Transaction::query()
            ->where('status', Transaction::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        // Rata-rata capaian hanya dari staf yang memang punya target (tanpa target => tidak dihitung).
        $targetEmployeeIds = StaffTarget::query()->where('period', $period)
            ->where(function ($q) {
                $q->where('sales_target', '>', 0)->orWhere('transaction_target', '>', 0);
            })
            ->pluck('employee_id')->all();
        $achievements = $snapshots
            ->filter(fn (StaffPerformanceSnapshot $row) => in_array((int) $row->employee_id, array_map('intval', $targetEmployeeIds), true))
            ->map(fn (StaffPerformanceSnapshot $row) => (float) $row->target_achievement)
            ->values();

        return [
            'period' => $period,
            'active_staff' => $staff->count(),
            'avg_target_achievement' => $achievements->isNotEmpty() ? round((float) $achievements->avg(), 2) : null,
            'best_staff' => $best === null ? null : [
                'employee_id' => (int) $best->employee_id,
                'name' => $bestStaff?->name,
                'score' => $best->performance_score,
            ],
            'open_exceptions' => EisException::query()
                ->where('period', $period)
                ->whereNull('resolved_at')
                ->count(),
            'pending_transactions' => $pendingCount,
            'pending_stale_transactions' => $pendingStale,
            'cancelled_transactions' => $cancelledCount,
            'last_synced_at' => $this->lastSyncedAt()?->toDateTimeString(),
        ];
    }

    public function staffRanking(string $period): Collection
    {
        $period = $this->normalizePeriod($period);
        $staff = $this->activeStaff()->keyBy('id');
        $targets = StaffTarget::query()->where('period', $period)
            ->get()
            ->keyBy('employee_id');

        return StaffPerformanceSnapshot::query()
            ->where('period', $period)
            ->orderBy('rank')
            ->orderByDesc('target_achievement')
            ->get()
            ->map(function (StaffPerformanceSnapshot $row) use ($staff, $targets) {
                $dim = $staff->get($row->employee_id);
                $row->setRelation('staff', $dim);
                // Kompatibilitas view lama yang membaca ->employee.
                $row->setRelation('employee', $dim);

                $target = $targets->get($row->employee_id);
                $row->has_target = $target !== null && ((float) $target->sales_target > 0 || (int) $target->transaction_target > 0);

                return $row;
            });
    }

    /**
     * @return array<string, mixed>
     */
    public function staffDetail(DimStaff $staff, string $period): array
    {
        $period = $this->normalizePeriod($period);
        $start = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
        $employee = $this->mainEmployeeForStaff($staff);

        $snapshot = StaffPerformanceSnapshot::query()
            ->where('employee_id', $staff->id)
            ->where('period', $period)
            ->first();

        $transactions = $employee
            ? $this->transactionRows($employee, $period)->sortByDesc('date')->take(10)->values()
            : collect();

        $restocks = $employee
            ? RestockRequest::query()
                ->where('employee_id', $employee->id)
                ->where('created_at', '>=', $start)
                ->with('product')
                ->latest()
                ->limit(10)
                ->get()
            : collect();

        $logs = StaffActivityLog::query()
            ->where('employee_id', $staff->id)
            ->where('occurred_at', '>=', $start)
            ->latest('occurred_at')
            ->limit(10)
            ->get();

        $exceptions = EisException::query()
            ->where('employee_id', $staff->id)
            ->where('period', $period)
            ->latest()
            ->get();

        return [
            'employee' => $employee ?? $staff,
            'staff' => $staff,
            'period' => $period,
            'target' => StaffTarget::query()
                ->where('employee_id', $staff->id)
                ->where('period', $period)
                ->first(),
            'snapshot' => $snapshot,
            'transactions' => $transactions,
            'restocks' => $restocks,
            'activity_logs' => $logs,
            'exceptions' => $exceptions,
            'trend' => $this->trendForStaff(collect([$staff]), $period),
            'last_synced_at' => $this->lastSyncedAt()?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function myPerformance(DimStaff $staff, string $period): array
    {
        $detail = $this->staffDetail($staff, $period);
        unset($detail['employee']);

        $period = $this->normalizePeriod($period);
        $employee = $this->mainEmployeeForStaff($staff);
        $metrics = $this->metricsForStaff($staff, $employee, $period);
        $snapshot = $detail['snapshot'] ?? null;
        $isCurrent = $period === now()->format('Y-m');

        $hasTarget = $this->hasTargetFor($staff, $period);

        if ($isCurrent) {
            $fact = ['transactions_count' => (int) $metrics['transactions_count'], 'total_sales' => (float) $metrics['total_sales']];
            try {
                if (Schema::connection('eis')->hasTable('fact_staff_daily')) {
                    $fact = $this->syncFactStaffDailyFor($employee, $period);
                }
            } catch (\Throwable $e) {
                // fallback to live main-DB metrics
            }
            $totalSales = (float) ($fact['total_sales'] ?? $metrics['total_sales']);
            $transactionCount = (int) ($fact['transactions_count'] ?? $metrics['transactions_count']);
            $detail['live_metrics'] = [
                'transactions_count' => $transactionCount,
                'total_sales' => $totalSales,
                // null = belum ada target (jangan paksa 0%).
                'target_achievement' => $this->targetAchievementFor($staff, $period, $totalSales, $transactionCount),
                'pending_count' => (int) $metrics['pending_count'],
                'processing_count' => (int) $metrics['processing_count'],
                'cancelled_count' => (int) $metrics['cancelled_count'],
                'rank' => $snapshot?->rank,
                'performance_score' => $snapshot?->performance_score,
                'status' => $snapshot?->status,
            ];
        } else {
            $snapshotAchievement = $snapshot?->target_achievement;
            $detail['live_metrics'] = [
                'transactions_count' => (int) ($snapshot?->transactions_count ?? $metrics['transactions_count']),
                'total_sales' => (float) ($snapshot?->total_sales ?? $metrics['total_sales']),
                'target_achievement' => $hasTarget && $snapshotAchievement !== null ? (float) $snapshotAchievement : null,
                'pending_count' => (int) $metrics['pending_count'],
                'processing_count' => (int) $metrics['processing_count'],
                'cancelled_count' => (int) $metrics['cancelled_count'],
                'rank' => $snapshot?->rank,
                'performance_score' => $snapshot?->performance_score,
                'status' => $snapshot?->status,
            ];
        }

        $detail['is_current_period'] = $isCurrent;

        return $detail;
    }

    private function targetAchievementFor(DimStaff $staff, string $period, float $totalSales, int $transactionCount): ?float
    {
        $target = StaffTarget::query()->where('employee_id', $staff->id)->where('period', $period)->first();
        $salesTarget = (float) ($target?->sales_target ?? 0);
        $transactionTarget = (int) ($target?->transaction_target ?? 0);

        // Tanpa target: kembalikan null agar UI menampilkan "Belum ada target" (bukan 0% palsu).
        if ($salesTarget <= 0 && $transactionTarget <= 0) {
            return null;
        }

        $achievement = $salesTarget > 0
            ? ($totalSales / $salesTarget) * 100
            : ($transactionCount / $transactionTarget) * 100;

        return round($achievement, 2);
    }

    /**
     * Perbarui fact_staff_daily untuk satu staf & periode (idempotent).
     * Membuat Kinerja Saya/ringkasan periode berjalan real-time tanpa eis:sync.
     *
     * @return array{transactions_count:int,total_sales:float}
     */
    public function syncFactStaffDailyFor(?Employee $employee, string $period): array
    {
        $period = $this->normalizePeriod($period);
        if (! $employee) {
            return ['transactions_count' => 0, 'total_sales' => 0.0];
        }

        [$start, $end] = $this->periodBounds($period);

        $txRows = $this->completedTransactionQuery($employee)
            ->whereBetween('date', [$start, $end])
            ->selectRaw('DATE(date) as tanggal, COUNT(*) as transaksi_dilayani, SUM(total) as omzet_dilayani')
            ->groupByRaw('DATE(date)')
            ->get();

        $restockRows = RestockRequest::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw("DATE(created_at) as tanggal, COUNT(*) as restock_diajukan, SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as restock_disetujui")
            ->groupByRaw('DATE(created_at)')
            ->get();

        $dates = collect($txRows->pluck('tanggal')->all())
            ->merge($restockRows->pluck('tanggal')->all())
            ->filter(fn ($value) => $this->isParseableDate($value))
            ->map(fn ($value) => Carbon::parse((string) $value)->toDateString())
            ->unique()
            ->values();

        $totalSales = 0.0;
        $transactionCount = 0;

        foreach ($dates as $tanggalKey) {
            $tx = $txRows->first(fn ($r) => $this->sameDate($r->tanggal ?? null, $tanggalKey));
            $rs = $restockRows->first(fn ($r) => $this->sameDate($r->tanggal ?? null, $tanggalKey));

            $payload = [
                'transaksi_dilayani' => (int) ($tx->transaksi_dilayani ?? 0),
                'restock_diajukan' => (int) ($rs->restock_diajukan ?? 0),
                'restock_disetujui' => (int) ($rs->restock_disetujui ?? 0),
                'omzet_dilayani' => (float) ($tx->omzet_dilayani ?? 0),
            ];
            $totalSales += $payload['omzet_dilayani'];
            $transactionCount += $payload['transaksi_dilayani'];

            $existing = FactStaffDaily::query()
                ->where('staff_id', $employee->id)
                ->whereDate('tanggal', $tanggalKey)
                ->first();

            if ($existing) {
                $existing->fill($payload)->save();
            } else {
                FactStaffDaily::query()->create(array_merge([
                    'tanggal' => $tanggalKey,
                    'staff_id' => $employee->id,
                ], $payload));
            }
        }

        $this->syncStaffDimension();

        return ['transactions_count' => $transactionCount, 'total_sales' => round($totalSales, 2)];
    }

    /**
     * @return array<string, mixed>
     */
    public function trendBySales(string $period): array
    {
        return $this->trendForStaff($this->activeStaff(), $period);
    }

    /**
     * @return array<string, mixed>
     */
    public function activityMix(string $period): array
    {
        [$start, $end] = $this->periodBounds($this->normalizePeriod($period));
        $staffIds = $this->activeStaff()->pluck('id');

        $rows = StaffActivityLog::query()
            ->whereIn('employee_id', $staffIds)
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('activity_type, COUNT(*) as total')
            ->groupBy('activity_type')
            ->pluck('total', 'activity_type');

        $labels = [
            'transaction_processed' => 'Transaksi Diproses',
            'restock_requested' => 'Restock Diajukan',
            'restock_decided' => 'Restock Diputuskan',
            'supplier_evaluated' => 'Supplier Dinilai',
        ];

        return [
            'labels' => array_values($labels),
            'data' => array_values(array_map(fn (string $key) => (int) ($rows[$key] ?? 0), array_keys($labels))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function myActivityMix(DimStaff $staff, string $period): array
    {
        [$start, $end] = $this->periodBounds($this->normalizePeriod($period));
        $rows = StaffActivityLog::query()
            ->where('employee_id', $staff->id)
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('activity_type, COUNT(*) as total')
            ->groupBy('activity_type')
            ->pluck('total', 'activity_type');

        $labels = [
            'transaction_processed' => 'Transaksi Diproses',
            'restock_requested' => 'Restock Diajukan',
            'restock_decided' => 'Restock Diputuskan',
            'supplier_evaluated' => 'Supplier Dinilai',
        ];

        return [
            'labels' => array_values($labels),
            'data' => array_values(array_map(fn (string $key) => (int) ($rows[$key] ?? 0), array_keys($labels))),
        ];
    }

    public function exceptions(string $period): Collection
    {
        $staff = $this->activeStaff()->keyBy('id');

        return EisException::query()
            ->where('period', $this->normalizePeriod($period))
            ->orderByDesc('severity')
            ->latest()
            ->get()
            ->map(function (EisException $row) use ($staff) {
                $dim = $staff->get($row->employee_id);
                $row->setRelation('staff', $dim);
                $row->setRelation('employee', $dim);

                return $row;
            });
    }

    public function resolveException(EisException $exception): EisException
    {
        $exception->forceFill(['resolved_at' => now()])->save();

        return $exception;
    }

    /**
     * Data kriteria + bobot SAW untuk form admin.
     *
     * @return array{criteria: Collection<int, EisCriterion>, total_percent: float}
     */
    public function criteriaForForm(): array
    {
        $criteria = $this->configuredCriteria();
        $total = round($criteria->sum(fn (EisCriterion $c) => (float) $c->weight) * 100, 2);

        return [
            'criteria' => $criteria,
            'total_percent' => $total,
        ];
    }

    /**
     * Simpan bobot kriteria EIS (persen, total 100%).
     *
     * @param  array<int, array{criterion_id:int, weight_percent:float|int|string, type?:string}>  $rows
     * @return array{saved:int,total_percent:float}
     */
    public function saveWeights(array $rows): array
    {
        $criteria = $this->configuredCriteria();
        $ids = $criteria->pluck('id')->all();

        $byId = [];
        foreach ($rows as $row) {
            $id = (int) ($row['criterion_id'] ?? 0);
            if (in_array($id, $ids, true)) {
                $byId[$id] = $row;
            }
        }

        if (count($byId) !== $criteria->count()) {
            throw ValidationException::withMessages([
                'weights' => 'Bobot untuk semua kriteria wajib diisi.',
            ]);
        }

        $total = 0.0;
        foreach ($criteria as $criterion) {
            $total += (float) ($byId[$criterion->id]['weight_percent'] ?? 0.0);
        }

        if (abs($total - 100.0) > 0.01) {
            throw ValidationException::withMessages([
                'weights' => 'Total bobot harus 100%. Saat ini '.$this->formatPercent($total).'%.',
            ]);
        }

        DB::connection('eis')->transaction(function () use ($criteria, $byId): void {
            foreach ($criteria as $criterion) {
                $row = $byId[$criterion->id] ?? [];
                $percent = (float) ($row['weight_percent'] ?? 0.0);
                $type = ($row['type'] ?? $criterion->type) === 'cost' ? 'cost' : 'benefit';

                $criterion->forceFill([
                    'weight' => round($percent / 100, 6),
                    'type' => $type,
                ])->save();
            }
        });

        return ['saved' => $criteria->count(), 'total_percent' => round($total, 2)];
    }

    public function lastSyncedAt(): ?Carbon
    {
        $run = EtlRun::query()->where('status', 'success')->latest('selesai')->first();

        return $run?->selesai;
    }

    public function hasEisData(): bool
    {
        try {
            if (! Schema::connection('eis')->hasTable('dim_staff')) {
                return false;
            }

            $hasDim = DimStaff::query()->exists();
            $hasFact = FactStaffDaily::query()->exists();
            $hasSnapshot = Schema::connection('eis')->hasTable('staff_performance_snapshots')
                && StaffPerformanceSnapshot::query()->exists();
            $hasRun = Schema::connection('eis')->hasTable('etl_runs')
                && EtlRun::query()->where('status', 'success')->exists();

            return $hasDim || $hasFact || $hasSnapshot || $hasRun;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function sync(bool $fresh = false): EtlRun
    {
        $run = EtlRun::query()->create([
            'mulai' => now(),
            'status' => 'running',
            'jumlah_baris' => 0,
        ]);

        try {
            $rows = 0;
            $period = now()->format('Y-m');
            $this->ensureCurrentPeriodTargets($period);

            if ($fresh) {
                // --fresh hanya membangun ulang dimensi/fakta ETL dan riwayat etl_runs.
                // Tabel EIS lain (kriteria, target, log aktivitas, snapshot, exception) tidak disentuh.
                $mulai = $run->mulai ?? now();
                DB::connection('eis')->transaction(function () {
                    FactStaffDaily::query()->delete();
                    DimStaff::query()->delete();
                    EtlRun::query()->delete();
                });

                // Recreate run record karena etl_runs ikut dibangun ulang oleh --fresh.
                $run = EtlRun::query()->create([
                    'mulai' => $mulai,
                    'status' => 'running',
                    'jumlah_baris' => 0,
                ]);
            }

            $employees = $this->sourceEmployees();

            $rows += DB::connection('eis')->transaction(function () use ($employees) {
                $count = 0;
                foreach ($employees as $employee) {
                    DimStaff::query()->updateOrCreate(
                        ['id' => $employee->id],
                        [
                            'user_id' => $employee->user_id,
                            'name' => $employee->name,
                            'jabatan' => $employee->position,
                        ]
                    );
                    $count++;
                }

                return $count;
            });

            $rows += DB::connection('eis')->transaction(fn () => $this->syncFactStaffDaily($employees));
            $rows += DB::connection('eis')->transaction(fn () => $this->syncActivityLogs());

            // Rebuild snapshot periode berjalan agar halaman EIS langsung punya data.
            DB::connection('eis')->transaction(fn () => $this->buildSnapshots($period));

            $run->forceFill([
                'selesai' => now(),
                'status' => 'success',
                'jumlah_baris' => $rows,
                'error' => null,
            ])->save();
        } catch (\Throwable $e) {
            $run->forceFill([
                'selesai' => now(),
                'status' => 'failed',
                'error' => $e->getMessage(),
            ])->save();

            throw $e;
        }

        return $run->fresh();
    }

    private function syncFactStaffDaily(Collection $employees): int
    {
        $rows = 0;
        $from = now()->subDays(90)->startOfDay();

        foreach ($employees as $employee) {
            // Sumber sama dengan metrics: hanya transaksi completed milik staf.
            $txRows = $this->completedTransactionQuery($employee)
                ->where('date', '>=', $from)
                ->selectRaw('DATE(date) as tanggal, COUNT(*) as transaksi_dilayani, SUM(total) as omzet_dilayani')
                ->groupByRaw('DATE(date)')
                ->get();

            $restockRows = RestockRequest::query()
                ->where('employee_id', $employee->id)
                ->where('created_at', '>=', $from)
                ->selectRaw("DATE(created_at) as tanggal, COUNT(*) as restock_diajukan, SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as restock_disetujui")
                ->groupByRaw('DATE(created_at)')
                ->get();

            // Gunakan nilai tanggal (bukan key koleksi). Abaikan nilai non-tanggal/null agar
            // data kotor dari DB utama tidak membuat ETL gagal (bug: Carbon parse "1").
            $dates = collect($txRows->pluck('tanggal')->all())
                ->merge($restockRows->pluck('tanggal')->all())
                ->filter(fn ($value) => $this->isParseableDate($value))
                ->map(fn ($value) => Carbon::parse((string) $value)->toDateString())
                ->unique()
                ->values();

            foreach ($dates as $tanggalKey) {
                $tx = $txRows->first(fn ($r) => $this->sameDate($r->tanggal ?? null, $tanggalKey));
                $rs = $restockRows->first(fn ($r) => $this->sameDate($r->tanggal ?? null, $tanggalKey));

                $payload = [
                    'transaksi_dilayani' => (int) ($tx->transaksi_dilayani ?? 0),
                    'restock_diajukan' => (int) ($rs->restock_diajukan ?? 0),
                    'restock_disetujui' => (int) ($rs->restock_disetujui ?? 0),
                    'omzet_dilayani' => (float) ($tx->omzet_dilayani ?? 0),
                ];

                $existing = FactStaffDaily::query()
                    ->where('staff_id', $employee->id)
                    ->whereDate('tanggal', $tanggalKey)
                    ->first();

                if ($existing) {
                    $existing->fill($payload)->save();
                } else {
                    FactStaffDaily::query()->create(array_merge([
                        'tanggal' => $tanggalKey,
                        'staff_id' => $employee->id,
                    ], $payload));
                }

                $rows++;
            }
        }

        return $rows;
    }

    private function isParseableDate(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (is_int($value) || is_float($value)) {
            // Angka mentah (mis. indeks/key "1") bukan tanggal.
            return false;
        }

        $string = trim((string) $value);
        if ($string === '' || preg_match('/^\d+$/', $string) === 1) {
            return false;
        }

        try {
            Carbon::parse($string);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function sameDate(mixed $value, string $tanggalKey): bool
    {
        if (! $this->isParseableDate($value)) {
            return false;
        }

        return Carbon::parse((string) $value)->toDateString() === $tanggalKey;
    }

    private function syncActivityLogs(): int
    {
        // Idempotent: log* memakai firstOrCreate pada tabel activity log EIS.
        $count = 0;

        Transaction::query()
            ->where('status', 'completed')
            ->whereNotNull('employee_id')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    $this->logger->logTransaction($row);
                    $count++;
                }
            });

        // Konfirmasi & pembatalan (untuk jejak aktivitas/audit). Omzet tetap dari completed.
        Transaction::query()
            ->where('status', Transaction::STATUS_PROCESSING)
            ->whereNotNull('employee_id')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    $employeeId = $this->logger->resolveEmployeeIdFromTransaction((int) $row->employee_id);
                    if ($employeeId !== null) {
                        $this->logger->logTransactionConfirmed($row, $employeeId);
                    }
                    $count++;
                }
            });

        Transaction::query()
            ->where('status', Transaction::STATUS_CANCELLED)
            ->whereNotNull('employee_id')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    $employeeId = $this->logger->resolveEmployeeIdFromTransaction((int) $row->employee_id);
                    if ($employeeId !== null) {
                        $this->logger->logTransactionCancelled($row, $employeeId);
                    }
                    $count++;
                }
            });

        RestockRequest::query()->orderBy('id')->chunkById(200, function ($rows) use (&$count) {
            foreach ($rows as $row) {
                $this->logger->logRestockRequested($row);
                $count++;
                $this->logger->logRestockDecided($row);
            }
        });

        DssSupplierScore::query()->orderBy('id')->chunkById(200, function ($rows) use (&$count) {
            foreach ($rows as $row) {
                $this->logger->logSupplierEvaluated($row);
                $count++;
            }
        });

        return $count;
    }

    public function syncStaffDimension(): int
    {
        $rows = 0;
        foreach ($this->sourceEmployees() as $employee) {
            DimStaff::query()->updateOrCreate(
                ['id' => $employee->id],
                [
                    'user_id' => $employee->user_id,
                    'name' => $employee->name,
                    'jabatan' => $employee->position,
                ]
            );
            $rows++;
        }

        return $rows;
    }

    public function buildSnapshots(string $period): Collection
    {
        $period = $this->normalizePeriod($period);
        $this->syncStaffDimension();
        $staffList = $this->activeStaff();
        $employees = $this->sourceEmployees()->keyBy('id');
        $criteria = $this->configuredCriteria();
        $metricsById = [];
        $scoresById = [];

        foreach ($staffList as $staff) {
            $employee = $employees->get($staff->id);
            $metricsById[$staff->id] = $this->metricsForStaff($staff, $employee, $period);
        }

        $saw = $this->buildSawResult($staffList, $criteria, $metricsById);
        foreach ($saw['scores'] as $alternativeId => $row) {
            $scoresById[$alternativeId] = $row;
        }

        foreach ($staffList as $staff) {
            $this->writeSnapshot($staff, $period, $metricsById[$staff->id], $scoresById[$staff->id] ?? null);
        }

        // Exception manager: transaksi pending > 24 jam (periode berjalan).
        $this->syncStalePendingException($period, $staffList->first());

        return $this->staffRanking($period);
    }

    private function syncStalePendingException(string $period, ?DimStaff $anchorStaff): void
    {
        if (! $anchorStaff || $this->periodAnchor($period)->format('Y-m') !== now()->format('Y-m')) {
            return;
        }

        $stale = Transaction::query()
            ->where('status', Transaction::STATUS_PENDING)
            ->where('created_at', '<=', now()->subHours(24))
            ->count();

        if ($stale > 0) {
            $this->upsertException($anchorStaff, $period, 'pending_transactions', 'warning',
                $stale.' transaksi menunggu konfirmasi lebih dari 24 jam.');
        }
    }

    /**
     * Detail langkah SAW untuk periode (untuk tampilan admin, mirip DSS).
     *
     * @return array<string, mixed>
     */
    public function sawDetails(string $period): array
    {
        $period = $this->normalizePeriod($period);
        $staffList = $this->activeStaff();
        $employees = $this->sourceEmployees()->keyBy('id');
        $criteria = $this->configuredCriteria();
        $metricsById = [];

        foreach ($staffList as $staff) {
            $employee = $employees->get($staff->id);
            $metricsById[$staff->id] = $this->metricsForStaff($staff, $employee, $period);
        }

        $saw = $this->buildSawResult($staffList, $criteria, $metricsById);

        $rows = [];
        foreach ($staffList as $staff) {
            $id = (int) $staff->id;
            $score = $saw['scores'][$id] ?? null;
            $rows[] = [
                'employee_id' => $id,
                'name' => $staff->name,
                'position' => $staff->jabatan,
                'score' => $score['score'] ?? null,
                'rank' => $score['rank'] ?? null,
                'matrix' => $saw['matrix'][$id] ?? [],
                'normalized' => $saw['normalized'][$id] ?? [],
                'weighted' => $saw['weighted'][$id] ?? [],
            ];
        }

        usort($rows, function (array $a, array $b): int {
            if ($a['rank'] === null && $b['rank'] === null) {
                return strcmp($a['name'], $b['name']);
            }
            if ($a['rank'] === null) {
                return 1;
            }
            if ($b['rank'] === null) {
                return -1;
            }

            return $a['rank'] <=> $b['rank'];
        });

        $criteriaRows = [];
        foreach ($criteria as $criterion) {
            $key = (int) $criterion->id;
            $criteriaRows[] = [
                'id' => $key,
                'code' => $criterion->code,
                'name' => $criterion->name,
                'type' => $criterion->type,
                'weight' => (float) ($saw['weights'][$key] ?? (float) $criterion->weight),
                'weight_percent' => round(((float) ($saw['weights'][$key] ?? (float) $criterion->weight)) * 100, 2),
            ];
        }

        return [
            'period' => $period,
            'criteria' => $criteriaRows,
            'rows' => $rows,
            'total_percent' => round(array_sum(array_column($criteriaRows, 'weight_percent')), 2),
            'has_data' => $staffList->isNotEmpty() && $criteria->isNotEmpty(),
        ];
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @param  array<string, mixed>|null  $scoreRow
     */
    private function writeSnapshot(DimStaff $staff, string $period, array $metrics, ?array $scoreRow): void
    {
        $target = StaffTarget::query()
            ->where('employee_id', $staff->id)
            ->where('period', $period)
            ->first();

        $salesTarget = (float) ($target?->sales_target ?? 0);
        $transactionTarget = (int) ($target?->transaction_target ?? 0);

        $hasTarget = $salesTarget > 0 || $transactionTarget > 0;
        $achievement = null;
        if ($salesTarget > 0) {
            $achievement = round(((float) $metrics['total_sales'] / $salesTarget) * 100, 2);
        } elseif ($transactionTarget > 0) {
            $achievement = round(((int) $metrics['transactions_count'] / $transactionTarget) * 100, 2);
        }
        // Tanpa target: achievement null di memori (UI tampil "Belum ada target", bukan 0%).
        // Disimpan 0.00 di DB untuk kompatibilitas kolom NOT NULL; pembacaan selalu cek keberadaan target.

        $metrics['target_achievement'] = $achievement;
        $metrics['has_target'] = $hasTarget;
        $metrics['status'] = $this->statusFor($metrics);
        $this->syncExceptions($staff, $period, $metrics);

        StaffPerformanceSnapshot::query()->updateOrCreate(
            ['employee_id' => $staff->id, 'period' => $period],
            [
                'transactions_count' => $metrics['transactions_count'],
                'total_sales' => $metrics['total_sales'],
                'avg_order_value' => $metrics['avg_order_value'],
                'restock_submitted' => $metrics['restock_submitted'],
                'restock_approved' => $metrics['restock_approved'],
                'evaluations_count' => $metrics['evaluations_count'],
                // null -> 0.00 untuk kolom NOT NULL lama; UI menampilkan "-" saat tidak ada sampel respons.
                'avg_response_hours' => $metrics['avg_response_hours'] ?? 0,
                'target_achievement' => $achievement ?? 0,
                'performance_score' => $scoreRow === null ? null : (float) $scoreRow['score'],
                'rank' => $scoreRow === null ? null : (int) $scoreRow['rank'],
                'status' => $metrics['status'],
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function metricsForStaff(DimStaff $staff, ?Employee $employee, string $period): array
    {
        [$start, $end] = $this->periodBounds($period);

        $transactions = $employee ? $this->transactionRows($employee, $period) : collect();
        $totalSales = (float) $transactions->sum('total');
        $transactionCount = $transactions->count();
        $pendingCount = 0;
        $processingCount = 0;
        if ($employee) {
            $pendingCount = Transaction::query()
                ->where('status', Transaction::STATUS_PENDING)
                ->where('employee_id', $this->logger->transactionEmployeeValue($employee))
                ->whereBetween('created_at', [$start, $end])
                ->count();
            $processingCount = Transaction::query()
                ->where('status', Transaction::STATUS_PROCESSING)
                ->where('employee_id', $this->logger->transactionEmployeeValue($employee))
                ->whereBetween('created_at', [$start, $end])
                ->count();
        }

        $restocks = RestockRequest::query()
            ->where('employee_id', $staff->id)
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $approved = $restocks->where('status', 'approved')->count();
        $rejected = $restocks->where('status', 'rejected')->count();
        $submitted = $restocks->count();

        // Waktu respons (jam): rata-rata gabungan
        // - restock: created_at -> updated_at saat diputuskan (approved/rejected)
        // - transaksi: created_at (pesanan masuk) -> confirmed_at (staf konfirmasi)
        $restockResponse = $restocks
            ->whereIn('status', ['approved', 'rejected'])
            ->map(fn (RestockRequest $row) => max(0, $row->created_at->diffInHours($row->updated_at ?? $row->created_at)));

        $txResponse = collect();
        if ($employee) {
            $txResponse = Transaction::query()
                ->where('status', '!=', Transaction::STATUS_PENDING)
                ->whereNotNull('employee_id')
                ->whereNotNull('confirmed_at')
                ->where('employee_id', $this->logger->transactionEmployeeValue($employee))
                ->whereBetween('created_at', [$start, $end])
                ->get()
                ->map(fn (Transaction $row) => max(0, $row->created_at->diffInHours($row->confirmed_at)));
        }

        $responseSamples = $restockResponse->toBase()->merge($txResponse->toBase());
        $hasResponseSamples = $responseSamples->isNotEmpty();
        $responseHours = $hasResponseSamples ? (float) $responseSamples->avg() : null;

        $evaluations = StaffActivityLog::query()
            ->where('employee_id', $staff->id)
            ->where('activity_type', 'supplier_evaluated')
            ->whereBetween('occurred_at', [$start, $end])
            ->count();

        // Aktivitas nyata (bukan hanya log): transaksi dikonfirmasi/diselesaikan,
        // restock diajukan/diputuskan, atau evaluasi pemasok dalam N hari terakhir.
        $inactiveDays = (int) config('eis.exception.inactive_days', 7);
        $inactiveSince = now()->subDays($inactiveDays);
        $hasRecentActivity = StaffActivityLog::query()
            ->where('employee_id', $staff->id)
            ->whereIn('activity_type', [
                'transaction_processed',
                'transaction_confirmed',
                'restock_requested',
                'restock_decided',
                'supplier_evaluated',
            ])
            ->where('occurred_at', '>=', $inactiveSince)
            ->exists();

        if (! $hasRecentActivity) {
            $hasRecentActivity = RestockRequest::query()
                ->where('employee_id', $staff->id)
                ->where(function (Builder $query) use ($inactiveSince): void {
                    $query->where('created_at', '>=', $inactiveSince)
                        ->orWhere('updated_at', '>=', $inactiveSince);
                })
                ->exists();
        }

        if (! $hasRecentActivity && $employee) {
            $hasRecentActivity = Transaction::query()
                ->where('employee_id', $this->logger->transactionEmployeeValue($employee))
                ->where(function (Builder $query) use ($inactiveSince): void {
                    $query->whereIn('status', [Transaction::STATUS_COMPLETED, Transaction::STATUS_PROCESSING, Transaction::STATUS_CANCELLED])
                        ->where(function (Builder $inner) use ($inactiveSince): void {
                            $inner->where('confirmed_at', '>=', $inactiveSince)
                                ->orWhere('updated_at', '>=', $inactiveSince)
                                ->orWhere('created_at', '>=', $inactiveSince);
                        });
                })
                ->exists();
        }

        // Jumlah pembatalan transaksi staf ini di periode (untuk ringkasan/audit).
        $cancelledCount = 0;
        if ($employee) {
            $cancelledCount = Transaction::query()
                ->where('status', Transaction::STATUS_CANCELLED)
                ->where('employee_id', $this->logger->transactionEmployeeValue($employee))
                ->whereBetween('created_at', [$start, $end])
                ->count();
        }

        return [
            'transactions_count' => $transactionCount,
            'total_sales' => round($totalSales, 2),
            'avg_order_value' => $transactionCount > 0 ? round($totalSales / $transactionCount, 2) : 0,
            'restock_submitted' => $submitted,
            'restock_approved' => $approved,
            // Tanpa data restock: null (tampilkan "-"), bukan 100% palsu.
            'approval_rate' => $submitted > 0 ? round($approved / $submitted * 100, 2) : null,
            'rejection_rate' => $submitted > 0 ? round($rejected / $submitted * 100, 2) : 0,
            'evaluations_count' => (int) $evaluations,
            // Tanpa sampel respons: null (tampilkan "-"), bukan 0 jam palsu.
            'avg_response_hours' => $hasResponseSamples ? round($responseHours, 2) : null,
            'has_recent_activity' => $hasRecentActivity,
            'cancelled_count' => (int) $cancelledCount,
            'pending_count' => (int) $pendingCount,
            'processing_count' => (int) $processingCount,
        ];
    }

    /**
     * Query tunggal sumber omzet/jumlah transaksi staf (dipakai metrics & trend & ETL).
     * Hanya transaksi COMPLETED dengan employee_id milik staf ini yang dihitung.
     */
    private function completedTransactionQuery(Employee $employee): Builder
    {
        return Transaction::query()
            ->where('status', Transaction::STATUS_COMPLETED)
            ->where('employee_id', $this->logger->transactionEmployeeValue($employee));
    }

    private function transactionRows(Employee $employee, string $period): Collection
    {
        [$start, $end] = $this->periodBounds($period);

        return $this->completedTransactionQuery($employee)
            ->whereBetween('date', [$start, $end])
            ->get();
    }

    private function mainEmployeeForStaff(DimStaff $staff): ?Employee
    {
        return Employee::query()->find($staff->id);
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function statusFor(array $metrics): string
    {
        $red = (float) config('eis.target.red_below', 70);
        $yellow = (float) config('eis.target.yellow_below', 90);
        $achievement = $metrics['target_achievement'] ?? null;

        // Capaian dinilai hanya bila ada target; tanpa target tidak memicu merah/kuning palsu.
        $hasAchievement = $achievement !== null;
        $achievementValue = (float) ($achievement ?? 0);
        $rejectionRate = (float) ($metrics['rejection_rate'] ?? 0);
        $avgResponse = $metrics['avg_response_hours'] ?? null;

        if (
            ($hasAchievement && $achievementValue < $red)
            || $rejectionRate > (float) config('eis.exception.rejected_rate_above', 50)
            || ($avgResponse !== null && (float) $avgResponse > (float) config('eis.exception.response_hours_above', 24))
            || ! $metrics['has_recent_activity']
        ) {
            return 'red';
        }

        return ($hasAchievement && $achievementValue < $yellow) ? 'yellow' : 'green';
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function syncExceptions(DimStaff $staff, string $period, array $metrics): void
    {
        $red = (float) config('eis.target.red_below', 70);
        $yellow = (float) config('eis.target.yellow_below', 90);
        $achievement = $metrics['target_achievement'] ?? null;

        // Tanpa target: jangan buat exception capaian 0% palsu; tutup exception target lama.
        if ($achievement !== null) {
            $achievement = (float) $achievement;
            if ($achievement < $red) {
                $this->upsertException($staff, $period, 'target_achievement', 'danger',
                    'Capaian target hanya '.number_format($achievement, 2).'% (di bawah '.number_format($red, 0).'%).');
            } elseif ($achievement < $yellow) {
                $this->upsertException($staff, $period, 'target_achievement', 'warning',
                    'Capaian target '.number_format($achievement, 2).'% (di bawah '.number_format($yellow, 0).'%).');
            } else {
                $this->resolveExceptionByType($staff, $period, 'target_achievement');
            }
        } else {
            $this->resolveExceptionByType($staff, $period, 'target_achievement');
        }

        $rejectionRate = (float) ($metrics['rejection_rate'] ?? 0);
        if ($rejectionRate > (float) config('eis.exception.rejected_rate_above', 50)) {
            $this->upsertException($staff, $period, 'restock_rejected', 'danger',
                'Restock ditolak '.number_format($rejectionRate, 2).'% pada periode ini.');
        } else {
            $this->resolveExceptionByType($staff, $period, 'restock_rejected');
        }

        $avgResponse = $metrics['avg_response_hours'] ?? null;
        if ($avgResponse !== null && (float) $avgResponse > (float) config('eis.exception.response_hours_above', 24)) {
            $this->upsertException($staff, $period, 'slow_response', 'warning',
                'Rata-rata respons '.number_format((float) $avgResponse, 2).' jam.');
        } else {
            $this->resolveExceptionByType($staff, $period, 'slow_response');
        }

        if (! $metrics['has_recent_activity']) {
            $this->upsertException($staff, $period, 'inactive', 'danger',
                'Tidak ada aktivitas dalam '.config('eis.exception.inactive_days', 7).' hari terakhir.');
        } else {
            $this->resolveExceptionByType($staff, $period, 'inactive');
        }
    }

    private function upsertException(
        DimStaff $staff,
        string $period,
        string $type,
        string $severity,
        string $message
    ): void {
        // Idempoten per staf+jenis+periode: perbarui exception aktif yang sama, jangan duplikasi.
        $exception = EisException::query()->firstOrNew([
            'employee_id' => $staff->id,
            'period' => $period,
            'type' => $type,
        ]);

        if ($exception->exists && $exception->resolved_at !== null) {
            return;
        }

        $exception->forceFill(['severity' => $severity, 'message' => $message, 'resolved_at' => null])->save();
    }

    private function resolveExceptionByType(DimStaff $staff, string $period, string $type): void
    {
        // Tutup otomatis exception aktif bila kondisi sudah tidak terpenuhi.
        EisException::query()
            ->where('employee_id', $staff->id)
            ->where('period', $period)
            ->where('type', $type)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function trendForStaff(Collection $staffList, string $period): array
    {
        $period = $this->normalizePeriod($period);
        [$start, $end] = $this->periodBounds($period);

        $labels = [];
        $cursor = clone $start;

        while ($cursor->lte($end)) {
            $labels[] = $cursor->toDateString();
            $cursor->addDay();
        }

        $factRows = collect();
        try {
            if (Schema::connection('eis')->hasTable('fact_staff_daily')) {
                $factRows = FactStaffDaily::query()
                    ->whereIn('staff_id', $staffList->pluck('id')->all())
                    ->whereDate('tanggal', '>=', $start->toDateString())
                    ->whereDate('tanggal', '<=', $end->toDateString())
                    ->get()
                    ->groupBy('staff_id');
            }
        } catch (\Throwable $e) {
            $factRows = collect();
        }

        $employees = $this->sourceEmployees()->keyBy('id');
        $series = [];
        foreach ($staffList as $staff) {
            $totals = array_fill(0, count($labels), 0.0);
            $rows = $factRows->get($staff->id, collect());

            if ($rows->isNotEmpty()) {
                // Sumber utama: fact_staff_daily di DB EIS.
                foreach ($rows as $row) {
                    if (! $this->isParseableDate($row->tanggal ?? null)) {
                        continue;
                    }

                    $day = Carbon::parse((string) $row->tanggal)->toDateString();
                    $index = array_search($day, $labels, true);

                    if ($index !== false) {
                        $totals[$index] += (float) $row->omzet_dilayani;
                    }
                }
            } else {
                // Fallback kompatibilitas: hitung dari transaksi DB utama bila fact belum tersinkron.
                $employee = $employees->get($staff->id);
                if ($employee) {
                    foreach ($this->transactionRows($employee, $period) as $transaction) {
                        if (! $this->isParseableDate($transaction->date ?? null)) {
                            continue;
                        }

                        $day = Carbon::parse((string) $transaction->date)->toDateString();
                        $index = array_search($day, $labels, true);

                        if ($index !== false) {
                            $totals[$index] += (float) $transaction->total;
                        }
                    }
                }
            }

            $series[] = [
                'employee_id' => (int) $staff->id,
                'name' => $staff->name,
                'data' => array_map(fn (float $value) => round($value, 2), $totals),
            ];
        }

        return ['labels' => $labels, 'datasets' => $series];
    }

    /**
     * Kriteria EIS terkonfigurasi (urut id). Jika DB kosong, seed dari config default.
     *
     * @return Collection<int, EisCriterion>
     */
    private function configuredCriteria(): Collection
    {
        $criteria = EisCriterion::query()->orderBy('id')->get();

        if ($criteria->isEmpty()) {
            $defaults = config('eis.criteria', []);
            foreach ($defaults as $code => $definition) {
                EisCriterion::query()->firstOrCreate(
                    ['code' => $definition['code'] ?? $code],
                    [
                        'name' => $definition['name'] ?? $code,
                        'type' => ($definition['type'] ?? 'benefit') === 'cost' ? 'cost' : 'benefit',
                        'weight' => (float) ($definition['weight'] ?? 0),
                    ]
                );
            }
            $criteria = EisCriterion::query()->orderBy('id')->get();
        }

        $sum = (float) $criteria->sum('weight');

        // Normalisasi defensif bila total bukan 1 (data lama/parsial). Tidak mengubah bila kosong.
        if ($criteria->isNotEmpty() && abs($sum - 1.0) > 0.0001 && $sum > 0) {
            foreach ($criteria as $criterion) {
                $criterion->forceFill(['weight' => round(((float) $criterion->weight) / $sum, 6)])->save();
            }
            $criteria = EisCriterion::query()->orderBy('id')->get();
        }

        return $criteria;
    }

    /**
     * Bangun hasil SAW EIS dari metrik staf.
     *
     * @param  Collection<int, DimStaff>  $staffList
     * @param  Collection<int, EisCriterion>  $criteria
     * @param  array<int, array<string, mixed>>  $metricsById
     * @return array{matrix:array,normalized:array,weights:array,weighted:array,scores:array,ranking:array}
     */
    public function buildSawResult(Collection $staffList, Collection $criteria, array $metricsById): array
    {
        if ($criteria->isEmpty() || $staffList->isEmpty()) {
            return ['matrix' => [], 'normalized' => [], 'weights' => [], 'weighted' => [], 'scores' => [], 'ranking' => []];
        }

        $decisionMatrix = [];
        $weights = [];
        $types = [];

        foreach ($criteria as $criterion) {
            $key = (int) $criterion->id;
            $default = config('eis.criteria.'.$criterion->code, []);
            $metric = $default['metric'] ?? 'total_sales';

            // Kumpulkan nilai nyata (non-null). Nilai null = "belum ada data" (mis. belum ada restock/respons),
            // jadi diisi nilai netral (rata-rata nilai yang ada) agar tidak jadi 100%/0 jam palsu di SAW.
            $realValues = [];
            foreach ($staffList as $staff) {
                $value = $metricsById[$staff->id][$metric] ?? null;
                if ($value !== null) {
                    $realValues[] = (float) $value;
                }
            }
            $neutral = $realValues === [] ? 0.0 : (array_sum($realValues) / count($realValues));

            foreach ($staffList as $staff) {
                $value = $metricsById[$staff->id][$metric] ?? null;
                $decisionMatrix[$staff->id][$key] = $value === null ? $neutral : (float) $value;
            }

            $weights[$key] = (float) $criterion->weight;
            $types[$key] = $criterion->type === 'cost' ? 'cost' : 'benefit';
        }

        return $this->saw->calculate($decisionMatrix, $weights, $types);
    }

    private function formatPercent(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }

    private function hasTargetFor(DimStaff $staff, string $period): bool
    {
        $target = StaffTarget::query()->where('employee_id', $staff->id)->where('period', $period)->first();

        return $target !== null && ((float) $target->sales_target > 0 || (int) $target->transaction_target > 0);
    }

    /**
     * Pastikan target periode berjalan ada (idempoten).
     * Dipanggil oleh eis:sync agar capaian tidak 0% palsu karena target kosong.
     * Sumber: target periode sebelumnya per staf; jika belum ada, baseline dari omzet aktual periode berjalan.
     */
    private function ensureCurrentPeriodTargets(string $period): void
    {
        $period = $this->normalizePeriod($period);
        $start = $this->periodAnchor($period);
        $previous = $start->copy()->subMonth()->format('Y-m');

        foreach ($this->sourceEmployees() as $employee) {
            $existing = StaffTarget::query()->where('employee_id', $employee->id)->where('period', $period)->first();
            if ($existing && ((float) $existing->sales_target > 0 || (int) $existing->transaction_target > 0)) {
                continue;
            }

            $prev = StaffTarget::query()->where('employee_id', $employee->id)->where('period', $previous)->first();
            $salesTarget = (float) ($prev?->sales_target ?? 0);
            $transactionTarget = (int) ($prev?->transaction_target ?? 0);

            if ($salesTarget <= 0 && $transactionTarget <= 0) {
                // Baseline konservatif: omzet/transaksi aktual bulan berjalan (bila ada), dibulatkan.
                $actual = $this->completedTransactionQuery($employee)
                    ->whereBetween('date', $this->periodBounds($period))
                    ->selectRaw('COALESCE(SUM(total),0) as omzet, COUNT(*) as cnt')
                    ->first();
                $actualSales = (float) ($actual->omzet ?? 0);
                $actualCount = (int) ($actual->cnt ?? 0);
                $salesTarget = $actualSales > 0 ? (ceil($actualSales / 100000) * 100000) : 0;
                $transactionTarget = $actualCount > 0 ? $actualCount : 0;
            }

            // Jangan buat target nol kosong (biarkan "Belum ada target" tampil jujur).
            if ($salesTarget <= 0 && $transactionTarget <= 0) {
                continue;
            }

            StaffTarget::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'period' => $period],
                [
                    'sales_target' => $salesTarget,
                    'transaction_target' => $transactionTarget,
                ]
            );
        }
    }
}
