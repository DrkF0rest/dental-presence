const basePath = document.querySelector('meta[name="app-base-path"]')?.content ?? '';

export function appUrl(path = '') {
    const normalizedPath = String(path).replace(/^\/+/, '');
    return `${basePath}/${normalizedPath}`;
}