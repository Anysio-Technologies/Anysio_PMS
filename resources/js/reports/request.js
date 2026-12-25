const FAILED = 'The report could not be loaded. Please try again.';

/** JSON to or from the server; a refusal comes back as an Error with a sentence people can read. */
export async function requestJson(url, { method = 'GET', body = null, csrf = '', signal } = {}) {
    const response = await fetch(url, {
        method, signal, credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } : {}) },
        body: body ? JSON.stringify(body) : null,
    });
    const data = await response.json().catch(() => ({}));
    if (response.ok) return data;
    if (response.status === 419) throw new Error('You have been away for a while. Reload the page and try again.');
    if (response.status === 429) throw new Error('That was a lot of changes at once. Wait a minute and try again.');
    throw new Error(Object.values(data.errors || {}).flat().join(' ') || (response.status < 500 && data.message) || FAILED);
}
