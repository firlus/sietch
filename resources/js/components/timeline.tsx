import { useState } from 'react';
import { ActorMark, describeActivity, type Activity, type ActivityNoun } from '@/lib/activity-text';
import { formatTimestamp } from '@/lib/format';
import type { MentionMap } from '@/types';
import { MarkdownEditor } from '@/ui/markdown-editor';
import { MarkdownView } from '@/ui/markdown-view';
import { Button } from '@/ui/primitives';

type Comment = { id: string; body: string; actor: { type: 'user' | 'agent' | 'system'; name: string }; created_at: string };

/** "Verlauf": comments and history in time order, with a comment composer. */
export function Timeline({ noun, comments, activities, mentions, onSend }: { noun: ActivityNoun; comments: Comment[]; activities: Activity[]; mentions: MentionMap; onSend: (body: string, done: () => void) => void }) {
    const [body, setBody] = useState('');
    const [composerKey, setComposerKey] = useState(0);
    const entries = [
        ...comments.map((comment) => ({ kind: 'comment' as const, at: comment.created_at, comment })),
        ...activities.map((activity) => ({ kind: 'activity' as const, at: activity.created_at, activity })),
    ].sort((a, b) => a.at.localeCompare(b.at));

    const send = (text = body) => {
        if (!text.trim()) {
            return;
        }
        onSend(text.trim(), () => {
            setBody('');
            setComposerKey((key) => key + 1);
        });
    };

    return (
        <div className="sx-detail-section">
            <span className="micro sx-muted">VERLAUF</span>
            {entries.map((entry) =>
                entry.kind === 'comment' ? (
                    <div key={entry.comment.id} className="sx-comment">
                        <div className="sx-activity">
                            <ActorMark actor={entry.comment.actor} />
                            <span>
                                <b>{entry.comment.actor.name}</b>
                            </span>
                            <span className="sx-muted">{formatTimestamp(entry.comment.created_at)}</span>
                        </div>
                        <MarkdownView className="sx-comment-body" text={entry.comment.body} mentions={mentions} />
                    </div>
                ) : (
                    <div key={entry.activity.id} className="sx-activity">
                        <ActorMark actor={entry.activity.actor} />
                        <span>
                            <b>{entry.activity.actor.name}</b> {describeActivity(entry.activity, noun)}
                        </span>
                        <span className="sx-muted">{formatTimestamp(entry.activity.created_at)}</span>
                    </div>
                ),
            )}
            <div className="sx-composer">
                <MarkdownEditor key={composerKey} variant="compact" value={body} mentions={mentions} placeholder="Kommentar schreiben… [[ erwähnt Aufgaben und Docs" ariaLabel="Kommentar" onChange={setBody} onSave={send} />
                <Button size="sm" variant="secondary" shortcut="mod+enter" onClick={() => send()} disabled={!body.trim()}>
                    Senden
                </Button>
            </div>
        </div>
    );
}
