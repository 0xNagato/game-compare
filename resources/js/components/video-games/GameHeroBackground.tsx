type GameHeroBackgroundProps = {
    backgrounds: string[];
    currentBgIndex: number;
};

export default function GameHeroBackground({
    backgrounds,
    currentBgIndex,
}: GameHeroBackgroundProps) {
    return (
        <div className="fixed inset-0 z-0 h-[80vh] w-full overflow-hidden">
            <div className="absolute inset-0 z-10 bg-gradient-to-b from-transparent via-[var(--game-background)]/20 to-[var(--game-background)]" />
            <div className="absolute inset-0 z-10 bg-gradient-to-r from-[var(--game-background)] via-[var(--game-background)]/10 to-transparent" />

            {backgrounds.map((bg, index) => (
                <div
                    key={bg}
                    className={`absolute inset-0 h-full w-full transition-opacity duration-[2000ms] ease-in-out ${
                        index === currentBgIndex ? 'opacity-60' : 'opacity-0'
                    }`}
                >
                    <img src={bg} alt="" className="h-full w-full object-cover" />
                </div>
            ))}

            {backgrounds.length === 0 && (
                <div className="absolute inset-0 bg-gray-900 opacity-60" />
            )}
        </div>
    );
}
