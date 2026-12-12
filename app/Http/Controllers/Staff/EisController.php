<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\EisFilterRequest;
use App\Models\DimStaff;
use App\Models\StaffPerformanceSnapshot;
use App\Services\EisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class EisController extends Controller
{
    public function __construct(private readonly EisService $eis) {}

    public function index(EisFilterRequest $request): View
    {
        $staff = $this->staff($request);
        $period = $this->eis->normalizePeriod($request->period());

        if ($staff && StaffPerformanceSnapshot::query()
            ->where('employee_id', $staff->id)
            ->where('period', $period)
            ->doesntExist() && $this->eis->hasEisData()) {
            $this->eis->buildSnapshots($period);
        }

        $detail = $staff ? $this->eis->myPerformance($staff, $period) : [
            'period' => $period,
            'target' => null,
            'snapshot' => null,
            'live_metrics' => null,
            'is_current_period' => $period === now()->format('Y-m'),
            'transactions' => collect(),
            'restocks' => collect(),
            'activity_logs' => collect(),
            'exceptions' => collect(),
            'trend' => ['labels' => [], 'datasets' => []],
        ];

        return view('staff.eis-kinerja-saya', array_merge($detail, [
            'period' => $period,
            'periods' => $this->periodOptions(),
            'activityMix' => $staff ? $this->eis->myActivityMix($staff, $period) : ['labels' => [], 'data' => []],
            'hasEisData' => $this->eis->hasEisData(),
            'last_synced_at' => $this->eis->lastSyncedAt()?->toIso8601String(),
        ]));
    }

    public function data(EisFilterRequest $request, string $name): JsonResponse
    {
        $staff = $this->staff($request);
        $period = $this->eis->normalizePeriod($request->period());
        $detail = $staff ? $this->eis->myPerformance($staff, $period) : null;

        $data = match ($name) {
            'summary' => [
                'period' => $period,
                'snapshot' => $detail['snapshot'] ?? null,
            ],
            'trend' => $detail['trend'] ?? ['labels' => [], 'datasets' => []],
            'activity-mix' => $staff ? $this->eis->myActivityMix($staff, $period) : ['labels' => [], 'data' => []],
            'history' => [
                'transactions' => $detail['transactions'] ?? [],
                'restocks' => $detail['restocks'] ?? [],
                'activity_logs' => $detail['activity_logs'] ?? [],
            ],
            default => abort(404),
        };

        return response()->json($data);
    }

    private function staff(Request $request): ?DimStaff
    {
        $employee = $request->user()?->employee;
        if ($employee === null) {
            return null;
        }

        // Dimensi staf berada di DB EIS (sinkron dari DB utama).
        $staff = DimStaff::query()->find($employee->id);
        if ($staff) {
            return $staff;
        }

        // Fallback aman: jika belum ada di dim_staff tapi ada di DB utama, tampilkan profil dasar.
        return new DimStaff([
            'id' => $employee->id,
            'user_id' => $employee->user_id,
            'name' => $employee->name,
            'jabatan' => $employee->position,
        ]);
    }

    private function periodOptions(): Collection
    {
        return collect(range(0, (int) config('eis.filter.max_months', 24) - 1))
            ->map(fn (int $months) => now()->subMonths($months)->format('Y-m'));
    }
}
