@props(['at'])
{{-- A server time shown in the viewer's own time zone (app.js); UTC until the script runs. --}}
<time datetime="{{ $at->toIso8601String() }}" data-qz-local-time {{ $attributes }}>{{ $at->copy()->utc()->format('M j, Y g:i A') }} UTC</time>
