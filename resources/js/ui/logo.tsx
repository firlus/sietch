/**
 * The Sietch mark: an asymmetric dune (long windward slope, rounded crest)
 * with the sietch in its lee: nested arches as the sheltered cave mouth.
 * Below 24px the inner arch is left out and the stroke gets heavier.
 */
export function LogoMark({ size = 20, className, title = 'Sietch' }: { size?: number; className?: string; title?: string }) {
    const small = size < 24;

    return (
        <svg className={className} width={size} height={size} viewBox="0 -20 200 200" fill="none" stroke="currentColor" strokeWidth={small ? 16 : 10} strokeLinecap="round" strokeLinejoin="round" role="img" aria-label={title}>
            <path d="M14 134 C46 92 96 42 138 34 C164 30 182 48 186 78 C189 102 184 120 176 134 C122 140 66 140 14 134 Z" />
            {small ? (
                <path d="M72 136 C92 112 114 100 136 100 C154 100 164 114 166 136" />
            ) : (
                <>
                    <path d="M62 136 C84 112 112 96 136 96 C154 96 164 110 166 136" />
                    <path d="M100 137 C112 126 124 120 136 120 C146 120 150 128 151 137" />
                </>
            )}
        </svg>
    );
}
