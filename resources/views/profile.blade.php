<x-layout title="Profile">
    <section class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 px-4 py-6">
        <div class="flex items-center gap-4">
            <x-avatar :user="$user" class="size-16 text-2xl" />
            <div>
                <h1 class="text-2xl font-extrabold">{{ $user->name }}</h1>
                <p class="text-sm text-slate-300">
                    {{ $user->countryName() ?? 'No country set' }} ·
                    <a href="{{ route('history') }}" class="qz-link">History &amp; best times</a>
                </p>
            </div>
        </div>

        @if ($ranking)
            <div class="qz-panel flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4" data-qz-rank-card>
                @if ($ranking['ranked'])
                    <div><p class="qz-stat-label">Rating</p><p class="text-2xl font-extrabold">{{ $user->rating }}</p></div>
                    <div><p class="qz-stat-label">{{ $user->countryName() ?? 'Country' }}</p><p class="text-2xl font-extrabold">{{ $ranking['national'] ? '#'.$ranking['national'] : '—' }}</p></div>
                    <div><p class="qz-stat-label">Worldwide</p><p class="text-2xl font-extrabold">{{ $ranking['world'] ? '#'.$ranking['world'] : '—' }}</p></div>
                    <div><p class="qz-stat-label">W · L · D</p><p class="text-lg font-bold">{{ $user->ranked_wins }} · {{ $user->ranked_losses }} · {{ $user->ranked_draws }}</p></div>
                    <a href="{{ route('rankings') }}" class="qz-btn-ghost ml-auto text-sm">Rankings</a>
                    @if (! $ranking['world'])
                        <p class="w-full text-xs text-slate-400">Win a ranked duel in Multiplayer to get your rank.{{ $user->country ? '' : ' Set your country below to be ranked nationally.' }}</p>
                    @endif
                @else
                    <p class="text-sm">Get ranked in your country with the <strong>Ranked plan</strong> (${{ number_format(config('qwarterz.plans.ranked.amount'), 2) }}/month).</p>
                    <a href="{{ route('plans') }}" class="qz-btn ml-auto px-4 py-2 text-sm">See plans</a>
                @endif
            </div>
        @endif

        @if (! $user->hasVerifiedEmail())
            <div class="qz-panel flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm">
                <span>Please confirm your email address. Check your inbox for the link.</span>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="qz-btn-ghost text-sm">Send link again</button>
                </form>
            </div>
        @endif
        @if (session('status') === 'verification-link-sent')
            <p class="qz-status">A new confirmation link is on its way.</p>
        @endif

        {{-- Profile information (Fortify: PUT /user/profile-information) --}}
        <form method="POST" action="{{ route('user-profile-information.update') }}" enctype="multipart/form-data" class="qz-panel flex flex-col gap-4 p-5 sm:p-6">
            @csrf
            @method('PUT')
            <h2 class="text-lg font-extrabold">Profile</h2>
            @if (session('status') === 'profile-information-updated')
                <p class="qz-status">Profile saved.</p>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="name" label="Display name" :value="$user->name" bag="updateProfileInformation" maxlength="40" required />
                <x-field name="email" label="Email" type="email" :value="$user->email" bag="updateProfileInformation" required />
            </div>
            <x-country-select :countries="$countries" :value="$user->country" bag="updateProfileInformation" />

            <div class="flex flex-wrap items-end gap-4">
                <div class="min-w-0 flex-1">
                    <x-field name="avatar" label="Picture" type="file" accept="image/png,image/jpeg,image/webp" bag="updateProfileInformation" class="qz-input text-sm" hint="JPG, PNG or WebP, up to 4 MB. It is cropped to a square." />
                </div>
                @if ($user->avatar_path)
                    <label class="mb-2 flex items-center gap-2 text-sm">
                        <input type="checkbox" name="remove_avatar" value="1" class="size-4 accent-sky-300">
                        Remove picture
                    </label>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="qz-btn">Save profile</button>
                <button type="button" class="qz-btn-ghost" data-qz-open-settings>Sound &amp; background</button>
            </div>
        </form>

        {{-- Password (Fortify: PUT /user/password) --}}
        <form method="POST" action="{{ route('user-password.update') }}" class="qz-panel flex flex-col gap-4 p-5 sm:p-6">
            @csrf
            @method('PUT')
            <h2 class="text-lg font-extrabold">Password</h2>
            @if (session('status') === 'password-updated')
                <p class="qz-status">Password changed.</p>
            @endif
            <x-field name="current_password" label="Current password" type="password" bag="updatePassword" autocomplete="current-password" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="password" label="New password" type="password" bag="updatePassword" autocomplete="new-password" required />
                <x-field name="password_confirmation" label="Confirm new password" type="password" bag="updatePassword" autocomplete="new-password" required />
            </div>
            <div><button type="submit" class="qz-btn">Change password</button></div>
        </form>
    </section>
</x-layout>
