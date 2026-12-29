// The logo draws itself once per visit, not on every page change (#128). A page load starts a new visit; moving
// between pages inside the app doesn't. Nothing is stored.
let drawn = false;

/**
 * True for the logos on the first page of this visit, which play the drawing; later ones show it already drawn.
 * All logos on that page count: some are hidden (the side menu on a phone), so the first one may not be the visible one.
 */
export function firstLogoDraw(): boolean {
    if (!drawn) setTimeout(() => (drawn = true));
    return !drawn;
}
