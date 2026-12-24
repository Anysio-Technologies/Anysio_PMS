/**
 * The "look" of a paragraph, table or cell: the spacing, lines and fill it was
 * designed with. It is kept in a data-look attribute, so designs such as an
 * invoice stay the same, while styles pasted from Word are left out.
 */
const SIDES = ['top', 'right', 'bottom', 'left'];
const LINES = SIDES.map(side => `border-${side}`);
const PADDING = SIDES.map(side => `padding-${side}`);
const ALLOWED = {
    block: ['margin-top', 'margin-bottom', ...PADDING, ...LINES, 'background-color', 'font-size', 'line-height', 'letter-spacing', 'width'],
    table: ['margin-top', 'margin-bottom', 'margin-left', 'margin-right', 'width', ...LINES],
    items: ['font-family', 'font-size', 'color'],
    cell: [...PADDING, ...LINES, 'background-color', 'vertical-align'],
};

/** Read a look as an object, keeping only the properties this kind may have. */
export function parseLook(kind, css) {
    const style = document.createElement('span').style;
    style.cssText = css || '';
    return Object.fromEntries(ALLOWED[kind].map(name => [name, style.getPropertyValue(name)]).filter(([, value]) => value && !/url\(/i.test(value)));
}

export const lookCss = look => Object.entries(look).filter(([, value]) => value).map(([name, value]) => `${name}: ${value}`).join('; ');

/** The editor attribute that stores a look. */
export const lookAttribute = kind => ({
    look: {
        default: null,
        parseHTML: element => lookCss(parseLook(kind, element.getAttribute('data-look'))) || null,
        renderHTML: ({ look }) => look ? { 'data-look': look, style: look } : {},
    },
});

const round = value => Math.round(value * 10) / 10;
const pixels = value => parseFloat(value) || 0;
export const isClear = color => !color || color === 'transparent' || /, 0\)$/.test(color);

/** The line on one side of an element, or null when there is none. */
export function lineOf(style, side) {
    const width = pixels(style[`border${side}Width`]);
    const kind = style[`border${side}Style`];
    return width && kind !== 'none' && kind !== 'hidden' ? `${width}px ${kind} ${style[`border${side}Color`]}` : null;
}

export function linesOf(style) {
    return Object.fromEntries(['Top', 'Right', 'Bottom', 'Left'].map((side, index) => [LINES[index], lineOf(style, side)]));
}

export function paddingOf(style) {
    return Object.fromEntries(['Top', 'Right', 'Bottom', 'Left'].map((side, index) => [PADDING[index], pixels(style[`padding${side}`])]));
}

/** Spacing, lines and fill of a paragraph or heading as it is shown on the page. */
export function blockLook(style) {
    const look = { 'margin-top': `${round(pixels(style.marginTop))}px`, 'margin-bottom': `${round(pixels(style.marginBottom))}px` };
    const size = pixels(style.fontSize);
    if (Math.abs(size - 16) > 0.7) look['font-size'] = `${round(size * 0.75)}pt`;
    look['line-height'] = style.lineHeight === 'normal' ? 'normal' : String(Math.round(pixels(style.lineHeight) / size * 100) / 100);
    if (pixels(style.letterSpacing)) look['letter-spacing'] = `${round(pixels(style.letterSpacing))}px`;
    if (!isClear(style.backgroundColor)) look['background-color'] = style.backgroundColor;
    Object.entries(paddingOf(style)).forEach(([name, value]) => { if (value) look[name] = `${round(value)}px`; });
    Object.entries(linesOf(style)).forEach(([name, value]) => { if (value) look[name] = value; });
    return lookCss(look);
}
