{{-- Invite friends (Q12 default: the player's own SMS app, no SMS provider). --}}
@php
    $link = route('register');
    $text = "Come play {$edition->siteName()} with me, a calming color puzzle: {$link}";
@endphp
<dialog class="qz-dialog" data-qz-invite aria-labelledby="qz-invite-title">
    <h2 id="qz-invite-title" class="text-xl font-extrabold">Invite friends</h2>
    <p class="mt-1 text-sm text-slate-300">Send a friend the link. When they join, challenge them!</p>
    <div class="mt-5 flex flex-col gap-2">
        <a class="qz-btn" href="sms:?&body={{ rawurlencode($text) }}">Text a friend (SMS)</a>
        <button type="button" class="qz-btn-ghost" data-qz-share data-text="{{ $text }}" data-url="{{ $link }}" hidden>Share…</button>
        <button type="button" class="qz-btn-ghost" data-qz-copy data-url="{{ $link }}">Copy link</button>
        <button type="button" class="qz-link mt-2 text-sm" data-qz-close-invite>Close</button>
    </div>
</dialog>
