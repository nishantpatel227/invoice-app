/** The main buttons' second colour spreads from where the pointer comes in or presses (.btn-duo and .btn-primary in app.css). */
export function aimButtons() {
    const aim = (event: PointerEvent) => {
        const button = event.target instanceof Element ? event.target.closest<HTMLElement>('.btn-duo, .btn-primary') : null;
        if (!button || button.contains(event.relatedTarget as Node | null)) return;
        const box = button.getBoundingClientRect();
        button.style.setProperty('--x', `${event.clientX - box.left}px`);
        button.style.setProperty('--y', `${event.clientY - box.top}px`);
    };
    for (const type of ['pointerover', 'pointerout', 'pointerdown'] as const) document.addEventListener(type, aim);
}
