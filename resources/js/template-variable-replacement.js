export function replaceTemplateVariables(content, variables) {
    for (const [key, value] of Object.entries(variables || {})) {
        const escapedKey = key.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const text = value === null || value === undefined || value === '' ? 'N/A' : String(value);
        const escaped = text.replace(/[&<>"']/g, char => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[char]));
        const token = new RegExp(`(?:\\{|&#123;|&lcub;){1,2}[\\s\\u200B-\\u200D\\uFEFF]*${escapedKey}[\\s\\u200B-\\u200D\\uFEFF]*(?:\\}|&#125;|&rcub;){1,2}`, 'gi');
        content = content.replace(token, () => escaped);
    }
    return content;
}

const LOGO_VARIABLES = ['user_company_logo', 'tenant_company_logo', 'owner_company_logo'];

// Only same-site paths or http(s) links may become an image source.
const isSafeImageUrl = url => /^(https?:\/\/|\/(?!\/))/i.test(url);

/**
 * Show the company logo in <img data-variable="..._company_logo"> tags.
 * When the company has no logo the image is removed, so no broken picture shows.
 */
export function fillTemplateImages(root, variables) {
    root.querySelectorAll('img[data-variable]').forEach(image => {
        const name = (image.getAttribute('data-variable') || '').trim().toLowerCase();
        if (!LOGO_VARIABLES.includes(name)) return;

        const url = String(variables?.[name] ?? '').trim();
        if (isSafeImageUrl(url)) {
            image.setAttribute('src', url);
        } else {
            image.remove();
        }
    });
}
