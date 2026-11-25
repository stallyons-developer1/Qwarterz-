// Calming sphere colors, taken from the spec swatches. No bright, intense red.
//
// Colors are grouped by hue. A game uses 8 of the 9 groups and one shade from each group,
// so the 8 colors on a board are always easy to tell apart.

import { createRng } from './rng.js';

export const COLOR_GROUPS = [
    [
        { name: 'Blue', hex: '#5b8fd6' },
        { name: 'Denim', hex: '#4c72bd' },
    ],
    [
        { name: 'Sky', hex: '#8fd3f5' },
        { name: 'Light Blue', hex: '#a3dcf7' },
    ],
    [
        { name: 'Teal', hex: '#3fb1a8' },
        { name: 'Aqua', hex: '#5fd6b8' },
    ],
    [
        { name: 'Green', hex: '#7cc47a' },
        { name: 'Sage', hex: '#9fc77a' },
    ],
    [
        { name: 'Yellow', hex: '#f3d978' },
        { name: 'Gold', hex: '#dcb65e' },
    ],
    [
        { name: 'Apricot', hex: '#f5a56c' },
        { name: 'Orange', hex: '#f29a5c' },
    ],
    [
        { name: 'Pink', hex: '#ef9fc6' },
        { name: 'Rose', hex: '#e693ad' },
    ],
    [
        { name: 'Violet', hex: '#a07ad6' },
        { name: 'Lavender', hex: '#b49ce6' },
        { name: 'Purple', hex: '#9068c8' },
    ],
    [
        { name: 'Pearl', hex: '#ece8f4' },
        { name: 'Silver', hex: '#d6dbe6' },
    ],
];

/** 8 colors for a game (index = color id). Picked from the seed so every player of a board sees the same. */
export function pickColors(seed) {
    const rng = createRng((seed ^ 0x9e3779b9) >>> 0);
    const groups = [...COLOR_GROUPS];
    for (let i = groups.length - 1; i > 0; i--) {
        const j = rng.int(i + 1);
        [groups[i], groups[j]] = [groups[j], groups[i]];
    }
    return groups.slice(0, 8).map((shades) => shades[rng.int(shades.length)]);
}
