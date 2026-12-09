import { EditorSelection } from '@codemirror/state';
import type { EditorView } from '@codemirror/view';
import { wrapText } from './syntax';

/** Wrap each selection in a marker (mod+b, mod+i). */
export function wrapSelection(marker: string) {
    return (view: EditorView): boolean => {
        view.dispatch(
            view.state.changeByRange((range) => {
                const text = view.state.sliceDoc(range.from, range.to);
                const wrapped = wrapText(text, marker);
                const anchor = range.empty ? range.from + marker.length : range.from;
                const head = range.empty ? anchor : range.from + wrapped.length;

                return { changes: { from: range.from, to: range.to, insert: wrapped }, range: EditorSelection.range(anchor, head) };
            }),
        );

        return true;
    };
}

/** mod+k: turn the selection into [text](url) and select the url placeholder. */
export function insertLink(view: EditorView): boolean {
    view.dispatch(
        view.state.changeByRange((range) => {
            const text = view.state.sliceDoc(range.from, range.to) || 'Link';
            const insert = `[${text}](url)`;
            const urlFrom = range.from + text.length + 3;

            return { changes: { from: range.from, to: range.to, insert }, range: EditorSelection.range(urlFrom, urlFrom + 3) };
        }),
    );

    return true;
}
