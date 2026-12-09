import ReactMarkdown, { defaultUrlTransform } from 'react-markdown';
import remarkGfm from 'remark-gfm';
import type { EntityType, MentionMap } from '@/types';
import { MentionChip } from '@/ui/mention-chip';
import { remarkMentions } from '@/ui/remark-mentions';

type MarkdownViewProps = {
    text: string;
    mentions?: MentionMap;
    variant?: 'full' | 'inline' | 'compact';
    className?: string;
};

/** Read-only markdown with mention chips, styled like the editor. */
export function MarkdownView({ text, mentions = {}, variant = 'inline', className }: MarkdownViewProps) {
    return (
        <div className={['sx-markdown', `sx-markdown--${variant}`, className].filter(Boolean).join(' ')}>
            <ReactMarkdown
                remarkPlugins={[remarkGfm, remarkMentions]}
                urlTransform={(url) => (url.startsWith('mention:') ? url : defaultUrlTransform(url))}
                components={{
                    a: ({ href, children }) => {
                        if (href?.startsWith('mention:')) {
                            const [, type, id] = href.split(':');
                            const alias = typeof children === 'string' && children !== '' ? children : null;

                            return <MentionChip type={type as EntityType} id={id} alias={alias} entity={mentions[`${type}:${id}`]} />;
                        }

                        return (
                            <a href={href} target="_blank" rel="noreferrer noopener">
                                {children}
                            </a>
                        );
                    },
                }}
            >
                {text}
            </ReactMarkdown>
        </div>
    );
}
