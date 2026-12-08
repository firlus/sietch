import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';

/** Centered card on the app background for setup, login and password screens. */
export default function AuthLayout({ title, description, steps, children, footer }: { title: string; description?: ReactNode; steps?: [number, number]; children: ReactNode; footer?: ReactNode }) {
    return (
        <main className="sx-auth">
            <Head title={title} />
            <div className="sx-auth-card">
                <div className="sx-auth-brand">
                    <span className="sx-side-ws-mark" aria-hidden="true">
                        S
                    </span>
                    Sietch
                </div>
                <div className="sx-auth-head">
                    {steps && (
                        <div className="sx-steps">
                            <span>
                                Schritt <b>{steps[0]}</b> von {steps[1]}
                            </span>
                        </div>
                    )}
                    <h1 className="title-1" style={{ margin: 0 }}>
                        {title}
                    </h1>
                    {description && <p>{description}</p>}
                </div>
                {children}
                {footer && <div className="sx-auth-foot">{footer}</div>}
            </div>
        </main>
    );
}
