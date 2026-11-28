import DOMPurify from 'dompurify';

// The source remains HTML-escaped in a textarea until this strict allowlist
// has run. No markup, including attributes, is trusted merely because it was
// previously stored by the CMS.
export const sanitizePreviewHtml = (html) => DOMPurify.sanitize(html || '', {
    ALLOWED_TAGS: [
        'p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'em', 'b', 'i', 'u', 's', 'ul', 'ol', 'li',
        'blockquote', 'a', 'code', 'pre', 'hr',
    ],
    ALLOWED_ATTR: ['href', 'title'],
    ALLOW_DATA_ATTR: false,
    ALLOW_ARIA_ATTR: false,
    ALLOWED_URI_REGEXP: /^(?:(?:https?:|mailto:|tel:)|\/(?!\/)|#)/i,
});

export const renderHtmlPreviews = () => {
    document.querySelectorAll('[data-safe-html-preview]').forEach((preview) => {
        const source = preview.querySelector('[data-preview-source]');
        const target = preview.querySelector('[data-preview-target]');
        if (source && target) target.innerHTML = sanitizePreviewHtml(source.value);
    });
};
