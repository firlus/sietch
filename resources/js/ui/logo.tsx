/**
 * The Sietch mark: an S drawn as a dune slip face inside a rounded rock, with
 * two wind-swept dune crests. Below 24px the crests are left out and the
 * stroke gets heavier, so the mark stays legible.
 */
export function LogoMark({ size = 20, className, title = 'Sietch' }: { size?: number; className?: string; title?: string }) {
    const small = size < 24;

    return (
        <svg className={className} width={size} height={size} viewBox="0 0 200 200" fill="none" stroke="currentColor" strokeWidth={small ? 18 : 11} strokeLinecap="round" strokeLinejoin="round" role="img" aria-label={title}>
            {small ? (
                <>
                    <circle cx="100" cy="100" r="78" />
                    <path d="M159 50 C130 28 68 36 66 72 C65 94 84 98 100 100 C116 102 135 106 134 128 C132 164 72 172 41 150" />
                </>
            ) : (
                <>
                    <circle cx="100" cy="100" r="80" />
                    <path d="M161.3 48.6 C130 26 66 34 64 70 C63 92 82 98 100 100 C118 102 137 108 136 130 C134 166 70 174 38.7 151.4" />
                    <path d="M179 88 C158 68 112 66 104 82" />
                    <path d="M21 112 C42 132 88 134 96 118" />
                </>
            )}
        </svg>
    );
}
