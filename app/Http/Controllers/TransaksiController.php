<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Product;
use App\Models\Transaction;
use App\Services\EisActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TransaksiController extends Controller
{
    public function __construct(private readonly EisActivityLogger $eisLogger) {}

    public function index(Request $request): View
    {
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        $status = $request->query('status');

        $query = Transaction::query()
            ->with(['customer', 'payment', 'employee'])
            ->withCount('details')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'processing' THEN 1 WHEN status = 'completed' THEN 2 ELSE 3 END")
            ->latest('date')
            ->latest('id');

        if (is_string($dari) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $query->whereDate('date', '>=', $dari);
        }

        if (is_string($sampai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $query->whereDate('date', '<=', $sampai);
        }

        $allowedStatuses = [
            Transaction::STATUS_PENDING,
            Transaction::STATUS_PROCESSING,
            Transaction::STATUS_COMPLETED,
            Transaction::STATUS_CANCELLED,
        ];
        if (is_string($status) && in_array($status, $allowedStatuses, true)) {
            $query->where('status', $status);
        }

        $transactions = $query->paginate(15)->withQueryString();

        return view('staff.transaksi', [
            'title' => 'Transaksi Penjualan',
            'transactions' => $transactions,
            'filters' => [
                'dari' => is_string($dari) ? $dari : '',
                'sampai' => is_string($sampai) ? $sampai : '',
                'status' => is_string($status) ? $status : '',
            ],
            'statusOptions' => Transaction::STATUS_LABELS,
        ]);
    }

    public function show(Transaction $transaction): View
    {
        $transaction->load(['customer', 'employee', 'details.product', 'payment']);

        return view('staff.transaksi-detail', [
            'title' => 'Detail Transaksi #'.$transaction->id,
            'transaction' => $transaction,
        ]);
    }

    public function confirm(Request $request, Transaction $transaction): RedirectResponse
    {
        $staff = $this->requireStaff($request);

        $updated = DB::transaction(function () use ($transaction, $staff) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Transaction::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi ini tidak bisa dikonfirmasi (status saat ini: '.Transaction::statusLabel((string) $locked->status).').',
                ]);
            }

            $locked->forceFill([
                'status' => Transaction::STATUS_PROCESSING,
                'employee_id' => $staff->employee_id,
                'confirmed_at' => now(),
            ])->save();

            if ($locked->payment) {
                $locked->payment->forceFill(['status' => 'confirmed'])->save();
            }

            return $locked;
        });

        $this->eisLogger->logTransactionConfirmed($updated, $staff->employee_id);

        return back()->with('success', 'Transaksi #'.$updated->id.' dikonfirmasi dan sedang diproses.');
    }

    public function complete(Request $request, Transaction $transaction): RedirectResponse
    {
        $staff = $this->requireStaff($request);

        $updated = DB::transaction(function () use ($transaction, $staff) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Transaction::STATUS_PROCESSING) {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi ini tidak bisa diselesaikan (status saat ini: '.Transaction::statusLabel((string) $locked->status).').',
                ]);
            }

            // Pastikan employee_id terisi (fallback bila data lama).
            $employeeId = $locked->employee_id ?: $staff->employee_id;

            $locked->forceFill([
                'status' => Transaction::STATUS_COMPLETED,
                'employee_id' => $employeeId,
                'completed_at' => now(),
                'confirmed_at' => $locked->confirmed_at ?: now(),
            ])->save();

            if ($locked->payment) {
                $locked->payment->forceFill(['status' => 'paid'])->save();
            }

            return $locked;
        });

        $this->eisLogger->logTransaction($updated);
        $this->eisLogger->logTransactionCompleted($updated);

        return back()->with('success', 'Transaksi #'.$updated->id.' ditandai selesai.');
    }

    public function cancel(Request $request, Transaction $transaction): RedirectResponse
    {
        $staff = $this->requireStaff($request);

        $data = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:255'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan wajib diisi.',
        ]);

        $updated = DB::transaction(function () use ($transaction, $staff, $data) {
            $locked = Transaction::query()
                ->whereKey($transaction->id)
                ->with('details')
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi ini tidak bisa dibatalkan (status saat ini: '.Transaction::statusLabel((string) $locked->status).').',
                ]);
            }

            // Kembalikan stok (stok sebelumnya dikurangi saat checkout sebagai reservasi).
            foreach ($locked->details as $detail) {
                $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
                if ($product) {
                    $product->increment('stock', (int) $detail->quantity);
                }
            }

            $locked->forceFill([
                'status' => Transaction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => Auth::id(),
                'cancel_reason' => $data['cancel_reason'],
                'employee_id' => $locked->employee_id ?: $staff->employee_id,
            ])->save();

            if ($locked->payment) {
                $locked->payment->forceFill(['status' => 'cancelled'])->save();
            }

            return $locked;
        });

        $this->eisLogger->logTransactionCancelled($updated, $staff->employee_id);

        return back()->with('success', 'Transaksi #'.$updated->id.' dibatalkan dan stok dikembalikan.');
    }

    /**
     * Pastikan user login adalah staff dan punya record employee.
     */
    private function requireStaff(Request $request): object
    {
        $user = $request->user();
        if (! $user || $user->role !== 'staff') {
            abort(403, 'Hanya staf yang dapat mengonfirmasi transaksi.');
        }

        $employeeId = Employee::query()->where('user_id', $user->id)->value('id');
        if ($employeeId === null) {
            abort(403, 'Akun staf tidak memiliki data karyawan.');
        }

        return (object) ['user_id' => $user->id, 'employee_id' => (int) $employeeId];
    }
}
