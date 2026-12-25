// The header logo draws itself once per visit, not on every public page change (#128). A page load starts a new
// visit; moving between pages inside the app doesn't. Nothing is stored.
let drawn = false;

/** True for the first header logo of this visit, which plays the drawing; later ones show it already drawn. */
export function firstLogoDraw(): boolean {
    const first = !drawn;
    drawn = true;
    return first;
}
