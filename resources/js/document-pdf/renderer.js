import html2canvas from 'html2canvas-pro';
import { jsPDF } from 'jspdf';
import { applyDocumentImageFallbacks, documentHtml } from '../editor/document-layout';
import { pageParts } from './page-cuts';

const PAGE = { width: 210, height: 297, margin: 20 }; // A4 in mm, the same margins as the preview and the print
const PX_PER_MM = 96 / 25.4;
const SCALE = 2; // about 190 dots per inch: sharp on paper, small enough to send
const BLOCKS = 'tr, p, li, h1, h2, h3, h4, h5, h6, img, hr';
// Templates are written by users: show their design, never run their scripts.
const NO_SCRIPTS = '<meta http-equiv="Content-Security-Policy" content="script-src \'none\'; object-src \'none\'; form-action \'none\'">';

const px = mm => mm * PX_PER_MM;

const asDataUrl = blob => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(blob);
});

/**
 * Turns filled document templates into PDF files, one after the other, exactly as the preview shows them.
 * Loaded only when someone downloads documents, because the PDF tools are large. Call destroy() at the end.
 */
export function createPdfRenderer() {
    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.tabIndex = -1;
    // Off screen but still laid out; a hidden frame has no sizes to measure.
    frame.style.cssText = `position: fixed; left: -10000px; top: 0; border: 0; width: ${PAGE.width}mm; height: ${PAGE.height}mm;`;
    document.body.appendChild(frame);
    const pictures = new Map();

    /** Every invoice uses the same logo, so each picture is downloaded once. */
    const picture = url => {
        if (!pictures.has(url)) {
            pictures.set(url, fetch(url, { credentials: 'same-origin' })
                .then(response => response.ok ? response.blob() : null)
                .then(blob => blob?.type.startsWith('image/') ? asDataUrl(blob) : null)
                .catch(() => null));
        }
        return pictures.get(url);
    };

    /** Puts the pictures inside the document. Returns how many could not be read. */
    async function embedPictures(root) {
        let missing = 0;
        await Promise.all(Array.from(root.querySelectorAll('img[src]'), async image => {
            const source = image.getAttribute('src');
            if (/^data:/i.test(source)) return;
            const data = await picture(new URL(source, window.location.href).href);
            image.removeAttribute('srcset');
            if (data) image.setAttribute('src', data);
            else missing++;
        }));
        return missing;
    }

    async function show(content) {
        const parsed = new DOMParser().parseFromString(content, 'text/html');
        const missingPictures = await embedPictures(parsed);
        await new Promise((resolve, reject) => {
            frame.addEventListener('load', resolve, { once: true });
            frame.addEventListener('error', reject, { once: true });
            frame.srcdoc = documentHtml(parsed.documentElement.outerHTML, { paged: true }).replace('<head>', `<head>${NO_SCRIPTS}`);
        });
        const page = frame.contentDocument;
        await page.fonts.ready;
        applyDocumentImageFallbacks(page);
        await Promise.all(Array.from(page.images, image => image.decode().catch(() => {})));
        return missingPictures;
    }

    async function addSheet(pdf, sheet, isFirst) {
        sheet.style.border = '0';
        sheet.style.margin = '0';
        const box = sheet.getBoundingClientRect();
        const margin = px(PAGE.margin);
        const canvas = await html2canvas(sheet, {
            scale: SCALE, backgroundColor: '#ffffff', logging: false, useCORS: true,
            windowWidth: Math.ceil(px(PAGE.width)), windowHeight: Math.ceil(Math.max(box.height, px(PAGE.height))),
        });
        const blocks = Array.from(sheet.querySelectorAll(BLOCKS), block => {
            const rect = block.getBoundingClientRect();
            return { top: rect.top - box.top, bottom: rect.bottom - box.top };
        });
        const parts = pageParts(margin, box.height - margin, px(PAGE.height - 2 * PAGE.margin), blocks);

        parts.forEach((part, index) => {
            const page = document.createElement('canvas');
            page.width = canvas.width;
            page.height = Math.round(px(PAGE.height) * SCALE);
            const context = page.getContext('2d');
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, page.width, page.height);
            const top = Math.round(part.top * SCALE);
            const height = Math.min(Math.round(part.bottom * SCALE), canvas.height) - top;
            // A one-page sheet is copied whole, so a design that reaches into the margins keeps it.
            if (parts.length === 1) context.drawImage(canvas, 0, 0);
            else context.drawImage(canvas, 0, top, canvas.width, height, 0, Math.round(margin * SCALE), canvas.width, height);
            if (!isFirst || index) pdf.addPage();
            pdf.addImage(page.toDataURL('image/jpeg', 0.92), 'JPEG', 0, 0, PAGE.width, PAGE.height, undefined, 'FAST');
            page.width = page.height = 0; // Safari keeps canvas memory until it is emptied.
        });
        canvas.width = canvas.height = 0;
    }

    return {
        /** @returns {Promise<{file: Uint8Array, missingPictures: number}>} */
        async render(content, title) {
            const missingPictures = await show(content);
            const pdf = new jsPDF({ unit: 'mm', format: 'a4', compress: false });
            pdf.setProperties({ title });
            const sheets = Array.from(frame.contentDocument.querySelectorAll('.doc-sheet'));
            for (const [index, sheet] of sheets.entries()) await addSheet(pdf, sheet, index === 0);
            return { file: new Uint8Array(pdf.output('arraybuffer')), missingPictures };
        },

        destroy() {
            frame.remove();
            pictures.clear();
        },
    };
}
