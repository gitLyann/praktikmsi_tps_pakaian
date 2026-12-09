<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransaksiController extends Controller
{
    public function index(Request $request): View
    {
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        $status = $request->query('status');

        $query = Transaction::query()
            ->with(['customer', 'payment'])
            ->withCount('details')
            ->latest('date')
            ->latest('id');

        if (is_string($dari) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $query->whereDate('date', '>=', $dari);
        }

        if (is_string($sampai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $query->whereDate('date', '<=', $sampai);
        }

        $allowedStatuses = ['pending', 'selesai', 'dibatalkan'];
        if (is_string($status) && in_array($status, $allowedStatuses, true)) {
            $query->where('status', $status);
        }

        $transactions = $query->paginate(15)->withQueryString();

        return view('staff.transaksi', [
            'title' => 'Transaksi Penjualan',
            'transactions' => $transactions,
            'filters' => [
                'dari' => $dari,
                'sampai' => $sampai,
                'status' => $status,
            ],
            'activeRoute' => 'staff.transaksi',
            'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
        ]);
    }

    public function show(Transaction $transaction): View
    {
        $transaction->load(['customer', 'employee', 'details.product', 'payment']);

        return view('staff.transaksi-detail', [
            'title' => 'Detail Transaksi',
            'transaction' => $transaction,
            'activeRoute' => 'staff.transaksi',
            'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
        ]);
    }
}
