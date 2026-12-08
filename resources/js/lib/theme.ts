export type Theme = 'dark' | 'light';
export type Accent = 'spice' | 'indigo' | 'teal' | 'rose' | 'olive' | 'slate';

export const ACCENTS: Array<{ value: Accent; label: string }> = [
    { value: 'spice', label: 'Gewürz' },
    { value: 'indigo', label: 'Indigo' },
    { value: 'teal', label: 'Petrol' },
    { value: 'rose', label: 'Rose' },
    { value: 'olive', label: 'Oliv' },
    { value: 'slate', label: 'Schiefer' },
];

export function currentTheme(): Theme {
    const explicit = document.documentElement.dataset.theme;
    if (explicit === 'dark' || explicit === 'light') {
        return explicit;
    }

    return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
}

/** Switches without transition, per the design system. */
export function toggleTheme(): Theme {
    const next: Theme = currentTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    localStorage.setItem('sietch.theme', next);

    return next;
}

export function setAccent(accent: Accent): void {
    if (accent === 'spice') {
        delete document.documentElement.dataset.accent;
    } else {
        document.documentElement.dataset.accent = accent;
    }
    localStorage.setItem('sietch.accent', accent);
}

export function currentAccent(): Accent {
    return (localStorage.getItem('sietch.accent') as Accent | null) ?? 'spice';
}
