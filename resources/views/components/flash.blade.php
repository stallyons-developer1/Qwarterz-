@if (session('error'))
    <p class="rounded-xl border border-rose-300/30 bg-rose-500/15 px-4 py-3 text-sm text-rose-100" role="alert">{{ session('error') }}</p>
@endif
@if (session('status') && ! in_array(session('status'), ['profile-information-updated', 'password-updated', 'verification-link-sent'], true))
    <p class="qz-status">{{ session('status') }}</p>
@endif
