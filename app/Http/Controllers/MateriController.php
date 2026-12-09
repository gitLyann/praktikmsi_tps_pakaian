<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class MateriController extends Controller
{
    public function index(): View
    {
        $materi = collect(config('materi', []))->map(function (array $item): array {
            $item['menu'] = collect($item['menu'] ?? [])
                ->filter(function (array $menu): bool {
                    $roles = $menu['roles'] ?? [];
                    $user = auth()->user();

                    return $user && (empty($roles) || in_array($user->role, $roles, true));
                })
                ->values()
                ->all();

            return $item;
        })->all();

        return view('materi.peta', [
            'title' => 'Peta Materi',
            'materi' => $materi,
            'activeRoute' => 'materi.peta',
            'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
        ]);
    }
}
