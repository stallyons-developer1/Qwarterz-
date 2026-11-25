<x-layout>
    <section class="mx-auto flex w-full max-w-3xl flex-1 flex-col items-center justify-center gap-6 px-4 py-10 text-center">
        <x-logo-mark class="size-28 drop-shadow-[0_0_24px_rgba(159,216,255,.35)]" />
        <h1 class="text-4xl font-extrabold tracking-tight sm:text-5xl">{{ $edition->siteName() }}</h1>
        <p class="max-w-xl text-slate-300">
            Gather spheres of the same color into the same Quarter. Breathe, take your time, and enjoy the journey.
        </p>
    </section>
</x-layout>
