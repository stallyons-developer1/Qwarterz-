// Failure messages shown when a player gives up on a board. The list comes from the server
// (config/content.php, editable in Admin → Content) via window.QZ.content.

const FALLBACK = ["It's alright, you'll get 'em next time", 'Relax', "Let's do it again"];

export function failureMessages() {
    const list = window.QZ?.content?.failureMessages;
    return Array.isArray(list) && list.length ? list : FALLBACK;
}

export function randomFailureMessage() {
    const list = failureMessages();
    return list[Math.floor(Math.random() * list.length)];
}
