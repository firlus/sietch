import { defaultKeymap, history, historyKeymap, indentWithTab } from '@codemirror/commands';
import { markdown, markdownLanguage } from '@codemirror/lang-markdown';
import { EditorState, type Extension } from '@codemirror/state';
import { EditorView, keymap, placeholder as placeholderExtension } from '@codemirror/view';
import { forwardRef, useEffect, useImperativeHandle, useRef } from 'react';
import type { MentionMap } from '@/types';
import { insertLink, wrapSelection } from './markdown-editor/commands';
import { livePreview } from './markdown-editor/live-preview';
import { mentionCompletion } from './markdown-editor/mention-completion';
import { mentionsField, setMentions } from './markdown-editor/mentions-state';

export type MarkdownEditorVariant = 'full' | 'inline' | 'compact';

export type MarkdownEditorHandle = {
    focus: () => void;
    insert: (text: string) => void;
};

type MarkdownEditorProps = {
    value: string;
    onChange: (value: string) => void;
    onSave?: (value: string) => void;
    onBlur?: (value: string) => void;
    onFocus?: () => void;
    onEscape?: () => void;
    variant?: MarkdownEditorVariant;
    placeholder?: string;
    autoFocus?: boolean;
    mentions?: MentionMap;
    /** Offer [[ / @ mention autocompletion (default on). */
    mentionSearch?: boolean;
    extensions?: Extension[];
    className?: string;
    ariaLabel?: string;
};

/**
 * Cursor and selection colours. CodeMirror injects its base theme unlayered, so it beats the
 * layered app CSS; `EditorView.theme` rules are unlayered too and more specific.
 */
const editorTheme = EditorView.theme({
    '.cm-content': { caretColor: 'var(--accent)' },
    '.cm-cursor, .cm-dropCursor': { borderLeftColor: 'var(--accent) !important', borderLeftWidth: '2px' },
    '&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground, .cm-selectionBackground, .cm-content ::selection': {
        background: 'var(--selection) !important',
    },
});

/**
 * The editing behaviour every Sietch markdown editor shares (docs, descriptions, comments, mail
 * drafts): markdown with list continuation, Tab indentation, live preview, mentions, theme.
 * Variants differ only in typography and size.
 */
export function markdownExtensions({ mentionSearch = true }: { mentionSearch?: boolean } = {}): Extension[] {
    return [
        history(),
        markdown({ base: markdownLanguage }),
        EditorView.lineWrapping,
        editorTheme,
        mentionsField,
        livePreview,
        mentionSearch ? mentionCompletion() : [],
    ];
}

/**
 * Markdown editor with Obsidian-style live preview (CodeMirror 6). The value
 * stays plain markdown; saving (debounced, on blur) is up to the caller.
 */
export const MarkdownEditor = forwardRef<MarkdownEditorHandle, MarkdownEditorProps>(function MarkdownEditor(
    { value, onChange, onSave, onBlur, onFocus, onEscape, variant = 'inline', placeholder, autoFocus, mentions, mentionSearch = true, extensions = [], className, ariaLabel },
    ref,
) {
    const host = useRef<HTMLDivElement>(null);
    const view = useRef<EditorView | null>(null);
    const callbacks = useRef({ onChange, onSave, onBlur, onFocus, onEscape });
    callbacks.current = { onChange, onSave, onBlur, onFocus, onEscape };

    useImperativeHandle(ref, () => ({
        focus: () => view.current?.focus(),
        insert: (text: string) => {
            const current = view.current;
            if (!current) {
                return;
            }
            current.dispatch(current.state.replaceSelection(text));
            current.focus();
        },
    }));

    useEffect(() => {
        if (!host.current) {
            return;
        }

        const editorKeymap = keymap.of([
            { key: 'Mod-b', run: wrapSelection('**') },
            { key: 'Mod-i', run: wrapSelection('*') },
            { key: 'Mod-k', run: insertLink },
            {
                key: 'Mod-Enter',
                run: (editor) => {
                    callbacks.current.onSave?.(editor.state.doc.toString());

                    return callbacks.current.onSave !== undefined;
                },
            },
            {
                key: 'Escape',
                run: (editor) => {
                    editor.contentDOM.blur();
                    callbacks.current.onEscape?.();

                    return true;
                },
            },
            indentWithTab,
            ...historyKeymap,
            ...defaultKeymap,
        ]);

        const created = new EditorView({
            parent: host.current,
            state: EditorState.create({
                doc: value,
                extensions: [
                    markdownExtensions({ mentionSearch }),
                    ...extensions,
                    editorKeymap,
                    placeholder ? placeholderExtension(placeholder) : [],
                    EditorView.contentAttributes.of({ 'aria-label': ariaLabel ?? placeholder ?? 'Text', 'aria-multiline': 'true' }),
                    EditorView.updateListener.of((update) => {
                        if (update.docChanged) {
                            callbacks.current.onChange(update.state.doc.toString());
                        }
                        if (update.focusChanged) {
                            if (update.view.hasFocus) {
                                callbacks.current.onFocus?.();
                            } else {
                                callbacks.current.onBlur?.(update.state.doc.toString());
                            }
                        }
                    }),
                ],
            }),
        });
        view.current = created;
        if (mentions) {
            created.dispatch({ effects: setMentions.of(mentions) });
        }
        if (autoFocus) {
            created.focus();
            created.dispatch({ selection: { anchor: created.state.doc.length } });
        }

        return () => {
            created.destroy();
            view.current = null;
        };
        // The editor is created once; value and mentions sync below.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [variant]);

    useEffect(() => {
        const current = view.current;
        if (!current || current.hasFocus || current.state.doc.toString() === value) {
            return;
        }
        current.dispatch({ changes: { from: 0, to: current.state.doc.length, insert: value } });
    }, [value]);

    useEffect(() => {
        view.current?.dispatch({ effects: setMentions.of(mentions ?? {}) });
    }, [mentions]);

    return <div ref={host} className={['sx-editor', `sx-editor--${variant}`, className].filter(Boolean).join(' ')} />;
});
