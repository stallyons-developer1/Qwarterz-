<x-auth-card title="Check your email" subtitle="Please confirm your email address with the link we sent you.">
    @if (session('status') === 'verification-link-sent')
        <p class="qz-status mb-4">A new link is on its way.</p>
    @endif

    <div class="flex flex-col gap-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="qz-btn w-full">Send the link again</button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="text-center">
            @csrf
            <button type="submit" class="qz-link text-sm">Log out</button>
        </form>
    </div>
</x-auth-card>
