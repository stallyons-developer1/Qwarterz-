@php use App\Models\Contest; @endphp
<x-layout title="Contest rules">
    <section class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 px-4 py-6">
        <div>
            <a href="{{ route('contests.index') }}" class="qz-link text-sm">← All contests</a>
            <h1 class="mt-2 text-3xl font-extrabold">Dash Contest rules</h1>
            <p class="mt-1 text-sm text-slate-400">Each contest page shows its own entry fee, prizes, level and times. The usual amounts are below.</p>
        </div>

        <div class="qz-panel flex flex-col gap-4 px-6 py-5 text-slate-200 [&_h2]:text-lg [&_h2]:font-extrabold [&_li]:ml-5 [&_li]:list-disc">
            <h2>Entering</h2>
            <ul>
                <li>You need a Qwarterz.com account with a verified email address.</li>
                <li>The entry fee (usually {{ Contest::money($defaults['entry_fee']) }}) is paid by card through Stripe. One entry per player.</li>
                <li>Entries close when the contest starts. A payment that arrives after that is refunded in full.</li>
                <li>A contest runs only if at least {{ $defaults['min_players'] }} players have paid when entries close. Otherwise it is cancelled and <strong>every entry fee is refunded in full</strong>, automatically.</li>
            </ul>

            <h2>Playing</h2>
            <ul>
                <li>Every player gets the same {{ $defaults['games'] }} boards, on the contest's level, played one after another.</li>
                <li>You can play any time between the start and the end of the play window.</li>
                <li>A board stays hidden until you press <strong>Start</strong>. The clock starts then and keeps running even if you leave the page, so start when you are ready.</li>
                <li>Each board can be played once. Giving up ends that board with the points you have.</li>
                <li>Boards still unsolved when the play window closes count as not solved.</li>
                <li>Every result is checked by replaying your moves on our server. Results that can't be checked don't count.</li>
            </ul>

            <h2>Winning</h2>
            <ul>
                <li>Most boards solved wins.</li>
                <li>Equal boards solved: the lowest total time on the solved boards wins.</li>
                <li>Still equal: the most points wins, then whoever finished all boards first.</li>
                <li>Usual prizes: 1st {{ Contest::money($defaults['prizes'][0]) }}, 2nd {{ Contest::money($defaults['prizes'][1]) }}, 3rd {{ Contest::money($defaults['prizes'][2]) }}. A prize needs at least one solved board.</li>
                <li>Winners are contacted by email and paid by the Qwarterz team, usually within 14 days.</li>
            </ul>

            <h2>Fair play</h2>
            <ul>
                <li>One account per person. Bots, scripts, shared accounts or any kind of cheating lead to disqualification without a refund and a ban.</li>
                <li>The Qwarterz team's decision on results is final.</li>
            </ul>
        </div>
    </section>
</x-layout>
