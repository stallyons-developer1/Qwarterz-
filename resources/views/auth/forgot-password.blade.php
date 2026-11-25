<x-auth-card title="Forgot password" subtitle="We'll email you a link to choose a new password.">
    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
        @csrf
        <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <button type="submit" class="qz-btn w-full">Email me a reset link</button>
        <p class="text-center text-sm"><a href="{{ route('login') }}" class="qz-link">Back to log in</a></p>
    </form>
</x-auth-card>
