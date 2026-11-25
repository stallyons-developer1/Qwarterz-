// Seeded random numbers (mulberry32).
// Must stay bit-for-bit identical to app/Game/Rng.php — the server replays games with the same seed.

export function createRng(seed) {
    let a = seed >>> 0;

    const next = () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = Math.imul(a ^ (a >>> 15), 1 | a) >>> 0;
        t = ((t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t) >>> 0;
        return (t ^ (t >>> 14)) >>> 0;
    };

    return {
        /** Next unsigned 32-bit integer. */
        next,
        /** Integer in [0, n). */
        int: (n) => next() % n,
    };
}
