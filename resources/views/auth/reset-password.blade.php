<x-auth-card title="Choose a new password">
    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-field name="email" label="Email" type="email" :value="$request->email" autocomplete="email" required />
        <x-field name="password" label="New password" type="password" autocomplete="new-password" required autofocus />
        <x-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <button type="submit" class="qz-btn w-full">Save new password</button>
    </form>
</x-auth-card>
