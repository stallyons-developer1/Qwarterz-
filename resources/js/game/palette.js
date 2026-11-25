// Calming sphere colors (no bright, intense red). Each game picks 8 of these at random.
// M3 refines this palette with the client; keep families clearly different from each other.

import { createRng } from './rng.js';

export const COLOR_FAMILIES = [
    { name: 'Blue', hex: '#3f7fdc' },
    { name: 'Light Blue', hex: '#80d0f4' },
    { name: 'Teal', hex: '#2db5a3' },
    { name: 'Green', hex: '#6cc56f' },
    { name: 'Yellow', hex: '#f2d660' },
    { name: 'Orange', hex: '#f2994a' },
    { name: 'Pink', hex: '#f08dc2' },
    { name: 'Purple', hex: '#9a6ad6' },
    { name: 'Gold', hex: '#c99a3c' },
    { name: 'Pearl', hex: '#e6e2f3' },
];

/** 8 colors for a game (index = color id), picked from the seed so every player of a board sees the same. */
export function pickColors(seed) {
    const rng = createRng((seed ^ 0x9e3779b9) >>> 0);
    const pool = [...COLOR_FAMILIES];
    for (let i = pool.length - 1; i > 0; i--) {
        const j = rng.int(i + 1);
        [pool[i], pool[j]] = [pool[j], pool[i]];
    }
    return pool.slice(0, 8);
}
