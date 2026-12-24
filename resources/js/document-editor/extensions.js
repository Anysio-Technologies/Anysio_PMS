import { Extension, Mark, Node, mergeAttributes } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { OrderedList } from '@tiptap/extension-list';
import Image from '@tiptap/extension-image';
import TextAlign from '@tiptap/extension-text-align';
import { BackgroundColor, Color, FontFamily, FontSize, TextStyle } from '@tiptap/extension-text-style';
import Superscript from '@tiptap/extension-superscript';
import Subscript from '@tiptap/extension-subscript';
import { Table, TableRow, TableCell, TableHeader } from '@tiptap/extension-table';
import { LOGO_VARIABLES, variableLabel } from '../editor/variables';
import { itemsBodyId, listMarkers } from './document';
import { lookAttribute, lookCss, parseLook } from './look';

const PLACEHOLDER_LOGO = '/image/anysio_logo.png';
const IMAGE_SOURCE = /^(data:image\/(png|jpe?g|gif|webp);base64,|https?:\/\/|\/(?!\/))/i;

/** A lease detail such as the tenant's name. Shown as a label, saved as {{ variable }}. */
export const LeaseDetail = Node.create({
    name: 'leaseDetail',
    group: 'inline',
    inline: true,
    atom: true,
    priority: 1000,
    addOptions: () => ({ category: 'agreement' }),
    addAttributes() {
        return {
            name: {
                default: null,
                parseHTML: element => element.getAttribute('data-variable'),
                renderHTML: ({ name }) => ({ 'data-variable': name }),
            },
        };
    },
    parseHTML() {
        return [{
            tag: 'span[data-variable]',
            getAttrs: element => /^\w+$/.test(element.getAttribute('data-variable')) ? null : false,
        }];
    },
    renderHTML({ node, HTMLAttributes }) {
        return ['span', mergeAttributes({ class: 'gjs-variable-tag', contenteditable: 'false' }, HTMLAttributes), `{{ ${node.attrs.name} }}`];
    },
    renderText: ({ node }) => `{{ ${node.attrs.name} }}`,
    addNodeView() {
        const { category } = this.options;
        return ({ node }) => {
            const dom = document.createElement('span');
            dom.className = 'lease-detail';
            dom.contentEditable = 'false';
            dom.textContent = variableLabel(node.attrs.name, category);
            dom.title = 'Filled in by Anysio';
            return { dom };
        };
    },
});

export const PageBreak = Node.create({
    name: 'pageBreak',
    group: 'block',
    atom: true,
    selectable: true,
    parseHTML: () => [{ tag: 'div.pdf-page-break' }],
    renderHTML: () => ['div', { class: 'pdf-page-break' }],
    addNodeView: () => () => {
        const dom = document.createElement('div');
        dom.className = 'pdf-page-break';
        dom.contentEditable = 'false';
        dom.textContent = 'New page starts here';
        return { dom };
    },
    addCommands() {
        return {
            insertPageBreak: () => ({ chain }) => chain().insertContent([{ type: 'pageBreak' }, { type: 'paragraph' }]).run(),
        };
    },
});

/** An uploaded picture, or a company logo that is filled in for each lease. */
export const DocumentImage = Image.extend({
    addOptions() {
        return { ...this.parent?.(), allowBase64: true, logoUrl: null };
    },
    addAttributes() {
        return {
            src: { default: null },
            alt: { default: null },
            variable: {
                default: null,
                parseHTML: element => {
                    const name = element.getAttribute('data-variable');
                    return LOGO_VARIABLES.includes(name) ? name : null;
                },
                renderHTML: ({ variable }) => variable ? { 'data-variable': variable } : {},
            },
            width: {
                default: 180,
                parseHTML: element => parseInt(element.style.width || element.getAttribute('width'), 10) || 180,
                renderHTML: ({ width }) => ({ style: `width: ${width}px` }),
            },
            align: {
                default: 'left',
                parseHTML: element => element.getAttribute('data-align') || 'left',
                renderHTML: ({ align }) => ({ 'data-align': align }),
            },
        };
    },
    parseHTML() {
        return [{ tag: 'img[src]', getAttrs: element => IMAGE_SOURCE.test(element.getAttribute('src') || '') ? null : false }];
    },
    addNodeView() {
        const { logoUrl } = this.options;
        return ({ node }) => {
            const dom = document.createElement('img');
            const show = ({ attrs }) => {
                // Show the account's own logo while writing; the saved file keeps the placeholder.
                dom.src = attrs.variable === 'user_company_logo' && logoUrl ? logoUrl : attrs.src;
                dom.alt = attrs.alt || '';
                dom.style.width = `${attrs.width}px`;
                dom.dataset.align = attrs.align;
            };
            show(node);
            return { dom, update: updated => updated.type === node.type && (show(updated), true) };
        };
    },
});

export const logoImage = (variable = 'user_company_logo', attrs = {}) => ({
    type: 'image', attrs: { src: PLACEHOLDER_LOGO, alt: variableLabel(variable), variable, ...attrs },
});

const MarkedOrderedList = OrderedList.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            // The numbering style below replaces the list's own type.
            type: { default: null, rendered: false, parseHTML: () => null },
            marker: {
                default: 'decimal',
                parseHTML: element => {
                    const own = element.getAttribute('data-marker');
                    if (listMarkers.includes(own)) return own;
                    const style = element.style.listStyleType;
                    if (listMarkers.includes(style)) return style;
                    return { a: 'lower-alpha', A: 'upper-alpha', i: 'lower-roman', I: 'upper-roman' }[element.getAttribute('type')] || 'decimal';
                },
                renderHTML: ({ marker }) => ({ 'data-marker': marker }),
            },
        };
    },
});

const DocumentTable = Table.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            borderless: {
                default: false,
                parseHTML: element => element.hasAttribute('data-borderless'),
                renderHTML: ({ borderless }) => borderless ? { 'data-borderless': '' } : {},
            },
        };
    },
});

/** The row that is replaced by the real items of an invoice, receipt or refund. */
const DocumentRow = TableRow.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            items: {
                default: null,
                parseHTML: element => itemsBodyId(element.getAttribute('data-items') || element.closest('tbody')?.id),
                renderHTML: ({ items }) => items ? { 'data-items': items } : {},
            },
            look: {
                ...lookAttribute('items').look,
                parseHTML: element => lookCss(parseLook('items', element.getAttribute('data-look') || element.closest('tbody')?.getAttribute('data-look'))) || null,
            },
        };
    },
});

const Look = Extension.create({
    name: 'look',
    addGlobalAttributes: () => [
        { types: ['paragraph', 'heading', 'bulletList', 'orderedList', 'horizontalRule'], attributes: lookAttribute('block') },
        { types: ['table'], attributes: lookAttribute('table') },
        { types: ['tableCell', 'tableHeader'], attributes: lookAttribute('cell') },
    ],
});

const Uppercase = Mark.create({
    name: 'uppercase',
    parseHTML: () => [{ style: 'text-transform=uppercase' }],
    renderHTML: () => ['span', { style: 'text-transform: uppercase' }, 0],
    addCommands() {
        return { toggleUppercase: () => ({ commands }) => commands.toggleMark(this.name) };
    },
});

export const documentExtensions = ({ logoUrl = null, category } = {}) => [
    StarterKit.configure({
        heading: { levels: [1, 2, 3] },
        orderedList: false, blockquote: false, code: false, codeBlock: false, link: false,
    }),
    MarkedOrderedList,
    TextAlign.configure({ types: ['heading', 'paragraph'], alignments: ['left', 'center', 'right', 'justify'] }),
    TextStyle, FontFamily, FontSize, Color, BackgroundColor, Look, Uppercase, Superscript, Subscript,
    DocumentTable.configure({ resizable: true }), DocumentRow, TableHeader, TableCell,
    LeaseDetail.configure({ category }), PageBreak, DocumentImage.configure({ logoUrl }),
];
