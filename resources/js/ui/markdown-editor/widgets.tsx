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
