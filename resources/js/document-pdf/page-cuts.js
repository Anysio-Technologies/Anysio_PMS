/**
 * Where to cut a tall document into pages, in the same unit as the measurements.
 * A cut never goes through a block (a table row, a paragraph, a picture) that would fit on one page.
 *
 * @param {number} start first line of the content
 * @param {number} end last line of the content
 * @param {number} pageHeight space for content on one page
 * @param {{top: number, bottom: number}[]} blocks
 * @returns {{top: number, bottom: number}[]} one part per page
 */
export function pageParts(start, end, pageHeight, blocks) {
    const parts = [];
    let top = start;
    // One extra pixel is only rounding, not a new page.
    while (end - top > pageHeight + 1) {
        let cut = top + pageHeight;
        for (let moved = true; moved;) {
            moved = false;
            for (const block of blocks) {
                const splits = block.top < cut - 0.5 && block.bottom > cut + 0.5;
                if (splits && block.top > top && block.bottom - block.top <= pageHeight) {
                    cut = block.top;
                    moved = true;
                }
            }
        }
        parts.push({ top, bottom: cut });
        top = cut;
    }
    parts.push({ top, bottom: end });
    return parts;
}
