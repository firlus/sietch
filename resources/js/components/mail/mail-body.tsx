import { useEffect, useRef, useState } from 'react';
import type { MailMessage } from '@/lib/mails';
import { Button } from '@/ui/primitives';

function srcdoc(html: string, loadImages: boolean): string {
    const images = loadImages ? 'https: http: data:' : 'data:';
    const csp = `default-src 'none'; img-src ${images} ${window.location.origin}; style-src 'unsafe-inline'; font-src data:`;

    return `<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="${csp}"><meta name="referrer" content="no-referrer"><base target="_blank"><style>html,body{margin:0;padding:0;background:#fff;color:#1a1a1a;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;overflow-wrap:anywhere}body{padding:12px}img{max-width:100%;height:auto}table{max-width:100%}pre{white-space:pre-wrap}</style></head><body>${html}</body></html>`;
}

/**
 * HTML mail in a sealed frame: no scripts (sandbox without allow-scripts), no external requests
 * until the user loads images, links open in a new tab. allow-same-origin only lets us measure
 * the height; without allow-scripts the content still cannot run code.
 */
function HtmlBody({ message }: { message: MailMessage }) {
    const [loadImages, setLoadImages] = useState(false);
    const [height, setHeight] = useState(120);
    const frame = useRef<HTMLIFrameElement>(null);

    useEffect(() => {
        const element = frame.current;
        if (!element) {
            return;
        }
        let observer: ResizeObserver | undefined;
        const measure = () => {
            const document = element.contentDocument;
            if (!document?.documentElement) {
                return;
            }
            setHeight(Math.min(Math.max(document.documentElement.scrollHeight, 40), 20000));
            observer?.disconnect();
            observer = new ResizeObserver(() => setHeight(Math.min(Math.max(document.documentElement.scrollHeight, 40), 20000)));
            observer.observe(document.body);
            document.querySelectorAll('a[href]').forEach((link) => link.setAttribute('rel', 'noopener noreferrer'));
        };
        element.addEventListener('load', measure);

        return () => {
            element.removeEventListener('load', measure);
            observer?.disconnect();
        };
    }, [loadImages]);

    return (
        <div className="sx-mail-html">
            {message.has_remote_images && !loadImages && (
                <div className="sx-mail-images">
                    <span>Externe Bilder sind blockiert.</span>
                    <Button size="sm" variant="ghost" icon="image" onClick={() => setLoadImages(true)}>
                        Bilder laden
                    </Button>
                </div>
            )}
            <iframe
                key={loadImages ? 'images' : 'plain'}
                ref={frame}
                title="Mail"
                sandbox="allow-popups allow-popups-to-escape-sandbox allow-same-origin"
                srcDoc={srcdoc(message.html ?? '', loadImages)}
                style={{ height }}
            />
        </div>
    );
}

export function MailBody({ message }: { message: MailMessage }) {
    if (message.html) {
        return <HtmlBody message={message} />;
    }

    return <div className="sx-mail-text reading">{message.text?.trim() || message.snippet || ''}</div>;
}
