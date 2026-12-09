import type { Link, Parent, Root, Text } from 'mdast';
import { findMentions } from '@/ui/markdown-editor/syntax';

/**
 * Turns stored mention tokens in text nodes into links with a "mention:"
 * URL, which MarkdownView renders as chips. Code is not touched (it is not a
 * text node).
 */
export function remarkMentions() {
    return (tree: Root) => {
        const walk = (node: Parent) => {
            for (let index = 0; index < node.children.length; index++) {
                const child = node.children[index];
                if (child.type === 'text') {
                    const replaced = split(child);
                    if (replaced) {
                        node.children.splice(index, 1, ...replaced);
                        index += replaced.length - 1;
                    }
                } else if ('children' in child && child.type !== 'link') {
                    walk(child as Parent);
                }
            }
        };
        walk(tree);
    };
}

function split(node: Text): Array<Text | Link> | null {
    const tokens = findMentions(node.value);
    if (tokens.length === 0) {
        return null;
    }

    const parts: Array<Text | Link> = [];
    let cursor = 0;
    for (const token of tokens) {
        if (token.from > cursor) {
            parts.push({ type: 'text', value: node.value.slice(cursor, token.from) });
        }
        parts.push({ type: 'link', url: `mention:${token.type}:${token.id}`, children: [{ type: 'text', value: token.alias ?? '' }] });
        cursor = token.to;
    }
    if (cursor < node.value.length) {
        parts.push({ type: 'text', value: node.value.slice(cursor) });
    }

    return parts;
}
