import { toast } from '@/ui/overlays';

/** Copy text and confirm with a toast. */
export async function copyText(text: string, title: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        toast({ title, icon: 'link' });
    } catch {
        toast({ tone: 'danger', title: 'Kopieren nicht möglich', description: 'Der Browser hat den Zugriff auf die Zwischenablage verweigert.' });
    }
}
