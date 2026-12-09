import { StateEffect, StateField } from '@codemirror/state';
import type { MentionMap } from '@/types';

export const setMentions = StateEffect.define<MentionMap>();

/** The resolved mention map of the page, so chips can show current titles. New maps merge in, so mentions picked locally keep their title. */
export const mentionsField = StateField.define<MentionMap>({
    create: () => ({}),
    update(value, transaction) {
        for (const effect of transaction.effects) {
            if (effect.is(setMentions)) {
                return { ...value, ...effect.value };
            }
        }

        return value;
    },
});
