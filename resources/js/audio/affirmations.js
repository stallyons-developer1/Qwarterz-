// Affirmation phrases spoken by the background voice during play. The list comes from the server
// (config/content.php, editable in Admin → Content) via window.QZ.content.

const FALLBACK = ['Just breathe.', 'Take your time.', "It's OK, embrace the journey."];

export function affirmations() {
    const list = window.QZ?.content?.affirmations;
    return Array.isArray(list) && list.length ? list : FALLBACK;
}
