/**
 * CSS for ApexHTMLEditor's writing surface. The surface is an iframe, so the page's tokens do not
 * reach it and it would fall back to the browser's serif. This copies the host's font and text
 * colours in, so the text is written in the app's own look (D17 layer 1: it follows the tokens).
 */
export function useEditorCss(extra = '') {
    const css = (name, fallback) => (typeof window === 'undefined'
        ? fallback
        : getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback);

    return `body{font-family:${css('--font-sans', 'system-ui, sans-serif')};color:${css('--fg-default', '#1f2937')};`
        + 'font-size:15px;line-height:1.6;padding:0.75rem 1rem}'
        + '.ProseMirror{white-space:pre-wrap;word-wrap:break-word}'
        + `a{color:${css('--accent-primary', '#2563eb')}}${extra}`;
}
