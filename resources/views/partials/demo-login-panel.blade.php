@if(config('demo.enabled'))
    @php($demoAccounts = (array) config('demo.accounts', []))
    <div class="lm-demo-panel {{ $compact ?? false ? 'lm-demo-panel--compact' : '' }}" aria-label="Login demo">
        <div class="lm-demo-head">
            <span class="lm-demo-kicker">Mode Demo</span>
            <p class="lm-demo-title">Login cepat 1 klik</p>
            <p class="lm-demo-sub">Masuk sebagai akun demo untuk mencoba peran aplikasi.</p>
        </div>
        <div class="lm-demo-actions">
            @foreach(['pelanggan', 'staff', 'manager'] as $demoRole)
                @continue(! isset($demoAccounts[$demoRole]))
                <form method="POST" action="{{ route('demo.login', ['role' => $demoRole]) }}" class="lm-demo-form">
                    @csrf
                    <button type="submit" class="lm-demo-btn lm-demo-btn--{{ $demoRole }}">
                        <span class="lm-demo-btn-label">{{ $demoAccounts[$demoRole]['label'] ?? ucfirst($demoRole) }}</span>
                        <span class="lm-demo-btn-hint">Masuk demo</span>
                    </button>
                </form>
            @endforeach
        </div>
    </div>
@endif
