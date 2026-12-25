/** The list with one item moved, or the same list when there is nothing to move. */
export function moveTo(list, from, to) {
    if (from === to || from < 0 || to < 0 || from >= list.length || to >= list.length) return list;
    const copy = list.slice();
    copy.splice(to, 0, ...copy.splice(from, 1));
    return copy;
}

/** Where a dragged item lands: after every other item whose middle is above the pointer. */
export function dropIndex(middles, y) {
    let index = 0;
    while (index < middles.length && y > middles[index]) index++;
    return index;
}

const EDGE = 64;

/**
 * Drags one item of a vertical list with a finger, pen or mouse. Near the top or bottom edge the list keeps scrolling.
 * onMove gets the place the item belongs in now; scroller is the element that scrolls, or null for the page itself.
 */
export function startDrag({ event, others, scroller = null, onMove, onEnd }) {
    event.preventDefault();
    let pointerY = event.clientY;
    let frame = 0;
    const reorder = () => onMove(dropIndex(others().map(item => {
        const box = item.getBoundingClientRect();
        return box.top + box.height / 2;
    }), pointerY));
    const edgeScroll = () => {
        const box = scroller ? scroller.getBoundingClientRect() : { top: 0, bottom: window.innerHeight };
        const speed = pointerY < box.top + EDGE ? -(box.top + EDGE - pointerY) / 4 : (pointerY > box.bottom - EDGE ? (pointerY - box.bottom + EDGE) / 4 : 0);
        if (speed) {
            if (scroller) scroller.scrollTop += speed; else window.scrollBy(0, speed);
            reorder();
        }
        frame = requestAnimationFrame(edgeScroll);
    };
    const move = moveEvent => { pointerY = moveEvent.clientY; reorder(); };
    const end = () => {
        cancelAnimationFrame(frame);
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', end);
        window.removeEventListener('pointercancel', end);
        onEnd();
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', end);
    window.addEventListener('pointercancel', end);
    frame = requestAnimationFrame(edgeScroll);
}
