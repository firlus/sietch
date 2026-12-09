import { WidgetType, type EditorView } from '@codemirror/view';
import { createRoot, type Root } from 'react-dom/client';
import type { EntityRef, EntityType } from '@/types';
import { MentionChip } from '@/ui/mention-chip';
import { toggledTaskMarker } from './syntax';

/** A mention token rendered as a chip (React inside the editor). */
export class MentionWidget extends WidgetType {
    private roots = new WeakMap<HTMLElement, Root>();

    constructor(
        readonly type: EntityType,
        readonly id: string,
        readonly alias: string | null,
        readonly entity: EntityRef | undefined,
    ) {
        super();
    }

    eq(other: MentionWidget): boolean {
        return other.type === this.type && other.id === this.id && other.alias === this.alias && JSON.stringify(other.entity) === JSON.stringify(this.entity);
    }

    toDOM(): HTMLElement {
        const dom = document.createElement('span');
        dom.className = 'cm-mention-widget';
        const root = createRoot(dom);
        root.render(<MentionChip type={this.type} id={this.id} alias={this.alias} entity={this.entity} />);
        this.roots.set(dom, root);

        return dom;
    }

    destroy(dom: HTMLElement): void {
        const root = this.roots.get(dom);
        if (root) {
            queueMicrotask(() => root.unmount());
        }
    }

    ignoreEvent(): boolean {
        return true;
    }
}

/** A GFM task marker as a clickable checkbox that edits the text. */
export class CheckboxWidget extends WidgetType {
    constructor(readonly checked: boolean) {
        super();
    }

    eq(other: CheckboxWidget): boolean {
        return other.checked === this.checked;
    }

    toDOM(view: EditorView): HTMLElement {
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.className = 'cm-task-checkbox';
        box.checked = this.checked;
        box.addEventListener('mousedown', (event) => {
            event.preventDefault();
            const from = view.posAtDOM(box);
            const marker = view.state.sliceDoc(from, from + 3);
            view.dispatch({ changes: { from, to: from + 3, insert: toggledTaskMarker(marker) } });
        });

        return box;
    }

    ignoreEvent(): boolean {
        return false;
    }
}

export class RuleWidget extends WidgetType {
    toDOM(): HTMLElement {
        const rule = document.createElement('span');
        rule.className = 'cm-hr';

        return rule;
    }
}

/** A bullet list marker (`-`, `*`, `+`) shown as a dot. */
export class BulletWidget extends WidgetType {
    eq(): boolean {
        return true;
    }

    toDOM(): HTMLElement {
        const bullet = document.createElement('span');
        bullet.className = 'cm-list-bullet';
        bullet.textContent = '•';

        return bullet;
    }
}

/** The language of a fenced code block, shown in place of its opening fence. */
export class CodeLanguageWidget extends WidgetType {
    constructor(readonly language: string) {
        super();
    }

    eq(other: CodeLanguageWidget): boolean {
        return other.language === this.language;
    }

    toDOM(): HTMLElement {
        const label = document.createElement('span');
        label.className = 'cm-codeblock-language';
        label.textContent = this.language;

        return label;
    }
}

/** Only http(s) and relative image URLs are loaded. */
export function isSafeImageUrl(url: string): boolean {
    return /^https?:\/\//i.test(url) || /^\/(?!\/)/.test(url);
}

/** A markdown image `![alt](url)` rendered as the image. */
export class ImageWidget extends WidgetType {
    constructor(
        readonly url: string,
        readonly alt: string,
    ) {
        super();
    }

    eq(other: ImageWidget): boolean {
        return other.url === this.url && other.alt === this.alt;
    }

    toDOM(): HTMLElement {
        const image = document.createElement('img');
        image.className = 'cm-image';
        image.src = this.url;
        image.alt = this.alt;
        image.loading = 'lazy';
        image.referrerPolicy = 'no-referrer';

        return image;
    }
}

function escapeHtml(text: string): string {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/** Minimal inline markdown for table cells: code, bold, italic, strike. Input is escaped first. */
function renderInline(text: string): string {
    return escapeHtml(text)
        .replace(/`([^`]+)`/g, '<code class="cm-code">$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^*])\*([^*]+)\*/g, '$1<em>$2</em>')
        .replace(/~~([^~]+)~~/g, '<s>$1</s>')
        .replace(/\[\[[a-z]+:[^\]|]+\|([^\]]+)\]\]/g, '$1');
}

function splitRow(line: string): string[] {
    let row = line.trim();
    if (row.startsWith('|')) {
        row = row.slice(1);
    }
    if (row.endsWith('|') && !row.endsWith('\\|')) {
        row = row.slice(0, -1);
    }

    return row.split(/(?<!\\)\|/).map((cell) => cell.trim().replace(/\\\|/g, '|'));
}

/** A GFM table rendered as an HTML table; clicking it puts the cursor inside to edit the source. */
export class TableWidget extends WidgetType {
    constructor(
        readonly source: string,
        readonly from: number,
    ) {
        super();
    }

    eq(other: TableWidget): boolean {
        return other.source === this.source && other.from === this.from;
    }

    toDOM(view: EditorView): HTMLElement {
        const lines = this.source.split('\n');
        const header = splitRow(lines[0] ?? '');
        const aligns = splitRow(lines[1] ?? '').map((cell) => (cell.endsWith(':') ? (cell.startsWith(':') ? 'center' : 'right') : 'left'));
        const wrapper = document.createElement('div');
        wrapper.className = 'cm-table-widget';
        const head = `<tr>${header.map((cell, index) => `<th style="text-align:${aligns[index] ?? 'left'}">${renderInline(cell)}</th>`).join('')}</tr>`;
        const body = lines
            .slice(2)
            .filter((line) => line.trim() !== '')
            .map((line) => `<tr>${splitRow(line).map((cell, index) => `<td style="text-align:${aligns[index] ?? 'left'}">${renderInline(cell)}</td>`).join('')}</tr>`)
            .join('');
        wrapper.innerHTML = `<table><thead>${head}</thead><tbody>${body}</tbody></table>`;
        wrapper.addEventListener('mousedown', (event) => {
            event.preventDefault();
            view.dispatch({ selection: { anchor: this.from } });
            view.focus();
        });

        return wrapper;
    }

    ignoreEvent(): boolean {
        return true;
    }
}
