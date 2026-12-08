import { forwardRef, useState } from 'react';
import { IconButton, Input, type InputProps } from '@/ui/primitives';

/** Password field with a show/hide toggle instead of a confirmation field. */
export const PasswordInput = forwardRef<HTMLInputElement, Omit<InputProps, 'type' | 'trailing'>>(function PasswordInput(props, ref) {
    const [visible, setVisible] = useState(false);

    return (
        <Input
            ref={ref}
            {...props}
            type={visible ? 'text' : 'password'}
            trailing={<IconButton icon={visible ? 'eye-off' : 'eye'} label={visible ? 'Passwort verbergen' : 'Passwort anzeigen'} size="sm" onClick={() => setVisible(!visible)} tabIndex={-1} />}
        />
    );
});
