import './editor.css';
import { Editor } from '@tiptap/core';
import { documentExtensions, logoImage } from './extensions';
import { convertBlockDocument } from './convert';
import { savedBody, savedHtml, documentCss, isWordTemplate } from './document';
import { letterhead, outline, signatures } from './snippets';

/** Loaded only on the template pages, because the editor library is large. */
export function createEditor({ element, logoUrl, category, onChange, onPicture }) {
    if (!document.getElementById('template-document-css')) {
        const style = document.createElement('style');
        style.id = 'template-document-css';
        style.textContent = documentCss;
        document.head.appendChild(style);
    }
    const pictures = files => Array.from(files || []).filter(file => file.type.startsWith('image/'));
    const take = (event, files) => {
        const found = pictures(files);
        // Word puts a picture of the copied text beside the text itself; keep the text then.
        if (!found.length || event.clipboardData?.getData('text/html')) return false;
        event.preventDefault();
        found.forEach(onPicture);
        return true;
    };
    return new Editor({
        element,
        extensions: documentExtensions({ logoUrl, category }),
        editorProps: {
            attributes: { class: 'agreement-doc', role: 'textbox', 'aria-multiline': 'true', 'aria-label': 'Document' },
            handlePaste: (view, event) => take(event, event.clipboardData?.files),
            handleDrop: (view, event, slice, moved) => !moved && take(event, event.dataTransfer?.files),
        },
        onTransaction: ({ transaction }) => onChange(transaction.docChanged),
    });
}

export { savedBody, savedHtml, convertBlockDocument, isWordTemplate, letterhead, logoImage, outline, signatures };
