<x-auth-card title="Log in" subtitle="Save your results and beat your best times.">
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-4">
        @csrf
        <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <x-field name="password" label="Password" type="password" autocomplete="current-password" required />

        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remember" class="size-4 accent-sky-300" @checked(old('remember'))>
                Remember me
            </label>
            <a href="{{ route('password.request') }}" class="qz-link">Forgot password?</a>
        </div>

        <button type="submit" class="qz-btn w-full">Log in</button>
        <p class="text-center text-sm text-slate-300">
            New here? <a href="{{ route('register') }}" class="qz-link">Create an account</a>
        </p>
    </form>
</x-auth-card>
