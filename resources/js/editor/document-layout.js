export const documentBaseCss = `
    html, body { width: 100%; margin: 0; padding: 0; }
    body { box-sizing: border-box; min-height: 297mm; display: flow-root; padding: 20mm; font-family: "Times New Roman", serif; font-size: 12pt; line-height: 1.6; color: #0f172a; }
    *, *::before, *::after { box-sizing: border-box; }
`;

// Match the editor's missing-image graphic instead of native broken-image text.
const imageFallback = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" width="100" viewBox="0 0 24 24" style="fill: rgba(0,0,0,0.15); transform: scale(0.75)"><path d="M2.28 3L1 4.27l2 2V19c0 1.1.9 2 2 2h12.73l2 2L21 21.72 2.28 3m2.55 0L21 19.17V5a2 2 0 0 0-2-2H4.83M8.5 13.5l2.5 3 1-1.25L14.73 18H5l3.5-4.5z"/></svg>'
);

export function applyDocumentImageFallbacks(doc) {
    for (const image of Array.from(doc.images || [])) {
        const fallback = () => {
            if (image.getAttribute('src') === imageFallback) return;
            image.removeAttribute('srcset');
            image.src = imageFallback;
        };
        image.addEventListener('error', fallback, { once: true });
        if (image.complete && !image.naturalWidth) fallback();
    }
}

// Screen previews show each part between page breaks as its own A4 sheet.
const pagedPreviewCss = `
    @media screen {
        html, body { background: transparent !important; }
        body { padding: 0 !important; min-height: 0 !important; }
        .doc-sheet {
            box-sizing: border-box; width: 210mm; min-height: 297mm; padding: 20mm;
            display: flow-root; background: #fff; border: 1px solid #d1d5db; margin: 0 0 24px 0;
        }
        .doc-sheet:last-child { margin-bottom: 0; }
    }
    @media screen { html[data-paper="landscape"] .doc-sheet { width: 297mm; min-height: 210mm; padding: 12mm; } }
    li.doc-continued::marker { content: "" !important; }
    @media print {
        .doc-sheet { break-after: page; page-break-after: always; }
        .doc-sheet:last-child { break-after: auto; page-break-after: auto; }
    }
`;

function hasVisibleContent(node) {
    return (node.textContent || '').trim() !== ''
        || !!node.querySelector?.('img, table, hr, svg, iframe, input');
}

/**
 * Split the body at every .pdf-page-break (also inside lists or tables) into
 * .doc-sheet pages. A list cut in two keeps its numbering on the next sheet.
 */
export function splitIntoSheets(body) {
    const doc = body.ownerDocument;
    const sheets = [];
    let pageBreak;
    while ((pageBreak = body.querySelector('.pdf-page-break'))) {
        // Work out where each list cut by this break carries on before cutting.
        const listStarts = [];
        for (let node = pageBreak.parentElement; node && node !== body; node = node.parentElement) {
            if (node.tagName === 'OL') {
                const before = Array.from(node.children).filter(child => child.tagName === 'LI'
                    && (child.compareDocumentPosition(pageBreak) & Node.DOCUMENT_POSITION_FOLLOWING)
                    && !child.contains(pageBreak)).length;
                listStarts.push([node, (parseInt(node.getAttribute('start') || '1', 10) || 1) + before]);
            }
        }
        const range = doc.createRange();
        // The rest of a cut item belongs to the number or bullet already shown before the break.
        const continued = [];
        for (let node = pageBreak.parentElement; node && node !== body; node = node.parentElement) {
            if (node.tagName !== 'LI') continue;
            range.setStart(node, 0);
            range.setEndBefore(pageBreak);
            if (hasVisibleContent(range.cloneContents())) continued.push(node);
        }
        range.setStart(body, 0);
        range.setEndBefore(pageBreak);
        const part = range.extractContents();
        pageBreak.remove();
        continued.forEach(item => item.classList.add('doc-continued'));
        listStarts.forEach(([list, start]) => {
            // An item cut by the break leaves an empty copy behind; drop it.
            const first = list.firstElementChild;
            if (first?.tagName === 'LI' && !hasVisibleContent(first)) {
                first.remove();
                start += 1;
            }
            list.setAttribute('start', String(start));
        });
        sheets.push(part);
    }
    const rest = doc.createDocumentFragment();
    while (body.firstChild) rest.appendChild(body.firstChild);
    sheets.push(rest);

    const pages = sheets.filter(hasVisibleContent);
    (pages.length ? pages : [rest]).forEach(part => {
        const sheet = doc.createElement('div');
        sheet.className = 'doc-sheet';
        sheet.appendChild(part);
        body.appendChild(sheet);
    });
    return body.children.length;
}

export function documentHtml(content, { paged = false } = {}) {
    const parsed = new DOMParser().parseFromString(content || '', 'text/html');
    const styles = Array.from(parsed.querySelectorAll('style'));
    const css = styles.map(style => style.textContent || '').join('\n');
    styles.forEach(style => style.remove());
    // A wide document (a report with many columns) marks itself with data-paper="landscape".
    const paper = parsed.querySelector('[data-paper="landscape"]') ? 'landscape' : 'portrait';
    if (paged) splitIntoSheets(parsed.body);
    return `<!DOCTYPE html><html data-paper="${paper}"><head><title>Document Preview</title>
        <style>${documentBaseCss}</style><style>${css}</style>
        <style>
            @page { size: A4 ${paper}; margin: ${paper === 'landscape' ? 12 : 20}mm; }
            @media screen { html { overflow: hidden !important; } }
            @media print {
                html, body { width: auto !important; min-height: 0 !important; height: auto !important; overflow: visible !important; }
                body { margin: 0 !important; padding: 0 !important; }
                body > :last-child { margin-bottom: 0 !important; break-after: auto !important; page-break-after: auto !important; }
                ol:empty, ul:empty, p:empty { display: none !important; }
                .pdf-page-break:last-child { display: none !important; }
                * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                .pdf-page-break {
                    display: block !important; break-before: page !important; page-break-before: always !important;
                    border: 0 !important; margin: 0 !important; padding: 0 !important;
                    height: 0 !important; min-height: 0 !important; line-height: 0 !important;
                    font-size: 0 !important; box-shadow: none !important; background: transparent !important;
                }
                .pdf-page-break > *, .pdf-page-break::before, .pdf-page-break::after { display: none !important; }
            }
        </style>${paged ? `<style>${pagedPreviewCss}</style>` : ''}</head><body>${parsed.body.innerHTML}</body></html>`;
}

export async function printDocument(content, title = 'Document Preview') {
    const popup = window.open('', '_blank', 'height=600,width=800');
    if (!popup) return;
    popup.document.write(documentHtml(content));
    popup.document.close();
    popup.document.title = title;
    if (popup.document.readyState !== 'complete') {
        await new Promise(resolve => popup.addEventListener('load', resolve, { once: true }));
    }
    await popup.document.fonts.ready;
    applyDocumentImageFallbacks(popup.document);
    await Promise.all(Array.from(popup.document.images, image => image.decode().catch(() => {})));
    popup.focus();
    popup.print();
    popup.close();
}

export function resizeDocumentPaper(frame) {
    frame.paperObserver?.disconnect();
    const body = frame.contentDocument?.body;
    if (!body) return;
    applyDocumentImageFallbacks(frame.contentDocument);
    const wide = frame.contentDocument.documentElement.dataset.paper === 'landscape';
    frame.style.width = frame.style.minWidth = wide ? '297mm' : '210mm';
    const resize = () => {
        frame.style.height = `${Math.ceil(Math.max(body.getBoundingClientRect().height, body.scrollHeight))}px`;
    };
    frame.paperObserver = new ResizeObserver(resize);
    frame.paperObserver.observe(body);
    resize();
}
