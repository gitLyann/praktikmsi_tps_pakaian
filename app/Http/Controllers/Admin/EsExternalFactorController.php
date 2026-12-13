<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EsExternalFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EsExternalFactorController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $this->validateFactor($request);
        $validated['created_by'] = $request->user()?->id;
        $factor = EsExternalFactor::query()->create($validated);

        return $this->respond($request, $factor, 'Faktor eksternal "'.$factor->name.'" ditambahkan.');
    }

    public function update(Request $request, EsExternalFactor $factor): JsonResponse|RedirectResponse
    {
        $validated = $this->validateFactor($request);
        $factor->update($validated);

        return $this->respond($request, $factor->refresh(), 'Faktor eksternal "'.$factor->name.'" diperbarui.');
    }

    public function destroy(Request $request, EsExternalFactor $factor): JsonResponse|RedirectResponse
    {
        $name = $factor->name;
        $factor->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('admin.es')->with('success', 'Faktor eksternal "'.$name.'" dihapus.')->withFragment('faktor-eksternal');
    }

    /**
     * @return array<string,mixed>
     */
    private function validateFactor(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'in:musim,libur,promo,tren_pasar,lainnya'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'impact' => ['required', 'string', 'in:positive,negative,neutral'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
        ]);
    }

    private function respond(Request $request, EsExternalFactor $factor, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'item' => $this->payload($factor)]);
        }

        return redirect()->route('admin.es')->with('success', $message)->withFragment('faktor-eksternal');
    }

    /**
     * @return array<string,mixed>
     */
    private function payload(EsExternalFactor $factor): array
    {
        return [
            'id' => $factor->id,
            'name' => $factor->name,
            'category' => $factor->category,
            'category_label' => $factor->categoryLabel(),
            'start_date' => $factor->start_date?->toDateString(),
            'end_date' => $factor->end_date?->toDateString(),
            'impact' => $factor->impact,
            'impact_label' => $factor->impactLabel(),
            'description' => $factor->description,
        ];
    }
}
