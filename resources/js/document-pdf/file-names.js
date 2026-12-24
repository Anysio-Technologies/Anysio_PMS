/** A name every system accepts as a file name. */
export function safeFileName(name) {
    return String(name ?? '').replace(/[\\/:*?"<>|\u0000-\u001f]+/g, '-').replace(/\s+/g, ' ').trim()
        .slice(0, 120).replace(/[. ]+$/, '') || 'document';
}

/** Gives each file its own name: a second "INV-1.pdf" becomes "INV-1 (2).pdf". */
export function uniqueFileNames() {
    const used = new Set();
    return (name, extension) => {
        const base = safeFileName(name);
        let file = `${base}.${extension}`;
        for (let copy = 2; used.has(file.toLowerCase()); copy++) file = `${base} (${copy}).${extension}`;
        used.add(file.toLowerCase());
        return file;
    };
}
