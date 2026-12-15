<?php

namespace App\Http\Controllers;

use App\Services\ExpertSystemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpertConsultationController extends Controller
{
    public function __construct(private readonly ExpertSystemService $service) {}

    public function start(Request $request): View|RedirectResponse
    {
        $answers = (array) $request->session()->get(ExpertSystemService::SESSION_KEY, []);
        $state = $this->service->wizardState($answers);

        if ($state['total'] === 0) {
            return view('toko.konsultasi', [
                'title' => 'Konsultasi Gaya',
                'activeNav' => 'konsultasi',
                'heading' => 'Konsultasi Gaya',
                'subheading' => 'Jawab beberapa pertanyaan untuk mendapatkan rekomendasi outfit yang cocok.',
                'mode' => 'empty',
                'question' => null,
                'answers' => [],
                'progress' => 0,
                'currentIndex' => 0,
                'total' => 0,
                'selectedValue' => null,
            ]);
        }

        if ($state['isComplete']) {
            return redirect()->route('toko.konsultasi.hasil');
        }

        $current = $state['next'];
        $currentIndex = $state['answered'] + 1;

        return view('toko.konsultasi', [
            'title' => 'Konsultasi Gaya',
            'activeNav' => 'konsultasi',
            'heading' => 'Konsultasi Gaya',
            'subheading' => 'Jawab beberapa pertanyaan untuk mendapatkan rekomendasi outfit yang cocok.',
            'mode' => 'question',
            'question' => $current,
            'answers' => $answers,
            'progress' => $state['progress'],
            'currentIndex' => $currentIndex,
            'total' => $state['total'],
            'selectedValue' => $answers[$current?->code] ?? null,
        ]);
    }

    public function answer(Request $request): RedirectResponse
    {
        $answers = (array) $request->session()->get(ExpertSystemService::SESSION_KEY, []);
        $state = $this->service->wizardState($answers);
        $current = $state['next'];

        if (! $current) {
            return redirect()->route('toko.konsultasi.hasil');
        }

        $allowed = $current->options->pluck('code')->map(fn ($v) => (string) $v)->all();
        $validated = $request->validate([
            'attribute_code' => ['required', 'string', 'in:'.$current->code],
            'value' => ['required', 'string', 'in:'.implode(',', $allowed)],
        ], [
            'value.required' => 'Pilih salah satu jawaban untuk melanjutkan.',
            'value.in' => 'Pilihan jawaban tidak valid.',
        ]);

        $answers[$validated['attribute_code']] = $validated['value'];
        $request->session()->put(ExpertSystemService::SESSION_KEY, $answers);

        $nextState = $this->service->wizardState($answers);

        return $nextState['isComplete']
            ? redirect()->route('toko.konsultasi.hasil')
            : redirect()->route('toko.konsultasi.mulai');
    }

    public function back(Request $request): RedirectResponse
    {
        $answers = (array) $request->session()->get(ExpertSystemService::SESSION_KEY, []);
        if (empty($answers)) {
            return redirect()->route('toko.konsultasi.mulai');
        }

        $attributes = $this->service->wizardState([])['attributes'];
        $answeredCodes = $attributes->pluck('code')->filter(fn ($code) => array_key_exists($code, $answers))->values();
        $lastCode = $answeredCodes->last();
        if ($lastCode) {
            unset($answers[$lastCode]);
            $request->session()->put(ExpertSystemService::SESSION_KEY, $answers);
        }

        return redirect()->route('toko.konsultasi.mulai');
    }

    public function result(Request $request): View|RedirectResponse
    {
        $answers = (array) $request->session()->get(ExpertSystemService::SESSION_KEY, []);
        $state = $this->service->wizardState($answers);

        if ($state['answered'] === 0) {
            return redirect()->route('toko.konsultasi.mulai');
        }

        $evaluation = $this->service->evaluate($answers);
        $storedId = $request->session()->get(ExpertSystemService::SESSION_KEY.'_result_id');
        $fingerprint = md5(json_encode($answers));
        $storedFingerprint = $request->session()->get(ExpertSystemService::SESSION_KEY.'_fingerprint');

        if ($state['isComplete'] && ($storedId === null || $storedFingerprint !== $fingerprint)) {
            $consultation = $this->service->saveConsultation($evaluation, auth()->id());
            $request->session()->put(ExpertSystemService::SESSION_KEY.'_result_id', $consultation->id);
            $request->session()->put(ExpertSystemService::SESSION_KEY.'_fingerprint', $fingerprint);
        }

        return view('toko.konsultasi', [
            'title' => 'Hasil Konsultasi Gaya',
            'activeNav' => 'konsultasi',
            'heading' => 'Hasil Konsultasi Gaya',
            'subheading' => 'Rekomendasi outfit berdasarkan jawaban kamu.',
            'mode' => 'result',
            'answers' => $answers,
            'answerLabels' => $this->service->answerLabels($answers),
            'progress' => 100,
            'currentIndex' => $state['total'],
            'total' => $state['total'],
            'evaluation' => $evaluation,
            'products' => $evaluation['recommendations'],
        ]);
    }

    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget([ExpertSystemService::SESSION_KEY, ExpertSystemService::SESSION_KEY.'_result_id', ExpertSystemService::SESSION_KEY.'_fingerprint']);

        return redirect()->route('toko.konsultasi.mulai')->with('success', 'Konsultasi dimulai ulang.');
    }
}
