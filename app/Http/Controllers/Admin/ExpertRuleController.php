<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpertConsultation;
use App\Models\ExpertRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExpertRuleController extends Controller
{
    public function index(): View
    {
        $rules = ExpertRule::query()->orderByDesc('is_active')->orderByDesc('priority')->orderBy('name')->get();
        $consultations = ExpertConsultation::query()->with('user')->latest()->limit(20)->get();

        $summary = [
            'total' => ExpertConsultation::query()->count(),
            'fallback' => ExpertConsultation::query()->where('is_fallback', true)->count(),
            'avg_confidence' => (int) round((float) (ExpertConsultation::query()->avg('confidence') ?? 0)),
            'active_rules' => ExpertRule::query()->where('is_active', true)->count(),
        ];

        return view('admin.es-rules', [
            'title' => 'Aturan Pakar (ES)',
            'sidebar' => true,
            'activeRoute' => 'admin.es.rules.index',
            'dashboardRoute' => 'admin.dashboard',
            'rules' => $rules,
            'consultations' => $consultations,
            'summary' => $summary,
        ]);
    }

    public function toggle(ExpertRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => ! $rule->is_active]);

        return back()->with('success', 'Status aturan "'.$rule->name.'" diperbarui.');
    }
}
