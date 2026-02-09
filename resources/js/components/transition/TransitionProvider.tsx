import { router } from '@inertiajs/react';
import React, {
    createContext,
    useCallback, useEffect,
    useContext,
    useMemo,
    useRef,
    useState,
} from 'react';
import { AnimatePresence, motion } from 'framer-motion';

type TransitionContextValue = {
    navigateCardToDetail: (
        href: string,
        type?: 'box' | 'pokemon' | 'pixel' | 'speed' | 'cover',
        theme?: { primary: string } | null,
        coverUrl?: string | null,
    ) => Promise<void>;
    isRunning: boolean;
};

const TransitionContext = createContext<TransitionContextValue | null>(null);

export function useTransitionNav() {
    const ctx = useContext(TransitionContext);
    if (!ctx) {
        throw new Error(
            'useTransitionNav must be used inside <TransitionProvider />',
        );
    }
    return ctx;
}

export function TransitionProvider({
    children,
}: {
    children: React.ReactNode;
}) {
    const videoRef = useRef<HTMLVideoElement | null>(null);

    const [isRunning, setIsRunning] = useState(false);
    const [videoSrc, setVideoSrc] = useState<string | null>(null);
    const [videoVisible, setVideoVisible] = useState(false);

    // Pokemon Transition State
    const [pokemonVisible, setPokemonVisible] = useState(false);
    // idle = offscreen (open), in = onscreen (closed), out = offscreen (open)
    const [pokeState, setPokeState] = useState<'idle' | 'in' | 'out'>('idle');
    const [showFlash, setShowFlash] = useState(false);
    const [distortion, setDistortion] = useState(0);
    const [themeColor, setThemeColor] = useState('#EAB308'); // Default yellow
    const [currentType, setCurrentType] = useState<
        'box' | 'pokemon' | 'pixel' | 'speed' | 'cover'
    >('pokemon');

    const [coverVisible, setCoverVisible] = useState(false);
    const [coverImage, setCoverImage] = useState<string | null>(null);
    const [coverTheme, setCoverTheme] = useState('#111827');

    const playVideo = useCallback(async (src: string) => {
        const v = videoRef.current;
        if (!v) return;

        setVideoSrc(src);
        setVideoVisible(true);

        await new Promise((r) => setTimeout(r, 0));
        v.currentTime = 0;
        try {
            await v.play();
        } catch (e) {
            console.error('Video play failed', e);
        }
    }, []);

    const hideVideo = useCallback(() => {
        const v = videoRef.current;
        if (v) v.pause();
        setVideoVisible(false);
    }, []);

    /**
     * Pokemon "Battle Start" Transition (Enhanced Finzar-Style)
     */
    const runPokemonTransition = useCallback(async (href: string) => {
        console.log(
            '[Transition] Starting Enhanced Pokemon transition to:',
            href,
        );

        // 1. Initial State
        setPokeState('idle');
        setPokemonVisible(true);
        setDistortion(0);

        // 2. The "Warp" Phase (Turbulent Displace feel)
        // Ramp up distortion quickly
        const start = Date.now();
        const warpDuration = 400;
        const animateWarp = () => {
            const elapsed = Date.now() - start;
            const progress = Math.min(elapsed / warpDuration, 1);
            setDistortion(progress * 80); // Scale filter intensity
            if (progress < 1) requestAnimationFrame(animateWarp);
        };
        requestAnimationFrame(animateWarp);

        await new Promise((r) => setTimeout(r, 200));

        // 3. The "Flash"
        setShowFlash(true);
        setTimeout(() => setShowFlash(false), 150);

        // 4. Trigger Slide In (Close Curtains)
        setPokeState('in');

        // Wait for slide-in animation
        await new Promise((r) => setTimeout(r, 600));

        // 5. Navigation
        console.log('[Transition] Navigating');
        router.visit(href);

        await new Promise((r) => setTimeout(r, 600));

        // 6. Slide Out (Open Curtains)
        setPokeState('out');
        setDistortion(0); // Reset warp
        await new Promise((r) => setTimeout(r, 800));

        // Reset
        setPokemonVisible(false);
        setPokeState('idle');
    }, []);


    const runCoverTransition = useCallback(async (href: string, image?: string | null, theme?: string | null) => {
        if (!image) {
            await runPokemonTransition(href);
            return;
        }

        const nextTheme = theme || '#111827';
        setCoverTheme(nextTheme);
        setCoverImage(image);
        setCoverVisible(true);

        await new Promise((r) => setTimeout(r, 150));
        await new Promise<void>((resolve) => {
            router.visit(href, {
                onFinish: () => resolve(),
            });
        });
        await new Promise((r) => setTimeout(r, 250));
        setCoverVisible(false);
    }, [runPokemonTransition]);

    const navigateCardToDetail = useCallback(
        async (
            href: string,
            type: 'box' | 'pokemon' | 'pixel' | 'speed' | 'cover' = 'pokemon',
            theme?: { primary: string } | null,
            coverUrl?: string | null,
        ) => {
            if (isRunning) return;
            setIsRunning(true);

            if (theme?.primary) {
                setThemeColor(theme.primary);
            } else {
                setThemeColor('#EAB308'); // Reset to default
            }
            setCurrentType(type);

            const safetyTimer = setTimeout(() => {
                if (isRunning) {
                    setIsRunning(false);
                    setPokemonVisible(false);
                    setCoverVisible(false);
                }
            }, 6000);

            try {
                if (type === 'cover') {
                    await runCoverTransition(href, coverUrl, theme?.primary ?? null);
                } else if (
                    type === 'pokemon' ||
                    type === 'pixel' ||
                    type === 'speed'
                ) {
                    await runPokemonTransition(href);
                } else {
                    await playVideo('/transitions/box-out.mp4');
                    await new Promise((r) => setTimeout(r, 420));
                    router.visit(href);
                    await playVideo('/transitions/box-in.mp4');
                    await new Promise((r) => setTimeout(r, 650));
                    hideVideo();
                }
            } catch (e) {
                console.error('[Transition] Error:', e);
            } finally {
                clearTimeout(safetyTimer);
                setIsRunning(false);
                hideVideo();
                setPokemonVisible(false);
                setCoverVisible(false);
            }
        },
        [hideVideo, isRunning, playVideo, runPokemonTransition, runCoverTransition],
    );

    const value = useMemo(
        () => ({ navigateCardToDetail, isRunning }),
        [navigateCardToDetail, isRunning],
    );


    // Safety: Reset transition state on ANY navigation to prevent stuck overlays
    useEffect(() => {
        const removeStartListener = router.on('start', () => {
            // Optional: could set isRunning here if we wanted auto-transitions
        });

        const removeFinishListener = router.on('finish', () => {
            console.log('[Transition] Navigation finished, forcing reset');
            setIsRunning(false);
            setPokemonVisible(false);
            setCoverVisible(false);
            setVideoVisible(false);
            setPokeState('idle');
            setDistortion(0);
        });

        return () => {
            removeStartListener();
            removeFinishListener();
        };
    }, []);

    return (
        <TransitionContext.Provider value={value}>

            <AnimatePresence>
                {coverVisible && (
                    <motion.div
                        data-transition="cover"
                        className="fixed inset-0 z-[120] flex items-center justify-center bg-black"
                        style={{ backgroundColor: coverTheme }}
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }}
                    >
                        {coverImage ? (
                            <div className="relative h-full w-full">
                                <div className="absolute inset-0 flex items-center justify-center">
                                    <motion.img
                                        src={coverImage}
                                        alt=""
                                        className="h-[70vh] w-auto max-w-[80vw] rounded-3xl shadow-[0_50px_120px_rgba(0,0,0,0.6)]"
                                        initial={{ scale: 0.72, opacity: 0 }}
                                        animate={{ scale: 1, opacity: 1 }}
                                        exit={{ scale: 1.02, opacity: 0 }}
                                        transition={{ duration: 0.6, ease: [0.22, 1, 0.36, 1] }}
                                    />
                                </div>
                                <div className="absolute inset-0 bg-gradient-to-b from-black/10 via-transparent to-black/40" />
                            </div>
                        ) : null}
                    </motion.div>
                )}
            </AnimatePresence>

            {/* UI Effects Layer */}
            <style>
                {`
                    @keyframes pkmn-shake {
                        0% { transform: translate(0, 0); }
                        25% { transform: translate(8px, -8px); }
                        50% { transform: translate(-8px, 8px); }
                        75% { transform: translate(8px, 8px); }
                        100% { transform: translate(0, 0); }
                    }
                    .animate-pkmn-shake {
                        animation: pkmn-shake 0.08s cubic-bezier(.36,.07,.19,.97) both infinite;
                    }
                    @keyframes pkmn-particle {
                        0% { 
                            transform: scale(0) rotate(0deg) translate(0, 0); 
                            opacity: 0; 
                            filter: blur(4px);
                        }
                        20% { 
                            opacity: 1; 
                            filter: blur(0px);
                        }
                        100% { 
                            transform: scale(var(--tw-scale, 1.5)) rotate(var(--tw-rotate, 180deg)) translate(var(--tw-translate-x), var(--tw-translate-y)); 
                            opacity: 0; 
                            filter: blur(2px);
                        }
                    }
                    @keyframes energy-pulse {
                        0% { transform: scale(1); opacity: 0.3; }
                        50% { transform: scale(1.05); opacity: 0.5; }
                        100% { transform: scale(1); opacity: 0.3; }
                    }
                `}
            </style>

            <div
                className={distortion > 0 ? 'animate-pkmn-shake' : ''}
                style={{
                    filter: 'none',
                    transform: 'none',
                    transition:
                        pokeState === 'in'
                            ? 'none'
                            : 'transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1)',
                }}
            >
                {children}
            </div>

            {/* SVG Filters for Warp */}
            <svg
                style={{
                    position: 'absolute',
                    width: 0,
                    height: 0,
                    pointerEvents: 'none',
                }}
            >
                <defs>
                    <filter id="pkmn-warp">
                        <feTurbulence
                            type="fractalNoise"
                            baseFrequency={
                                currentType === 'pixel' ? '0.99' : '0.08'
                            }
                            numOctaves={currentType === 'pixel' ? '1' : '3'}
                            seed={distortion}
                            result="noise"
                        />
                        <feDisplacementMap
                            in="SourceGraphic"
                            in2="noise"
                            scale={
                                currentType === 'pixel'
                                    ? distortion * 5
                                    : distortion * 2.2
                            }
                            xChannelSelector="R"
                            yChannelSelector="G"
                            result="displaced"
                        />
                        <feGaussianBlur
                            in="displaced"
                            stdDeviation={
                                currentType === 'speed'
                                    ? distortion / 5
                                    : distortion / 25
                            }
                        />
                    </filter>
                </defs>
            </svg>

            {/* Video Overlay (Box) */}
            <div
                style={{
                    position: 'fixed',
                    inset: 0,
                    pointerEvents: 'none',
                    opacity: videoVisible ? 1 : 0,
                    transition: 'opacity 140ms ease',
                    zIndex: 999999,
                }}
            >
                <video
                    ref={videoRef}
                    src={videoSrc ?? undefined}
                    playsInline
                    muted
                    preload="auto"
                    className="block h-full w-full object-cover"
                />
            </div>

            {/* Pokemon Overlay */}
            {pokemonVisible && (
                <div className="pointer-events-none fixed inset-0 z-[100000] flex flex-col items-center justify-center overflow-hidden">
                    {/* Enhanced Radial Energy Layer */}
                    <div
                        className={`absolute inset-0 transition-opacity duration-300 ${pokeState === 'in' ? 'opacity-100' : 'opacity-0'}`}
                        style={{
                            backgroundColor: '#050510',
                            backgroundImage: `radial-gradient(circle at center, ${themeColor}66 0%, rgba(10,10,30,1) 70%)`,
                            mixBlendMode: 'screen',
                        }}
                    >
                        <div
                            className="absolute inset-[-100%] animate-[spin_4s_linear_infinite]"
                            style={{
                                backgroundImage: `conic-gradient(from_0deg,transparent_0deg,${themeColor}66_20deg,transparent_40deg)`,
                                opacity: 0.3,
                            }}
                        />
                        <div
                            className="absolute inset-0 animate-[energy-pulse_2s_ease-in-out_infinite]"
                            style={{
                                backgroundImage: `radial-gradient(circle_at_center,${themeColor}33_0%,transparent_60%)`,
                            }}
                        />
                    </div>

                    {/* Top Half */}
                    <div
                        className={`absolute inset-x-0 top-0 z-20 flex h-1/2 items-end justify-center overflow-hidden border-b-[6px] bg-slate-950 transition-all duration-400`}
                        style={{
                            borderColor: themeColor,
                            transitionTimingFunction:
                                'cubic-bezier(0.95, 0.05, 0.795, 0.035)', // Snappy Close
                            boxShadow: `0 10px 100px rgba(0,0,0,1), inset 0 -40px 80px ${themeColor}33`,
                            transform:
                                pokeState === 'in'
                                    ? 'translateY(0)'
                                    : 'translateY(-100%)',
                            opacity: pokeState === 'in' ? 1 : 0,
                            willChange: 'transform, opacity',
                        }}
                    >
                        <img
                            src="/transitions/pokemon/frame-1.png"
                            className="h-full w-auto max-w-none scale-125 object-cover opacity-40 mix-blend-screen"
                            alt=""
                        />
                        <div
                            className="absolute inset-0"
                            style={{
                                backgroundImage: `linear-gradient(to top, ${themeColor}66, transparent, transparent)`,
                            }}
                        />
                        <div className="absolute inset-x-0 bottom-0 h-[2px] bg-white shadow-[0_0_15px_rgba(255,255,255,0.8)] brightness-150" />
                    </div>

                    {/* Bottom Half */}
                    <div
                        className={`absolute inset-x-0 bottom-0 z-20 flex h-1/2 items-start justify-center overflow-hidden border-t-[6px] bg-slate-950 transition-all duration-400`}
                        style={{
                            borderColor: themeColor,
                            transitionTimingFunction:
                                'cubic-bezier(0.95, 0.05, 0.795, 0.035)', // Snappy Close
                            boxShadow: `0 -10px 100px rgba(0,0,0,1), inset 0 40px 80px ${themeColor}33`,
                            transform:
                                pokeState === 'in'
                                    ? 'translateY(0)'
                                    : 'translateY(100%)',
                            opacity: pokeState === 'in' ? 1 : 0,
                            willChange: 'transform, opacity',
                        }}
                    >
                        <img
                            src="/transitions/pokemon/frame-2.png"
                            className="h-full w-auto max-w-none scale-125 object-cover opacity-40 mix-blend-screen"
                            alt=""
                        />
                        <div
                            className="absolute inset-0"
                            style={{
                                backgroundImage: `linear-gradient(to bottom, ${themeColor}66, transparent, transparent)`,
                            }}
                        />
                        <div className="absolute inset-x-0 top-0 h-[2px] bg-white shadow-[0_0_15px_rgba(255,255,255,0.8)] brightness-150" />
                    </div>

                    {/* Impact Center Flash */}
                    <div
                        className={`absolute z-40 h-[2px] w-full bg-white shadow-[0_0_40px_rgba(255,255,255,1)] transition-all duration-200 ${pokeState === 'in' ? 'scale-y-100 opacity-100' : 'scale-y-0 opacity-0'}`}
                    />
                    <div
                        className={`absolute z-30 h-12 w-full blur-3xl transition-all duration-300 ${pokeState === 'in' ? 'scale-y-100 opacity-100' : 'scale-y-0 opacity-0'}`}
                        style={{ backgroundColor: `${themeColor}4d` }}
                    />

                    {/* Energy Particles */}
                    {pokeState === 'in' && (
                        <div className="absolute inset-0 z-25">
                            {[...Array(40)].map((_, i) => {
                                const x = (Math.random() - 0.5) * 1200;
                                const y = (Math.random() - 0.5) * 1000;
                                const scale = 0.5 + Math.random() * 2;
                                const rotate = Math.random() * 360;
                                const delay = Math.random() * 0.3;
                                
                            
    // Safety: Reset transition state on ANY navigation to prevent stuck overlays
    useEffect(() => {
        const removeStartListener = router.on('start', () => {
            // Optional: could set isRunning here if we wanted auto-transitions
        });

        const removeFinishListener = router.on('finish', () => {
            console.log('[Transition] Navigation finished, forcing reset');
            setIsRunning(false);
            setPokemonVisible(false);
            setCoverVisible(false);
            setVideoVisible(false);
            setPokeState('idle');
            setDistortion(0);
        });

        return () => {
            removeStartListener();
            removeFinishListener();
        };
    }, []);

    return (
                                    <div
                                        key={i}
                                        className="absolute h-3 w-3 rotate-45"
                                        style={
                                            {
                                                backgroundColor: themeColor,
                                                boxShadow: `0 0 8px ${themeColor}CC`,
                                                left: '50%',
                                                top: '50%',
                                                '--tw-translate-x': `${x}px`,
                                                '--tw-translate-y': `${y}px`,
                                                '--tw-scale': scale,
                                                '--tw-rotate': `${rotate}deg`,
                                                animation: `pkmn-particle 0.8s cubic-bezier(0.165, 0.84, 0.44, 1) forwards`,
                                                animationDelay: `${delay}s`,
                                            } as React.CSSProperties & Record<string, any>
                                        }
                                    />
                                );
                            })}
                        </div>
                    )}

                    {/* Flash Effect */}
                    <div
                        className={`pointer-events-none absolute inset-0 z-[1000] bg-white transition-opacity duration-100 ${showFlash ? 'opacity-100' : 'opacity-0'}`}
                    />
                </div>
            )}
        </TransitionContext.Provider>
    );
}
