<x-auth-card title="Create your account" subtitle="Your results and best times are saved to your account.">
    <form method="POST" action="{{ route('register') }}" class="flex flex-col gap-4">
        @csrf
        <x-field name="name" label="Display name" autocomplete="nickname" maxlength="40" required autofocus hint="Other players will see this name." />
        <x-field name="email" label="Email" type="email" autocomplete="email" required />
        <x-country-select :countries="$countries" />
        <x-field name="password" label="Password" type="password" autocomplete="new-password" required />
        <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />

        <button type="submit" class="qz-btn w-full">Create account</button>
        <p class="text-center text-sm text-slate-300">
            Already have an account? <a href="{{ route('login') }}" class="qz-link">Log in</a>
        </p>
    </form>
</x-auth-card>
