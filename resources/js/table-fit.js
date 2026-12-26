// A list too wide for its box turns each row into a block instead of scrolling
// sideways: `x-ap-fit-table` on the box that would scroll, and the styles of
// `.is-reflowed` (components/_table.scss), which also say on which screens.

const REFLOWED = 'is-reflowed';

/**
 * Measures the box with its table as a table, and reflows it if it doesn't fit.
 * Nothing is painted in between.
 */
export function fitTable(box, styleOf) {
    // Only the class changes: giving the box a height while measuring would turn
    // off the browser's scroll anchoring, and the page would jump.
    box.classList.remove(REFLOWED);

    const reflow = styleOf(box).getPropertyValue('--ap-fit').trim() === '1'
        && box.querySelector('table') !== null
        && box.scrollWidth - box.clientWidth > 1;

    box.classList.toggle(REFLOWED, reflow);

    return reflow;
}

/**
 * Keeps the box fitted: as its width changes (the screen, the menu) and as its
 * contents do (another page, Livewire putting the server's HTML back). Returns
 * what stops watching.
 */
export function watchTable(box, view) {
    let width = null;
    let frame = null;

    const contents = new view.MutationObserver(() => fit());

    // Before the next paint, so the wide table never shows; what fit() itself
    // changed is not another reason to run it.
    const fit = () => {
        fitTable(box, (element) => view.getComputedStyle(element));
        contents.takeRecords();
    };

    const size = new view.ResizeObserver(([entry]) => {
        if (entry.contentRect.width !== width) {
            width = entry.contentRect.width;
            // In the next frame: reflowing inside the observer would resize what it observes.
            view.cancelAnimationFrame(frame);
            frame = view.requestAnimationFrame(fit);
        }
    });

    fit();
    contents.observe(box, { attributes: true, attributeFilter: ['class'], characterData: true, childList: true, subtree: true });
    size.observe(box);

    return () => {
        view.cancelAnimationFrame(frame);
        contents.disconnect();
        size.disconnect();
    };
}
