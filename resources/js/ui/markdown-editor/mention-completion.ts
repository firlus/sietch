import { autocompletion, type Completion, type CompletionContext, type CompletionResult } from '@codemirror/autocomplete';
import type { Extension } from '@codemirror/state';
import type { EntityRef } from '@/types';
import { mentionsField, setMentions } from './mentions-state';
import { findMentions, mentionQueryBefore, mentionToken } from './syntax';

const DEBOUNCE_MS = 120;

let pending: AbortController | null = null;

function search(query: string, types: string[]): Promise<EntityRef[]> {
    pending?.abort();
    const controller = new AbortController();
    pending = controller;

    return new Promise((resolve) => {
        const timer = window.setTimeout(() => {
            const params = new URLSearchParams({ q: query });
            if (types.length > 0) {
                params.set('types', types.join(','));
            }
            fetch(`/entities/search?${params}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => (response.ok ? response.json() : { results: [] }))
                .then((data: { results: EntityRef[] }) => resolve(data.results))
                .catch(() => resolve([]));
        }, DEBOUNCE_MS);
        controller.signal.addEventListener('abort', () => {
            window.clearTimeout(timer);
            resolve([]);
        });
    });
}

async function mentionSource(context: CompletionContext): Promise<CompletionResult | null> {
    const line = context.state.doc.lineAt(context.pos);
    const query = mentionQueryBefore(context.state.sliceDoc(line.from, context.pos), line.from);
    if (!query) {
        return null;
    }

    let results = await search(query.text, query.types);
    if (context.aborted) {
        return null;
    }

    if (query.text === '') {
        const known = context.state.field(mentionsField);
        const inDocument = findMentions(context.state.doc.toString())
            .map((token) => known[`${token.type}:${token.id}`])
            .filter((entity): entity is EntityRef => entity !== undefined && !entity.trashed);
        const seen = new Set(inDocument.map((entity) => `${entity.type}:${entity.id}`));
        results = [...inDocument, ...results.filter((entity) => !seen.has(`${entity.type}:${entity.id}`)).slice(0, 8)];
    }

    const options: Completion[] = results.map((entity) => ({
        label: entity.title,
        detail: entity.subtitle ?? undefined,
        type: `mention-${entity.type}`,
        apply: (view, _completion, from, to) => {
            const insert = mentionToken(entity.type, entity.id);
            const known = view.state.field(mentionsField);
            view.dispatch({
                changes: { from, to, insert },
                selection: { anchor: from + insert.length },
                effects: setMentions.of({ ...known, [`${entity.type}:${entity.id}`]: entity }),
            });
        },
    }));

    return { from: query.from, to: context.pos, options, filter: false };
}

/** Autocomplete for [[ and @ mentions over tasks, docs and projects. */
export function mentionCompletion(): Extension {
    return autocompletion({
        override: [mentionSource],
        icons: false,
        closeOnBlur: true,
        optionClass: (completion) => `cm-mention-option ${completion.type ?? ''}`,
        addToOptions: [
            {
                position: 20,
                render: (completion) => {
                    const icon = document.createElement('span');
                    icon.className = `cm-mention-option-icon ${completion.type ?? ''}`;

                    return icon;
                },
            },
        ],
    });
}
