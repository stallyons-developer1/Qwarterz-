<x-admin title="Content" heading="Site content">
    <p class="-mt-2 text-sm text-slate-300">Changes show on the site right away, on both Qwarterz.com and Breeze.</p>

    {{-- Text lists --}}
    <div class="grid gap-5 lg:grid-cols-3">
        @foreach ($lists as $key => $list)
            <form method="POST" action="{{ route('admin.content.lists.update', $key) }}" class="qz-panel flex flex-col gap-3 p-5">
                @csrf
                @method('PUT')
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-lg font-extrabold">{{ $list['label'] }}</h2>
                    <span class="qz-badge {{ $list['custom'] ? 'is-paid' : 'is-soon' }}">{{ $list['custom'] ? 'Edited' : 'Original' }}</span>
                </div>
                <p class="text-xs text-slate-400">
                    @switch($key)
                        @case('affirmations') Spoken by the calm voice during games. One phrase per line. @break
                        @case('failure_messages') Shown (and spoken) when a player gives up. One per line. @break
                        @default Hidden in chat and messages (f*ck, sh1t and similar spellings too). One word per line.
                    @endswitch
                </p>
                <label class="sr-only" for="list-{{ $key }}">{{ $list['label'] }}</label>
                <textarea id="list-{{ $key }}" name="items" rows="14" class="qz-input font-mono text-sm" spellcheck="{{ $key === 'profanity_words' ? 'false' : 'true' }}">{{ implode("\n", $list['items']) }}</textarea>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="qz-btn px-5 py-2 text-sm">Save</button>
                    <span class="text-xs text-slate-400">{{ count($list['items']) }} lines</span>
                </div>
            </form>
        @endforeach
    </div>
    <div class="-mt-2 flex flex-wrap gap-2">
        @foreach ($lists as $key => $list)
            @if ($list['custom'])
                <form method="POST" action="{{ route('admin.content.lists.reset', $key) }}" onsubmit="return confirm('Go back to the original list? Your edits are lost.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="qz-btn-ghost px-4 py-1.5 text-xs">Reset {{ strtolower($list['label']) }} to the original</button>
                </form>
            @endif
        @endforeach
    </div>

    {{-- Backgrounds --}}
    <section class="qz-panel flex flex-col gap-4 p-5">
        <h2 class="text-lg font-extrabold">Space backgrounds</h2>
        <p class="-mt-2 text-xs text-slate-400">Players pick one in Settings, or get a random one with every board. Hidden backgrounds aren't offered.</p>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ($backgrounds as $key => $background)
                <figure @class(['flex flex-col gap-2 rounded-xl border border-white/10 p-2', 'opacity-45' => $background['hidden']])>
                    <img src="{{ $background['thumb'] }}" alt="" class="aspect-[8/5] w-full rounded-lg object-cover">
                    <figcaption class="text-xs font-bold">{{ $background['name'] }}{{ $background['builtIn'] ? '' : ' (uploaded)' }}</figcaption>
                    <div class="flex flex-wrap gap-1.5">
                        <form method="POST" action="{{ route('admin.content.backgrounds.toggle', $key) }}">
                            @csrf
                            <button type="submit" class="qz-btn-ghost px-3 py-1 text-xs">{{ $background['hidden'] ? 'Show' : 'Hide' }}</button>
                        </form>
                        @unless ($background['builtIn'])
                            <form method="POST" action="{{ route('admin.content.backgrounds.destroy', $key) }}" onsubmit="return confirm('Delete this background?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="qz-btn-ghost px-3 py-1 text-xs">Delete</button>
                            </form>
                        @endunless
                    </div>
                </figure>
            @endforeach
        </div>
        <form method="POST" action="{{ route('admin.content.backgrounds.store') }}" enctype="multipart/form-data" class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]">
            @csrf
            <x-field name="name" label="New background name" required maxlength="60" placeholder="e.g. Andromeda Galaxy" />
            <x-field name="image" label="Image (at least 1280×720)" type="file" accept="image/jpeg,image/png,image/webp" required />
            <button type="submit" class="qz-btn px-5 py-2 text-sm">Upload</button>
        </form>
        <p class="-mt-2 text-xs text-slate-400">Use images you have the rights to. NASA/ESA images are free to use with credit (shown in the footer).</p>
    </section>

    {{-- Music --}}
    <section class="qz-panel flex flex-col gap-4 p-5">
        <h2 class="text-lg font-extrabold">Music</h2>
        @if ($music)
            <p class="text-sm text-slate-300">Players hear <strong>{{ $music['name'] }}</strong> on a loop (at their own music volume).</p>
            <audio controls preload="none" src="{{ $music['url'] }}" class="w-full max-w-md"></audio>
            <form method="POST" action="{{ route('admin.content.music.destroy') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="qz-btn-ghost px-4 py-1.5 text-sm">Remove and use the generated music</button>
            </form>
        @else
            <p class="text-sm text-slate-300">Players hear the calm music the game generates. Upload a track to use it instead.</p>
        @endif
        <form method="POST" action="{{ route('admin.content.music.store') }}" enctype="multipart/form-data" class="grid items-end gap-3 sm:grid-cols-[1fr_auto]">
            @csrf
            <x-field name="music" label="Music file (MP3, OGG, M4A or WAV, up to 20 MB)" type="file" accept="audio/mpeg,audio/ogg,audio/mp4,audio/x-m4a,audio/wav" required />
            <button type="submit" class="qz-btn px-5 py-2 text-sm">Upload</button>
        </form>
        <p class="-mt-2 text-xs text-slate-400">Only use music you have the rights to.</p>
    </section>
</x-admin>
