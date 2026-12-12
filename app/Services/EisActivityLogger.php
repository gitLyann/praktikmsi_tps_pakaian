<?php

namespace App\Services;

use App\Models\DssRun;
use App\Models\Employee;
use App\Models\RestockRequest;
use App\Models\StaffActivityLog;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EisActivityLogger
{
    /**
     * Nilai employee_id yang disimpan pada transaksi.
     * - Skema lama (project ini): kolom transaksi.employee_id merujuk ke employees.id.
     * - Skema MySQL tertentu: bisa merujuk ke employees.user_id. Deteksi via FK (jika ada),
     *   fallback: cocokkan berdasarkan data karyawan.
     */
    public function transactionEmployeeValue(Employee $employee): int
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            try {
                $fk = DB::selectOne(
                    "SELECT REFERENCED_COLUMN_NAME col FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'employee_id' AND REFERENCED_TABLE_NAME = 'employees' LIMIT 1"
                );
                if ($fk && ($fk->col ?? null) === 'user_id') {
                    return (int) $employee->user_id;
                }
                if ($fk && ($fk->col ?? null) === 'id') {
                    return (int) $employee->id;
                }
            } catch (\Throwable $e) {
                // fallback di bawah
            }
        }

        // Default aman untuk skema project ini: transactions.employee_id = employees.id
        return (int) $employee->id;
    }

    public function resolveEmployeeIdFromTransaction(int $transactionEmployeeId): ?int
    {
        $employee = Employee::query()->find($transactionEmployeeId);
        if ($employee) {
            return (int) $employee->id;
        }

        return Employee::query()->where('user_id', $transactionEmployeeId)->value('id');
    }

    public function logTransaction(mixed $transaction): void
    {
        if (! $transaction instanceof Transaction) {
            return;
        }
        // Omzet/jumlah transaksi EIS dihitung dari transaksi COMPLETED yang punya employee_id.
        if (($transaction->status ?? null) !== 'completed' || ! $transaction->employee_id) {
            return;
        }

        $employeeId = $this->resolveEmployeeIdFromTransaction((int) $transaction->employee_id);

        if ($employeeId === null) {
            return;
        }

        $this->write(
            $employeeId,
            'transaction_processed',
            'transaction',
            (int) $transaction->id,
            $transaction->completed_at ?? $transaction->date ?? $transaction->created_at ?? now(),
            ['total' => (float) $transaction->total]
        );
    }

    public function logTransactionConfirmed(mixed $transaction, int $employeeId): void
    {
        if (! $transaction instanceof Model) {
            return;
        }
        $this->write(
            $employeeId,
            'transaction_confirmed',
            'transaction',
            (int) ($transaction->id ?? 0),
            $transaction->confirmed_at ?? now(),
            ['total' => (float) $transaction->total]
        );
    }

    public function logTransactionCompleted(mixed $transaction): void
    {
        if (! $transaction instanceof Model) {
            return;
        }
        if (! $transaction->employee_id) {
            return;
        }

        $employeeId = $this->resolveEmployeeIdFromTransaction((int) $transaction->employee_id);
        if ($employeeId === null) {
            return;
        }

        $this->write(
            $employeeId,
            'transaction_completed',
            'transaction',
            (int) ($transaction->id ?? 0),
            $transaction->completed_at ?? now(),
            ['total' => (float) $transaction->total]
        );
    }

    public function logTransactionCancelled(mixed $transaction, int $employeeId): void
    {
        if (! $transaction instanceof Model) {
            return;
        }
        $this->write(
            $employeeId,
            'transaction_cancelled',
            'transaction',
            (int) ($transaction->id ?? 0),
            $transaction->cancelled_at ?? now(),
            [
                'total' => (float) $transaction->total,
                'reason' => $transaction->cancel_reason,
            ]
        );
    }

    public function logRestockRequested(RestockRequest $request): void
    {
        $this->write(
            (int) $request->employee_id,
            'restock_requested',
            'restock_request',
            (int) ($request->id ?? 0),
            $request->created_at ?? now(),
            ['jumlah' => (int) $request->jumlah_restock]
        );
    }

    public function logRestockDecided(RestockRequest $request): void
    {
        if (! in_array($request->status, ['approved', 'rejected'], true)) {
            return;
        }

        $createdAt = $request->created_at ?? now();
        $updatedAt = $request->updated_at ?? $createdAt;

        $this->write(
            (int) $request->employee_id,
            'restock_decided',
            'restock_request',
            (int) ($request->id ?? 0),
            $updatedAt,
            [
                'status' => $request->status,
                'response_hours' => max(0, round($createdAt->diffInHours($updatedAt), 2)),
            ]
        );
    }

    public function logSupplierEvaluated(Model $score): void
    {
        $run = DssRun::query()->find($score->dss_run_id);
        $creatorId = $run?->created_by;

        if ($creatorId === null) {
            return;
        }

        $employeeId = Employee::query()->where('user_id', $creatorId)->value('id');

        if ($employeeId === null) {
            return;
        }

        $this->write(
            (int) $employeeId,
            'supplier_evaluated',
            'dss_supplier_score',
            (int) ($score->id ?? 0),
            $score->created_at ?? now(),
            ['dss_run_id' => (int) $score->dss_run_id]
        );
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function write(
        int $employeeId,
        string $activityType,
        string $referenceType,
        int $referenceId,
        mixed $occurredAt,
        ?array $meta = null
    ): void {
        if ($referenceId <= 0) {
            return;
        }
        try {
            // Tabel EIS ada di koneksi 'eis'; jangan tulis saat schema belum ada.
            if (! Schema::connection('eis')->hasTable('staff_activity_logs')) {
                return;
            }

            StaffActivityLog::query()->firstOrCreate(
                [
                    'employee_id' => $employeeId,
                    'activity_type' => $activityType,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                ],
                [
                    'occurred_at' => $occurredAt,
                    'meta' => $meta,
                ]
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
