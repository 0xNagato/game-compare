import { AppleTvCard } from '@/components/apple-tv-card';
import BoxReveal from '@/components/landing/BoxReveal';
import BadgePill from '@/components/landing/BadgePill';
import NeonCta from '@/components/landing/NeonCta';
import { useTransitionNav } from '@/components/transition/TransitionProvider';
import { type Game, type PageProps, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { motion, AnimatePresence } from 'framer-motion';
import {
    ChevronLeft,
    ChevronRight,
    Play,
    Pause,
    Volume2,
    VolumeX,
    Sparkles,
} from 'lucide-react';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';

interface HeroStageProps {
    hero: Game | null;
    spotlightGames?: Game[];
}

export default function HeroStage({
    hero,
    spotlightGames = [],
}: HeroStageProps) {
    const { auth, landingStats } = usePage<PageProps<SharedData>>().props;
    const { navigateCardToDetail } = useTransitionNav();

    const games = useMemo<Game[]>(() => {
        const list = Array.isArray(spotlightGames)
            ? spotlightGames
            : (spotlightGames ? Object.values(spotlightGames) : []) as Game[];

        if (list.length > 0) return list;
        return hero ? [hero] : [];
    }, [hero, spotlightGames]);

    const [activeIndex, setActiveIndex] = useState(0);
    const activeGame = games[activeIndex] || games[0];

    const gameOverview = activeGame?.overview || 'Premium discovery and price comparison hub.';

    const heroTitle = activeGame?.canonical_name || activeGame?.name || 'Must Play Titles';
    const heroImage = activeGame?.media?.cover_url ?? activeGame?.media?.cover_url_thumb;
    const heroBackdrop = activeGame?.backdrop_url ?? activeGame?.media?.cover_url_high_res ?? heroImage;

    const mediaItems = useMemo(() => {
        const list: any[] = [];
        const media = activeGame?.media;
        
        if (media?.trailers && Array.isArray(media.trailers)) {
            media.trailers.forEach(t => {
                if (t && t.video_id) list.push({ type: 'video', id: t.video_id, url: t.url });
            });
        }
        if (media?.screenshots && Array.isArray(media.screenshots)) {
            media.screenshots.forEach(s => {
                if (s && typeof s.url === 'string') {
                    list.push({ type: 'image', url: s.url.replace('t_thumb', 't_1080p') });
                }
            });
        }
        return list.length > 0 ? list : [{ type: 'image', url: heroImage }];
    }, [activeGame, heroImage]);

    const [activeMediaIndex, setActiveMediaIndex] = useState(0);
    const activeMedia = mediaItems[activeMediaIndex] || mediaItems[0];
    
    const [isPaused, setIsPaused] = useState(false);
    const [isMuted, setIsMuted] = useState(true);
    const iframeRef = useRef<HTMLIFrameElement>(null);
    const leftColRef = useRef<HTMLDivElement>(null);
    const [matchHeight, setMatchHeight] = useState<number | null>(null);

    useLayoutEffect(() => {
        if (leftColRef.current) {
            const updateHeight = () => {
                if (leftColRef.current) {
                    setMatchHeight(leftColRef.current.offsetHeight);
                }
            };
            updateHeight();
            const observer = new ResizeObserver(updateHeight);
            observer.observe(leftColRef.current);
            return () => observer.disconnect();
        }
    }, [activeGame, activeIndex]);

    useEffect(() => {
        if (iframeRef.current?.contentWindow) {
            iframeRef.current.contentWindow.postMessage(
                JSON.stringify({ event: 'command', func: isMuted ? 'mute' : 'unMute', args: [] }),
                '*'
            );
            iframeRef.current.contentWindow.postMessage(
                JSON.stringify({ event: 'command', func: isPaused ? 'pauseVideo' : 'playVideo', args: [] }),
                '*'
            );
        }
    }, [isMuted, isPaused, activeMediaIndex]);

    const nextGame = useCallback(() => {
        setActiveIndex((current) => (current + 1) % (games.length || 1));
        setActiveMediaIndex(0);
        setIsPaused(false);
    }, [games.length]);

    const prevGame = useCallback(() => {
        setActiveIndex((current) => (current - 1 + (games.length || 1)) % (games.length || 1));
        setActiveMediaIndex(0);
        setIsPaused(false);
    }, [games.length]);

    const nextMedia = (e: React.MouseEvent) => {
        e.stopPropagation();
        setActiveMediaIndex((prev) => (prev + 1) % (mediaItems.length || 1));
    };

    const prevMedia = (e: React.MouseEvent) => {
        e.stopPropagation();
        setActiveMediaIndex((prev) => (prev - 1 + (mediaItems.length || 1)) % (mediaItems.length || 1));
    };

    const containerVariants = {
        hidden: { opacity: 0 },
        visible: {
            opacity: 1,
            transition: { staggerChildren: 0.1, delayChildren: 0.2 },
        },
    };

    const itemVariants = {
        hidden: { opacity: 0, y: 20 },
        visible: {
            opacity: 1,
            y: 0,
            transition: { type: 'spring' as const, stiffness: 60, damping: 15 },
        },
    };

    return (
        <section className=\"relative isolate min-h-[90vh] flex items-center justify-center overflow-hidden pt-24 pb-16\">
            <div className=\"absolute inset-0 -z-10\">
                <div className=\"absolute inset-0 bg-[#020205]\" />
                <div className=\"absolute inset-0 bg-gradient-to-b from-black via-transparent to-[#020205]\" />
                <AnimatePresence mode=\"wait\">
                    <motion.div
                        key={activeIndex}
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 0.4 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 1 }}
                        className=\"absolute inset-0\"
                    >
                        {heroBackdrop && (
                            <BoxReveal rows={6} cols={12} className=\"h-full w-full opacity-100\">
                                <img src={heroBackdrop} alt=\"\" className=\"h-full w-full object-cover\" />
                            </BoxReveal>
                        )}
                    </motion.div>
                </AnimatePresence>
                <div className=\"absolute top-0 left-1/4 h-[500px] w-[500px] rounded-full bg-blue-600/10 blur-[120px]\" />
                <div className=\"absolute bottom-0 right-1/4 h-[500px] w-[500px] rounded-full bg-indigo-600/10 blur-[120px]\" />
            </div>

            <div className=\"mx-auto w-full max-w-[115rem] px-6 lg:px-12\">
                <motion.div
                    variants={containerVariants}
                    initial=\"hidden\"
                    animate=\"visible\"
                    className=\"flex flex-col items-center\"
                >
                    <div className=\"grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 w-full items-stretch\">
                        
                        {/* LEFT COLUMN: TITLE & CONSOLES */}
                        <motion.div ref={leftColRef} variants={itemVariants} className=\"lg:col-span-3 flex flex-col justify-center space-y-6 text-left py-2\">
                            <div className=\"space-y-5\">
                                <h1 className=\"text-5xl font-black text-white sm:text-6xl lg:text-7xl tracking-tighter leading-[0.85] uppercase italic\">
                                    {heroTitle}
                                </h1>

                                {/* PLATFORM LOGOS - IMMEDIATELY AFTER TITLE */}
                                <div className=\"flex flex-wrap gap-4 pt-2 items-center\">
                                    {Array.isArray(activeGame?.platform_labels) && activeGame.platform_labels.map((p: any) => (
                                        p.logo ? (
                                            <img 
                                                key={p.name} 
                                                src={p.logo} 
                                                alt={p.name} 
                                                title={p.name}
                                                className=\"h-6 w-auto grayscale opacity-60 hover:grayscale-0 hover:opacity-100 transition-all cursor-help\"
                                            />
                                        ) : (
                                            <span key={p.name} className=\"px-3 py-1 rounded-full border border-white/10 bg-white/5 text-[9px] font-black text-white/60 uppercase tracking-widest\">
                                                {p.name}
                                            </span>
                                        )
                                    ))}
                                </div>

                                <div className=\"flex gap-3\">
                                    <BadgePill label=\"Rating\" value=\"Must Play\" />
                                    <BadgePill label=\"Status\" value=\"Live\" tone=\"cool\" />
                                </div>

                                <div className=\"space-y-2\">
                                    <h3 className=\"text-[10px] font-black tracking-[0.5em] text-blue-500 uppercase\">Game Overview</h3>
                                    <p className=\"text-slate-400 text-sm leading-relaxed font-medium line-clamp-6\">
                                        {gameOverview}
                                    </p>
                                </div>

                                <div className=\"flex items-center gap-4 pt-2\">
                                    <button 
                                        onClick={prevGame}
                                        className=\"flex h-12 w-12 items-center justify-center rounded-full border border-white/10 bg-white/5 text-white transition-all hover:bg-blue-600 hover:border-blue-500 group\"
                                    >
                                        <ChevronLeft className=\"h-6 w-6 transition-transform group-hover:-translate-x-0.5\" />
                                    </button>
                                    <div className=\"text-[10px] font-black text-white/40 tracking-widest uppercase\">
                                        Asset {activeIndex + 1} / {games.length}
                                    </div>
                                    <button 
                                        onClick={nextGame}
                                        className=\"flex h-12 w-12 items-center justify-center rounded-full border border-white/10 bg-white/5 text-white transition-all hover:bg-blue-600 hover:border-blue-500 group\"
                                    >
                                        <ChevronRight className=\"h-6 w-6 transition-transform group-hover:translate-x-0.5\" />
                                    </button>
                                </div>
                            </div>

                            <div className=\"flex flex-col sm:flex-row gap-4 pt-2\">
                                <button 
                                    onClick={() => navigateCardToDetail(`/dashboard/${activeGame?.id}`, 'pokemon', activeGame?.theme)}
                                    className=\"rounded-full bg-blue-600 px-8 py-4 text-[10px] font-black text-white shadow-xl shadow-blue-600/20 transition-all hover:bg-blue-500 hover:scale-105 active:scale-95 uppercase tracking-[0.2em] whitespace-nowrap\"
                                >
                                    Explore Deals
                                </button>
                                <button 
                                    onClick={() => navigateCardToDetail(`/dashboard/${activeGame?.id}`, 'pokemon', activeGame?.theme)}
                                    className=\"rounded-full bg-white/5 border border-white/10 px-8 py-4 text-[10px] font-black text-white transition-all hover:bg-white/10 hover:scale-105 active:scale-95 uppercase tracking-[0.2em] whitespace-nowrap\"
                                >
                                    Explore Prices
                                </button>
                            </div>
                        </motion.div>

                        {/* CENTER COLUMN: APPLE TV CARD - FIXED VIDEO FITTING */}
                        <motion.div 
                            variants={itemVariants} 
                            className=\"lg:col-span-6 relative w-full group px-4 lg:px-0 flex flex-col justify-center\"
                            style={{ height: matchHeight ? `${matchHeight}px` : 'auto' }}
                        >\n                            <AppleTvCard className=\"flex-1 w-full overflow-hidden rounded-[3rem] bg-black shadow-[0_0_100px_rgba(0,0,0,0.8)] transition-all duration-500\">\n                                <div className=\"absolute inset-0 z-0 bg-black overflow-hidden rounded-[3rem]\">\n                                    <AnimatePresence mode=\"wait\">\n                                        <motion.div \n                                            key={`${activeGame?.id}-${activeMediaIndex}`}\n                                            initial={{ opacity: 0 }}\n                                            animate={{ opacity: 1 }}\n                                            exit={{ opacity: 0 }}\n                                            transition={{ duration: 0.5 }}\n                                            className=\"absolute inset-0 flex items-center justify-center\"\n                                        >\n                                            {activeMedia?.type === 'video' ? (\n                                                <div className=\"relative h-full w-full bg-black flex items-center justify-center p-4\">\n                                                    <iframe\n                                                        ref={iframeRef}\n                                                        src={`https://www.youtube.com/embed/${activeMedia.id}?autoplay=1&mute=${isMuted ? 1 : 0}&controls=0&loop=1&playlist=${activeMedia.id}&modestbranding=1&showinfo=0&rel=0&iv_load_policy=3&fs=0&disablekb=1&enablejsapi=1&vq=hd1080&origin=${window.location.origin}`}\n                                                        className=\"aspect-video w-full h-auto max-h-full border-0 shadow-2xl rounded-2xl\"\n                                                        allow=\"autoplay; encrypted-media\"\n                                                    />\n                                                </div>\n                                            ) : (\n                                                <img \n                                                    src={activeMedia?.url} \n                                                    alt=\"\" \n                                                    className=\"h-full w-full object-contain bg-black\" \n                                                />\n                                            )}\n                                        </motion.div>\n                                    </AnimatePresence>\n\n                                    <div className=\"absolute inset-0 bg-gradient-to-t from-black/70 via-transparent to-black/40 pointer-events-none\" />\n                                    <div className=\"absolute inset-0 ring-1 ring-inset ring-white/10 pointer-events-none rounded-[3rem]\" />\n\n                                    {/* HUD CONTROLS */}\n                                    <div className=\"absolute bottom-10 left-10 right-10 z-30 flex items-center justify-between pointer-events-auto\">\n                                        <div className=\"flex items-center gap-4\">\n                                            <div className=\"flex rounded-full bg-black/50 border border-white/10 p-1 backdrop-blur-2xl shadow-2xl\">\n                                                <button onClick={prevMedia} className=\"p-3 text-white/60 hover:text-white transition-all hover:scale-110 active:scale-95\">\n                                                    <ChevronLeft className=\"h-5 w-5\" />\n                                                </button>\n                                                <div className=\"w-px h-5 bg-white/10 self-center mx-1\" />\n                                                <button onClick={nextMedia} className=\"p-3 text-white/60 hover:text-white transition-all hover:scale-110 active:scale-95\">\n                                                    <ChevronRight className=\"h-5 w-5\" />\n                                                </button>\n                                            </div>\n\n                                            <button \n                                                onClick={(e) => { e.stopPropagation(); setIsPaused(!isPaused); }}\n                                                className=\"flex h-12 w-12 items-center justify-center rounded-full border border-white/10 bg-black/50 text-white backdrop-blur-2xl shadow-2xl transition-all hover:scale-110 active:scale-95\"\n                                            >\n                                                {isPaused ? <Play className=\"h-5 w-5 fill-current\" /> : <Pause className=\"h-5 w-5 fill-current\" />}\n                                            </button>
                                            <button 
                                                onClick={() => navigateCardToDetail(`/dashboard/${activeGame?.id}`, 'pokemon', activeGame?.theme)}
                                                className="hidden md:inline-flex items-center gap-2 rounded-full border border-white/10 bg-black/50 px-5 py-3 text-[10px] font-black text-white uppercase tracking-[0.2em] backdrop-blur-2xl shadow-2xl transition-all hover:scale-105 active:scale-95"
                                            >
                                                Explore Prices
                                            </button>\n                                        </div>\n\n                                        <div className=\"flex items-center gap-4\">\n                                            <button \n                                                onClick={(e) => { e.stopPropagation(); setIsMuted(!isMuted); }}\n                                                className=\"flex h-12 w-12 items-center justify-center rounded-full border border-white/10 bg-black/50 text-white backdrop-blur-2xl shadow-2xl transition-all hover:scale-110 active:scale-95\"\n                                            >\n                                                {isMuted ? <VolumeX className=\"h-5 w-5\" /> : <Volume2 className=\"h-5 w-5\" />}\n                                            </button>\n                                        </div>\n                                    </div>\n\n                                    <div className=\"pointer-events-none relative z-20 h-full flex flex-col justify-between p-12\">\n                                        <div className=\"flex justify-between items-start\">\n                                            <div className=\"inline-flex items-center gap-2 px-5 py-2 rounded-full bg-blue-500/20 border border-blue-500/30 text-[10px] font-black tracking-[0.3em] text-blue-400 uppercase backdrop-blur-md shadow-2xl\">\n                                                <Sparkles className=\"h-3.5 w-3.5\" />\n                                                {activeMedia?.type === 'video' ? 'Live Cinema' : 'Concept Art'}\n                                            </div>\n                                            <div className=\"flex gap-2\">\n                                                {mediaItems.slice(0, 6).map((_, i) => (\n                                                    <div key={i} className={`h-1.5 w-8 rounded-full transition-all duration-500 ${i === activeMediaIndex ? 'bg-blue-500' : 'bg-white/20'}`} />\n                                                ))}\n                                            </div>\n                                        </div>\n\n                                        <div className=\"flex items-end justify-between\">\n                                            <div className=\"space-y-4 text-left\">\n                                                <h2 className=\"text-6xl font-black text-white uppercase drop-shadow-2xl tracking-tighter leading-none\">{heroTitle}</h2>\n                                                <div className=\"flex gap-4\">\n                                                    <div className=\"pointer-events-auto flex items-center gap-2 rounded-full border border-white/20 bg-black/40 px-8 py-4 text-[10px] font-black text-white backdrop-blur-xl uppercase tracking-widest shadow-2xl\">\n                                                        {activeMedia?.type === 'video' ? 'Now Playing' : 'Gallery View'}\n                                                    </div>\n                                                </div>\n                                            </div>\n                                        </div>\n                                    </div>\n                                </div>\n                            </AppleTvCard>\n                        </motion.div>\n\n                        {/* RIGHT COLUMN: EXPERT RATINGS */}\n                        <motion.div variants={itemVariants} className=\"hidden lg:flex lg:col-span-3 flex flex-col justify-center space-y-6 w-full h-full\" style={{ height: matchHeight ? `${matchHeight}px` : 'auto' }}>\n                            <div className=\"flex flex-col p-8 rounded-[3rem] border border-white/10 bg-black/40 backdrop-blur-3xl shadow-2xl h-full justify-between py-10\">\n                                <div className=\"space-y-6\">\n                                    <div className=\"flex items-center justify-between\">\n                                        <span className=\"text-[10px] font-black tracking-[0.4em] text-white/40 uppercase\">Expert Rating</span>\n                                        <span className=\"rounded-lg bg-blue-500/20 px-3 py-1 text-xs font-black text-blue-400\">A+ PREMIUM</span>\n                                    </div>\n                                    <div className=\"flex items-baseline gap-2\">\n                                        <span className=\"text-7xl font-black text-white tracking-tighter leading-none\">{((activeGame?.rating || 85) / 10).toFixed(1)}</span>\n                                        <span className=\"text-sm font-bold text-white/30\">/ 10.0</span>\n                                    </div>\n                                </div>\n\n                                <div className=\"space-y-7\">\n                                    {activeGame?.spotlight_score?.breakdown?.map((item: any, idx: number) => (\n                                        <div key={idx} className=\"space-y-2\">\n                                            <div className=\"flex justify-between text-[10px] font-black tracking-widest text-white/60 uppercase\">\n                                                <span>{item.label}</span>\n                                                <span>{item.score}%</span>\n                                            </div>\n                                            <div className=\"h-2 w-full overflow-hidden rounded-full bg-white/5\">\n                                                <motion.div \n                                                    initial={{ width: 0 }}\n                                                    animate={{ width: `${item.score}%` }}\n                                                    transition={{ duration: 1.5, ease: \"easeOut\" }}\n                                                    className=\"h-full bg-gradient-to-r from-blue-600 to-cyan-400 shadow-[0_0_15px_rgba(59,130,246,0.4)]\"\n                                                />\n                                            </div>\n                                        </div>\n                                    ))}\n                                </div>\n\n                                <div className=\"grid grid-cols-2 gap-4 pt-4 border-t border-white/5\">\n                                    <div className=\"flex flex-col gap-1\">\n                                        <span className=\"text-[9px] font-black text-white/30 uppercase tracking-widest\">Offers</span>\n                                        <span className=\"text-xl font-black text-white\">2.4K+</span>\n                                    </div>\n                                    <div className=\"flex flex-col gap-1\">\n                                        <span className=\"text-[9px] font-black text-white/30 uppercase tracking-widest\">Accuracy</span>\n                                        <span className=\"text-xl font-black text-cyan-400\">99.8%</span>\n                                    </div>\n                                </div>\n                            </div>\n                        </motion.div>\n\n                    </div>\n\n                    <motion.div variants={itemVariants} className=\"pt-12\">\n                        <NeonCta />\n                    </motion.div>\n                </motion.div>\n            </div>\n        </section>\n    );\n}\n