import { Zip, ZipPassThrough } from 'fflate';

/** Collects files into one zip. The PDF files are already compressed, so they are only stored. */
export function createZip() {
    const chunks = [];
    let failure = null;
    const zip = new Zip((error, chunk) => {
        if (error) failure = error;
        // As a Blob the browser can keep the data outside the page's memory.
        else chunks.push(new Blob([chunk]));
    });

    return {
        add(name, file) {
            const entry = new ZipPassThrough(name);
            zip.add(entry);
            entry.push(file, true);
        },
        finish() {
            zip.end();
            if (failure) throw failure;
            return new Blob(chunks, { type: 'application/zip' });
        },
    };
}
