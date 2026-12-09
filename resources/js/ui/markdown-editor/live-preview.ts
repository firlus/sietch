import { syntaxTree } from '@codemirror/language';
import type { Range } from '@codemirror/state';
import { Decoration, type DecorationSet, EditorView, ViewPlugin, type ViewUpdate } from '@codemirror/view';
import { mentionsField, setMentions } from './mentions-state';
import { findMentions } from './syntax';
import { CheckboxWidget, MentionWidget, RuleWidget } from './widgets';

const HIDDEN_MARKS = new Set(['HeaderMark', 'EmphasisMark', 'CodeMark', 'LinkMark', 'URL', 'StrikethroughMark', 'QuoteMark', 'LinkTitle']);
const INLINE_CLASSES: Record<string, string> = {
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

function build(view: EditorView): DecorationSet {
    const { state } = view;
    const active = activeLines(view);
    const isActive = (pos: number) => active.has(state.doc.lineAt(pos).number);
    const mentions = state.field(mentionsField);
    const decorations: Array<Range<Decoration>> = [];
    const mentionRanges: Array<[number, number]> = [];

    for (const { from, to } of view.visibleRanges) {
        for (const token of findMentions(state.sliceDoc(from, to), from)) {
            mentionRanges.push([token.from, token.to]);
            if (!isActive(token.from)) {
                const widget = new MentionWidget(token.type, token.id, token.alias, mentions[`${token.type}:${token.id}`]);
                decorations.push(Decoration.replace({ widget }).range(token.from, token.to));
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
                    for (let pos = node.from; pos <= node.to; ) {
                        const line = state.doc.lineAt(pos);
                        decorations.push(Decoration.line({ class: 'cm-codeblock' }).range(line.from));
                        pos = line.to + 1;
                    }

                    return false;
                }
                if (INLINE_CLASSES[name] && node.to > node.from) {
                    decorations.push(Decoration.mark({ class: INLINE_CLASSES[name] }).range(node.from, node.to));
                }
                if (name === 'HorizontalRule' && !isActive(node.from)) {
                    decorations.push(Decoration.replace({ widget: new RuleWidget() }).range(node.from, node.to));
                }
                if (name === 'TaskMarker' && !isActive(node.from)) {
                    const checked = /x/i.test(state.sliceDoc(node.from, node.to));
                    decorations.push(Decoration.replace({ widget: new CheckboxWidget(checked) }).range(node.from, node.to));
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
                    decorations.push(Decoration.replace({}).range(node.from, end));
                }

                return undefined;
            },
        });
    }

    return Decoration.set(decorations, true);
}

/** Obsidian-style live preview: formatted markdown, raw syntax only on the cursor line. */
export const livePreview = ViewPlugin.fromClass(
    class {
        decorations: DecorationSet;

        constructor(view: EditorView) {
            this.decorations = build(view);
        }

        update(update: ViewUpdate) {
            const mentionsChanged = update.transactions.some((transaction) => transaction.effects.some((effect) => effect.is(setMentions)));
            if (update.docChanged || update.selectionSet || update.viewportChanged || update.focusChanged || mentionsChanged) {
                this.decorations = build(update.view);
            }
        }
    },
    {
        decorations: (plugin) => plugin.decorations,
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
                while (node.parent && node.name !== 'Link') {
                    node = node.parent;
                }
                const url = node.name === 'Link' ? node.getChild('URL') : null;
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
