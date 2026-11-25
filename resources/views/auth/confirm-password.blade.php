<x-auth-card title="Confirm your password" subtitle="Please confirm your password to continue.">
    <form method="POST" action="{{ route('password.confirm') }}" class="flex flex-col gap-4">
        @csrf
        <x-field name="password" label="Password" type="password" autocomplete="current-password" required autofocus />
        <button type="submit" class="qz-btn w-full">Confirm</button>
    </form>
</x-auth-card>
