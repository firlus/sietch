import { syntaxTree } from '@codemirror/language';
import { type EditorState, type Extension, type Range, StateEffect, StateField } from '@codemirror/state';
import { Decoration, type DecorationSet, EditorView, ViewPlugin, type ViewUpdate } from '@codemirror/view';
import { mentionsField, setMentions } from './mentions-state';
import { findMentions } from './syntax';
import { BulletWidget, CheckboxWidget, CodeLanguageWidget, ImageWidget, isSafeImageUrl, MentionWidget, RuleWidget, TableWidget } from './widgets';

const HIDDEN_MARKS = new Set(['HeaderMark', 'EmphasisMark', 'CodeMark', 'LinkMark', 'URL', 'StrikethroughMark', 'QuoteMark', 'LinkTitle']);
const INLINE_CLASSES: Record<string, string> = {
    Autolink: 'cm-link',
    StrongEmphasis: 'cm-strong',
    Emphasis: 'cm-em',
    Strikethrough: 'cm-strike',
    InlineCode: 'cm-code',
    Link: 'cm-link',
};
const HEADINGS: Record<string, string> = {
    ATXHeading1: 'cm-h1',
    ATXHeading2: 'cm-h2',
    ATXHeading3: 'cm-h3',
    ATXHeading4: 'cm-h3',
    ATXHeading5: 'cm-h3',
    ATXHeading6: 'cm-h3',
};

/** Line numbers that touch the selection: there, markdown stays raw. */
function activeLines(view: EditorView): Set<number> {
    const lines = new Set<number>();
    if (!view.hasFocus) {
        return lines;
    }
    for (const range of view.state.selection.ranges) {
        const first = view.state.doc.lineAt(range.from).number;
        const last = view.state.doc.lineAt(range.to).number;
        for (let line = first; line <= last; line++) {
            lines.add(line);
        }
    }

    return lines;
}

/** Whether the selection touches [from, to] while the editor has focus: that block stays raw. */
function selectionTouches(state: EditorState, focused: boolean, from: number, to: number): boolean {
    return focused && state.selection.ranges.some((range) => range.from <= to && range.to >= from);
}

type Built = { decorations: DecorationSet; atomic: DecorationSet };

function build(view: EditorView): Built {
    const { state } = view;
    const active = activeLines(view);
    const isActive = (pos: number) => active.has(state.doc.lineAt(pos).number);
    const atomic: Array<Range<Decoration>> = [];
    const replace = (from: number, to: number, decoration: Decoration) => {
        const range = decoration.range(from, to);
        decorations.push(range);
        atomic.push(range);
    };
    const mentions = state.field(mentionsField);
    const decorations: Array<Range<Decoration>> = [];
    const mentionRanges: Array<[number, number]> = [];

    for (const { from, to } of view.visibleRanges) {
        for (const token of findMentions(state.sliceDoc(from, to), from)) {
            mentionRanges.push([token.from, token.to]);
            if (!isActive(token.from)) {
                const widget = new MentionWidget(token.type, token.id, token.alias, mentions[`${token.type}:${token.id}`]);
                replace(token.from, token.to, Decoration.replace({ widget }));
            } else {
                decorations.push(Decoration.mark({ class: 'cm-mention-raw' }).range(token.from, token.to));
            }
        }
    }
    const inMention = (from: number, to: number) => mentionRanges.some(([start, end]) => from < end && to > start);

    for (const { from, to } of view.visibleRanges) {
        syntaxTree(state).iterate({
            from,
            to,
            enter: (node) => {
                if (inMention(node.from, node.to)) {
                    return node.name === 'Document' || node.name === 'Paragraph' ? undefined : false;
                }
                const name = node.name;

                if (HEADINGS[name]) {
                    decorations.push(Decoration.line({ class: HEADINGS[name] }).range(state.doc.lineAt(node.from).from));
                }
                if (name === 'Blockquote') {
                    for (let pos = node.from; pos <= node.to; ) {
                        const line = state.doc.lineAt(pos);
                        decorations.push(Decoration.line({ class: 'cm-quote' }).range(line.from));
                        pos = line.to + 1;
                    }
                }
                if (name === 'FencedCode') {
                    const raw = selectionTouches(state, view.hasFocus, node.from, node.to);
                    const first = state.doc.lineAt(node.from);
                    const last = state.doc.lineAt(node.to);
                    const closed = last.number > first.number && /^\s*(```|~~~)/.test(last.text);
                    for (let pos = node.from; pos <= node.to; ) {
                        const line = state.doc.lineAt(pos);
                        const isFence = line.number === first.number || (closed && line.number === last.number);
                        const classes = ['cm-codeblock'];
                        if (line.number === first.number) {
                            classes.push('cm-codeblock-first');
                        }
                        if (line.number === last.number) {
                            classes.push('cm-codeblock-last');
                        }
                        if (isFence && !raw) {
                            classes.push('cm-codeblock-fence');
                        }
                        decorations.push(Decoration.line({ class: classes.join(' ') }).range(line.from));
                        pos = line.to + 1;
                    }
                    if (!raw) {
                        const info = node.node.getChild('CodeInfo');
                        const language = info ? state.sliceDoc(info.from, info.to) : '';
                        if (first.to > first.from) {
                            replace(first.from, first.to, language ? Decoration.replace({ widget: new CodeLanguageWidget(language) }) : Decoration.replace({}));
                        }
                        if (closed && last.to > last.from) {
                            replace(last.from, last.to, Decoration.replace({}));
                        }
                    }

                    return false;
                }
                if (name === 'Table') {
                    return false;
                }
                if (name === 'Image') {
                    const url = node.node.getChild('URL');
                    const href = url ? state.sliceDoc(url.from, url.to) : '';
                    if (!isActive(node.from) && isSafeImageUrl(href)) {
                        const alt = state.sliceDoc(node.from, node.to).match(/^!\[([^\]]*)\]/)?.[1] ?? '';
                        replace(node.from, node.to, Decoration.replace({ widget: new ImageWidget(href, alt) }));

                        return false;
                    }
                }
                if (name === 'ListMark' && !isActive(node.from)) {
                    const list = node.node.parent?.parent;
                    const isTask = node.node.parent?.getChild('Task') !== null;
                    if (isTask) {
                        const end = state.sliceDoc(node.to, node.to + 1) === ' ' ? node.to + 1 : node.to;
                        replace(node.from, end, Decoration.replace({}));
                    } else if (list?.name === 'BulletList') {
                        replace(node.from, node.to, Decoration.replace({ widget: new BulletWidget() }));
                    } else {
                        decorations.push(Decoration.mark({ class: 'cm-list-number' }).range(node.from, node.to));
                    }
                }
                if (name === 'URL' && node.node.parent?.name !== 'Link' && node.node.parent?.name !== 'Image' && node.node.parent?.name !== 'Autolink') {
                    decorations.push(Decoration.mark({ class: 'cm-link' }).range(node.from, node.to));
                }
                if (INLINE_CLASSES[name] && node.to > node.from) {
                    decorations.push(Decoration.mark({ class: INLINE_CLASSES[name] }).range(node.from, node.to));
                }
                if (name === 'HorizontalRule' && !isActive(node.from)) {
                    replace(node.from, node.to, Decoration.replace({ widget: new RuleWidget() }));
                }
                if (name === 'TaskMarker' && !isActive(node.from)) {
                    const checked = /x/i.test(state.sliceDoc(node.from, node.to));
                    replace(node.from, node.to, Decoration.replace({ widget: new CheckboxWidget(checked) }));
                }
                if (HIDDEN_MARKS.has(name) && !isActive(node.from) && node.to > node.from) {
                    let end = node.to;
                    if ((name === 'HeaderMark' || name === 'QuoteMark') && state.sliceDoc(end, end + 1) === ' ') {
                        end += 1;
                    }
                    if (name === 'URL' || name === 'LinkTitle') {
                        const parent = node.node.parent;
                        if (parent?.name !== 'Link') {
                            return undefined;
                        }
                    }
                    replace(node.from, end, Decoration.replace({}));
                }

                return undefined;
            },
        });
    }

    return { decorations: Decoration.set(decorations, true), atomic: Decoration.set(atomic, true) };
}

/** Focus as editor state, so the block-widget field can show the block under the cursor raw. */
const setFocused = StateEffect.define<boolean>();
const focusedField = StateField.define<boolean>({
    create: () => false,
    update: (value, transaction) => transaction.effects.reduce((current, effect) => (effect.is(setFocused) ? effect.value : current), value),
});

/** Tables need block widgets, which only a state field may provide. */
function buildTables(state: EditorState): DecorationSet {
    const focused = state.field(focusedField);
    const decorations: Array<Range<Decoration>> = [];
    syntaxTree(state).iterate({
        enter: (node) => {
            if (node.name !== 'Table') {
                return node.name === 'Document' || node.name === 'Blockquote' || node.name === 'ListItem' || node.name === 'BulletList' || node.name === 'OrderedList' ? undefined : false;
            }
            const from = state.doc.lineAt(node.from).from;
            const to = state.doc.lineAt(node.to).to;
            if (!selectionTouches(state, focused, from, to)) {
                decorations.push(Decoration.replace({ widget: new TableWidget(state.sliceDoc(from, to), from), block: true }).range(from, to));
            }

            return false;
        },
    });

    return Decoration.set(decorations, true);
}

const tablesField = StateField.define<DecorationSet>({
    create: buildTables,
    update: (value, transaction) =>
        transaction.docChanged || transaction.selection || transaction.effects.some((effect) => effect.is(setFocused)) || syntaxTree(transaction.state) !== syntaxTree(transaction.startState)
            ? buildTables(transaction.state)
            : value,
    provide: (field) => [EditorView.decorations.from(field), EditorView.atomicRanges.of((view) => view.state.field(field))],
});

/** Inline decorations (and code fences) for the visible ranges. */
const inlinePreview = ViewPlugin.fromClass(
    class {
        decorations: DecorationSet;
        atomic: DecorationSet;

        constructor(view: EditorView) {
            ({ decorations: this.decorations, atomic: this.atomic } = build(view));
        }

        update(update: ViewUpdate) {
            const mentionsChanged = update.transactions.some((transaction) => transaction.effects.some((effect) => effect.is(setMentions)));
            const treeChanged = syntaxTree(update.state) !== syntaxTree(update.startState);
            if (update.docChanged || update.selectionSet || update.viewportChanged || update.focusChanged || mentionsChanged || treeChanged) {
                ({ decorations: this.decorations, atomic: this.atomic } = build(update.view));
            }
        }
    },
    {
        decorations: (plugin) => plugin.decorations,
        provide: (plugin) => EditorView.atomicRanges.of((view) => view.plugin(plugin)?.atomic ?? Decoration.none),
        eventHandlers: {
            mousedown(event, view) {
                if (!(event.metaKey || event.ctrlKey)) {
                    return false;
                }
                const pos = view.posAtCoords({ x: event.clientX, y: event.clientY });
                if (pos === null) {
                    return false;
                }
                let node = syntaxTree(view.state).resolveInner(pos, 1);
                while (node.parent && node.name !== 'Link' && node.name !== 'Autolink' && node.name !== 'URL') {
                    node = node.parent;
                }
                const url = node.name === 'URL' ? node : node.name === 'Link' || node.name === 'Autolink' ? node.getChild('URL') : null;
                if (url) {
                    window.open(view.state.sliceDoc(url.from, url.to), '_blank', 'noopener');
                    event.preventDefault();

                    return true;
                }

                return false;
            },
        },
    },
);

/**
 * Obsidian-style live preview: formatted markdown; raw syntax only on the cursor line (inline)
 * or in the block under the cursor (code blocks, tables). Without focus everything is rendered.
 */
export const livePreview: Extension = [
    focusedField,
    EditorView.focusChangeEffect.of((_state, focusing) => setFocused.of(focusing)),
    tablesField,
    inlinePreview,
];
