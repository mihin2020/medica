const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const escapeRegex = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/** Échappe le texte puis surligne les termes (insensible à la casse et aux accents simples). */
export function highlight(text, terms = []) {
    const safe = escapeHtml(text);
    const list = terms.filter((t) => t && t.length >= 2).map((t) => escapeRegex(escapeHtml(t)));
    if (!list.length) return safe;
    return safe.replace(new RegExp(`(${list.join('|')})`, 'giu'), '<mark>$1</mark>');
}

export const plural = (n, one, many = `${one}s`) => `${n} ${n > 1 ? many : one}`;

/**
 * Mise en forme sûre d'une réponse de l'assistant : texte échappé, puis listes, **gras**
 * et citations [n] transformées en boutons (data-cite) reliés aux sources.
 */
export function renderAnswer(text, sourceCount = 0) {
    const inline = (s) => escapeHtml(s)
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/\[(\d{1,2})\]/g, (m, n) => (Number(n) >= 1 && Number(n) <= sourceCount ? `<button type="button" class="cite" data-cite="${n}" aria-label="Source ${n}">${n}</button>` : m));
    const out = [];
    let list = null;
    const close = () => { if (list) { out.push(`</${list}>`); list = null; } };
    for (const raw of String(text ?? '').split(/\r?\n/)) {
        const line = raw.trim();
        const ol = line.match(/^\d+[.)]\s+(.*)$/);
        const ul = line.match(/^[-•*]\s+(.*)$/);
        if (ol || ul) {
            const tag = ol ? 'ol' : 'ul';
            if (list !== tag) { close(); out.push(`<${tag}>`); list = tag; }
            out.push(`<li>${inline((ol ?? ul)[1])}</li>`);
        } else if (line === '') {
            close();
        } else {
            close();
            out.push(`<p>${inline(line)}</p>`);
        }
    }
    close();
    return out.join('');
}
