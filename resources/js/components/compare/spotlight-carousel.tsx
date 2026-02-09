import { AppleTvCard } from '@/components/apple-tv-card';
import { useGameCard } from '@/components/game-detail-modal';
import BadgePill from '@/components/landing/BadgePill';
import { type GameMedia, type GameTheme } from '@/types';
import { motion, AnimatePresence } from 'framer-motion';
import { ChevronLeft, ChevronRight, Play, Pause, Volume2, VolumeX, Sparkles } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

interface SpotlightScore {
    total: number;
    grade: string;
    verdict: string;
    breakdown: Array<{
        label: string;
        score: number;
        summary: string;
        weight_percentage?: number;
    }>;
}

interface SpotlightGalleryItem {
    id: string | number;
    type: 'image' | 'video';
    url: string;
    thumbnail?: string | null;
    title?: string | null;
    source?: string | null;
    caption?: string;
    video_type?: string;
    duration?: number | null;
}

export interface SpotlightProduct {
    id: number;
    name: string;
    slug: string;
    image: string;
    platform_labels: Array<{ name: string; logo: string | null }>;
    region_codes: string[];
    currencies: string[];
    retailer_names: string[];
    spotlight_score: SpotlightScore;
    spotlight_gallery: SpotlightGalleryItem[];
    trailer_url?: string | null;
    platform?: string;
    release_date?: string;
    background?: string;
    media?: GameMedia;
    theme?: GameTheme | null;
    overview?: string;
    attributes?: {
        summary?: string;
        synopsis?: string;
        storyline?: string;
    };
}

interface SpotlightCarouselProps {
    spotlight: SpotlightProduct[];
    hero?: SpotlightProduct;
}

export function SpotlightCarousel({
    spotlight = [],
    hero,
}: SpotlightCarouselProps) {
    const { openGameCard, phase } = useGameCard();
    const isRunning = phase !== 'idle';
    const [gameIndex, setGameIndex] = useState(0);
    const [mediaIndex, setMediaIndex] = useState(0);
    const [isPaused, setIsPaused] = useState(false);
    const [isMuted, setIsMuted] = useState(true);
    const [isImageLoading, setIsImageLoading] = useState(true);
    const autoplayRef = useRef<NodeJS.Timeout | null>(null);

    const effectiveList = useMemo(() => {
        const list = Array.isArray(spotlight) 
            ? spotlight 
            : (spotlight ? Object.values(spotlight) : []) as SpotlightProduct[];
            
        if (list.length === 0) return hero ? [hero] : [];
        
        return hero
            ? [hero, ...list.filter((s) => s.id !== hero.id)]
            : list;
    }, [spotlight, hero]);

    const currentGame = useMemo(
        () => effectiveList[gameIndex] || ({} as SpotlightProduct),
        [effectiveList, gameIndex],
    );

    const currentGallery = useMemo(() => {
        if (!currentGame || !currentGame.id) return [];

        if (!currentGame.spotlight_gallery && currentGame.media) {
            const media = currentGame.media;
            const gallery: SpotlightGalleryItem[] = [];

            if (media.trailers && Array.isArray(media.trailers)) {
                media.trailers.forEach((t) => {
                    if (t && t.video_id) {
                        gallery.push({
                            id: `trailer-${t.video_id}`,
                            type: 'video',
                            url: t.video_id,
                            title: t.name,
                            thumbnail: t.thumbnail,
                        });
                    }
                });
            }

            if (media.screenshots && Array.isArray(media.screenshots)) {
                media.screenshots.forEach((s, idx) => {
                    if (s && typeof s.url === 'string') {
                        gallery.push({
                            id: `screen-${idx}`,
                            type: 'image',
                            url: s.url.replace('t_thumb', 't_1080p'),
                        });
                    }
                });
            }

            if (gallery.length === 0) {
                gallery.push({
                    id: 'cover',
                    type: 'image',
                    url: media.cover_url || '/placeholder.jpg',
                });
            }

            return gallery;
        }

        return currentGame.spotlight_gallery || [];
    }, [currentGame]);

    const activeMedia = currentGallery[mediaIndex] || currentGallery[0];

    const backgroundImage = useMemo(() => {
        if (!currentGame || !currentGame.id) return '/placeholder.jpg';
        if (activeMedia?.type === 'image') return activeMedia.url;
        const firstImage = currentGallery.find(item => item.type === 'image');
        return firstImage?.url || currentGame.background || '/placeholder.jpg';
    }, [activeMedia, currentGallery, currentGame]);

    const nextMedia = (e?: React.MouseEvent) => {
        if (e) e.stopPropagation();
        setMediaIndex((prev) => (prev + 1) % (currentGallery.length || 1));
    };

    const prevMedia = (e?: React.MouseEvent) => {
        if (e) e.stopPropagation();
        setMediaIndex((prev) => (prev - 1 + (currentGallery.length || 1)) % (currentGallery.length || 1));
    };

    useEffect(() => {
        if (!isPaused && activeMedia) {
            autoplayRef.current = setInterval(() => {
                nextMedia();
            }, 10000);
        }
        return () => {
            if (autoplayRef.current) clearInterval(autoplayRef.current);
        };
    }, [isPaused, activeMedia]);

    const goToGame = (index: number) => {
        setGameIndex(index);
        setMediaIndex(0);
        setIsImageLoading(true);
        setIsPaused(false);
    };

    const gameOverview = currentGame.overview || 'Premium gameplay discovery and price comparison engine.';

    return (
        <section className=\"relative isolate min-h-[90vh] flex items-center justify-center w-full overflow-hidden pt-24 pb-16\">
            <div className=\"absolute inset-0 -z-10\">
                <div className=\"absolute inset-0 bg-[#020205]\" />
                <div className=\"absolute inset-0 bg-gradient-to-b from-black via-transparent to-[#020205]\" />
                <div className=\"h-full w-full opacity-40\">
                    <AnimatePresence mode=\"wait\">
                        <motion.img
                            key={backgroundImage}
                            src={backgroundImage}
                            alt=\"\"
                            className={`h-full w-full object-cover transition-opacity duration-1000 ${isImageLoading ? 'opacity-0' : 'opacity-100'}`}
                            initial={{ opacity: 0 }}
                            animate={{ opacity: 1 }}
                            exit={{ opacity: 0 }}
                            onLoad={() => setIsImageLoading(false)}
                        />
                    </AnimatePresence>
                </div>
                <div className=\"absolute top-0 left-1/4 h-[500px] w-[500px] rounded-full bg-blue-600/10 blur-[120px]\" />
                <div className=\"absolute bottom-0 right-1/4 h-[500px] w-[500px] rounded-full bg-indigo-600/10 blur-[120px]\" />
            </div>

            <div className=\"mx-auto w-full max-w-[115rem] px-6 lg:px-12\">
                <div className=\"flex flex-col items-center\">
                    <div className=\"grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-16 w-full items-stretch\">
                        
                        {/* LEFT COLUMN: TITLE & CONSOLES */}
                        <div className=\"lg:col-span-3 flex flex-col justify-center space-y-6 text-left\">
                            <div className=\"space-y-5\">
                                <h1 className=\"text-3xl sm:text-4xl lg:text-5xl font-black text-white tracking-tight leading-[1] uppercase\">
                                    {currentGame.name}
                                </h1>

                                <div className=\"flex flex-wrap gap-4 pt-2 items-center\">
                                    {currentGame.platform_labels?.map((p) => (
                                        p.logo ? (
                                            <img key={p.name} src={p.logo} alt={p.name} title={p.name} className=\"h-6 w-auto grayscale opacity-60 hover:grayscale-0 hover:opacity-100 transition-all\" />
                                        ) : (
                                            <span key={p.name} className=\"px-3 py-1 rounded-full border border-white/10 bg-white/5 text-[9px] font-black text-white/60 uppercase tracking-widest\">{p.name}</span>
                                        )
                                    ))}
                                </div>

                                <div className=\"flex gap-3\">
                                    <BadgePill label=\"Score\" value={currentGame.spotlight_score?.grade || 'A'} />
                                    <BadgePill label=\"Status\" value=\"Live\" tone=\"cool\" />
                                </div>

                                <div className=\"space-y-2\">
                                    <h3 className=\"text-[10px] font-black tracking-[0.5em] text-blue-500 uppercase\">Game Overview</h3>
                                    <p className=\"text-slate-400 text-sm leading-relaxed font-medium line-clamp-8 min-h-[120px]\">{gameOverview}</p>
                                </div>

                                <div className=\"flex items-center gap-4 pt-2\">
                                    <button onClick={() => goToGame((gameIndex - 1 + effectiveList.length) % effectiveList.length)} className=\"flex h-12 w-12 items-center justify-center rounded-full border border-white/10 bg-white/5 text-white hover:bg-blue-600\"><ChevronLeft className=\"h-6 w-6\" /></button>
                                    <div className=\"text-[10px] font-black text-white/40 uppercase\">Asset {gameIndex + 1} / {effectiveList.length}</div>
                                    <button onClick={() => goToGame((gameIndex + 1) % effectiveList.length)} className=\"flex h-12 w-12 items-center justify-center rounded-full border border-white/10 bg-white/5 text-white hover:bg-blue-600\"><ChevronRight className=\"h-6 w-6\" /></button>
                                </div>
                            </div>

                            <div className=\"flex flex-col sm:flex-row gap-4 pt-4\">
                                <button onClick={() => openGameCard({ id: currentGame.id, name: currentGame.name, coverUrl: currentGame.image, rating: null })} className=\"rounded-full bg-blue-600 px-8 py-4 text-[10px] font-black text-white uppercase tracking-widest whitespace-nowrap\">Explore Deals</button>
                                <button onClick={() => openGameCard({ id: currentGame.id, name: currentGame.name, coverUrl: currentGame.image, rating: null })} className=\"rounded-full bg-white/5 border border-white/10 px-8 py-4 text-[10px] font-black text-white uppercase tracking-widest whitespace-nowrap\">Explore Prices</button>
                            </div>
                        </div>

                        {/* CENTER COLUMN: VIDEO FITTING */}
                        <div className=\"lg:col-span-6 relative w-full group px-4 lg:px-0\">
                            <AppleTvCard className=\"h-full min-h-[500px] w-full overflow-hidden rounded-[3rem] border border-white/10 bg-black\">
                                <div className=\"relative h-full w-full overflow-hidden bg-black\">
                                    <AnimatePresence mode=\"wait\">
                                        <motion.div key={`${currentGame.id}-${mediaIndex}`} initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} className=\"absolute inset-0 flex items-center justify-center\">
                                            {activeMedia?.type === 'video' ? (
                                                <div className=\"relative h-full w-full bg-black flex items-center justify-center p-4\">
                                                    <iframe src={`https://www.youtube.com/embed/${activeMedia.url}?autoplay=1&mute=${isMuted ? 1 : 0}&controls=0&loop=1&playlist=${activeMedia.url}&modestbranding=1&showinfo=0&rel=0&iv_load_policy=3&vq=hd1080&origin=${window.location.origin}`} className=\"aspect-video w-full h-auto max-h-full border-0 shadow-2xl rounded-2xl\" allow=\"autoplay; encrypted-media\" />
                                                </div>
                                            ) : (
                                                <img src={activeMedia?.url} alt=\"\" className=\"h-full w-full object-contain bg-black\" />
                                            )}
                                        </motion.div>
                                    </AnimatePresence>
                                    <div className=\"absolute inset-0 bg-gradient-to-t from-black/70 via-transparent to-black/40 pointer-events-none\" />
                                </div>
                            </AppleTvCard>
                        </div>

                        {/* RIGHT COLUMN: EXPERT RATINGS */}
                        <div className=\"lg:col-span-3 flex flex-col justify-center space-y-6 w-full h-full\">
                            <div className=\"flex flex-col p-8 rounded-[3rem] border border-white/10 bg-black/40 backdrop-blur-3xl shadow-2xl h-full justify-between py-10\">
                                <div className=\"space-y-6\">
                                    <div className=\"flex items-center justify-between\">
                                        <span className=\"text-[10px] font-black tracking-[0.4em] text-white/40 uppercase\">Expert Rating</span>
                                        <span className=\"rounded-lg bg-blue-500/20 px-3 py-1 text-xs font-black text-blue-400\">{currentGame.spotlight_score?.grade}</span>
                                    </div>
                                    <div className=\"flex items-baseline gap-2\">
                                        <span className=\"text-7xl font-black text-white tracking-tighter\">{currentGame.spotlight_score?.total || 0}</span>
                                        <span className=\"text-sm font-bold text-white/30\">/ 10.0</span>
                                    </div>
                                </div>

                                <div className=\"space-y-7\">
                                    {(currentGame.spotlight_score?.breakdown || []).slice(0, 3).map((item, idx) => (
                                        <div key={idx} className=\"space-y-2\">
                                            <div className=\"flex justify-between text-[10px] font-black text-white/60 uppercase\"><span>{item.label}</span><span>{item.score}%</span></div>
                                            <div className=\"h-2 w-full overflow-hidden rounded-full bg-white/5\">\n                                                <motion.div initial={{ width: 0 }} animate={{ width: `${item.score}%` }} transition={{ duration: 1.5 }} className=\"h-full bg-gradient-to-r from-blue-600 to-cyan-400\" />\n                                            </div>\n                                        </div>\n                                    ))}\n                                </div>\n                            </div>\n                        </div>\n\n                    </div>\n                </div>\n            </div>\n        </section>\n    );\n}\n