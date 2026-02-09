import MediaPlayer from '@/components/MediaPlayer';
import PriceDisparityChart from '@/components/PriceDisparityChart';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import GameHeroBackground from '@/components/video-games/GameHeroBackground';
import GameSidebar from '@/components/video-games/GameSidebar';
import AppLayout from '@/layouts/app-layout';
import {
    GameModel,
    GameRatings,
    GameShowMedia,
    GameShowPrice,
    GameStatistics,
} from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronUp,
    Eye,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

export default function Show({
    game,
    prices,
    media,
    statistics,
    ratings,
}: {
    game: GameModel;
    prices: GameShowPrice[];
    media: GameShowMedia;
    statistics: GameStatistics;
    ratings: GameRatings;
}) {
    const { auth } = usePage<{ auth: { user: any } }>().props;
    const [showAllPrices, setShowAllPrices] = useState(false);
    const [alertOpen, setAlertOpen] = useState(false);
    const [alertSaved, setAlertSaved] = useState(false);
    const [selectedRegion, setSelectedRegion] = useState('');
    const [selectedCurrency, setSelectedCurrency] = useState('');
    const [storeQuery, setStoreQuery] = useState('');
    const [selectedImageIndex, setSelectedImageIndex] = useState<number | null>(
        null,
    );
    const [currentBgIndex, setCurrentBgIndex] = useState(0);
    
    const [liked, setLiked] = useState(game.isLiked || false);
    const [isLiking, setIsLiking] = useState(false);

    // Helper to format currency
    const formatPrice = (amount: number, currency: string) => {
        return new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency: currency,
        }).format(amount);
    };

    // Toggle like handler
    const toggleLike = () => {
        if (!auth?.user || isLiking) return;

        setIsLiking(true);
        const previousLiked = liked;

        // Optimistic update
        setLiked(!liked);

        router.post(
            `/games/${game.id}/like`,
            {},
            {
                preserveScroll: true,
                onError: () => {
                    // Revert on error
                    setLiked(previousLiked);
                },
                onFinish: () => {
                    setIsLiking(false);
                },
            },
        );
    };

    // Collect all available background candidates (High-res preferred)
    const backgrounds = [
        media.cover,
        media.hero,
        media.background,
        ...(media.screenshots || []),
        ...(media.artworks || []),
    ]
        .filter((url): url is string => !!url && typeof url === 'string')
        .filter((url) => url.includes('t_1080p') || url.includes('t_original'));

    const uniqueBackgrounds = Array.from(new Set(backgrounds));

    // Cycle backgrounds every 8 seconds if we have more than one
    useEffect(() => {
        if (uniqueBackgrounds.length <= 1) return;

        const interval = setInterval(() => {
            setCurrentBgIndex((prev) => (prev + 1) % uniqueBackgrounds.length);
        }, 8000);

        return () => clearInterval(interval);
    }, [uniqueBackgrounds.length]);

    // Trigger entrance animations
    useEffect(() => {
        
        
    }, []);

    // Handle keyboard navigation for lightbox
    useEffect(() => {
        if (selectedImageIndex === null) return;

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setSelectedImageIndex(null);
            } else if (e.key === 'ArrowLeft' && selectedImageIndex > 0) {
                setSelectedImageIndex(selectedImageIndex - 1);
            } else if (
                e.key === 'ArrowRight' &&
                selectedImageIndex < allMediaItems.length - 1
            ) {
                setSelectedImageIndex(selectedImageIndex + 1);
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [selectedImageIndex]);

    const vtName = `game-cover-${game.id}`;

    const theme = game.theme || {
        primary: '#3b82f6',
        accent: '#60a5fa',
        background: '#030712',
        surface: '#111827',
    };

    const themeStyles = {
        '--game-primary': theme.primary,
        '--game-accent': theme.accent,
        '--game-background': theme.background,
        '--game-surface': theme.surface,
    } as React.CSSProperties;

    const filteredPrices = prices.filter((price) => {
        if (selectedRegion && price.country_code !== selectedRegion) return false;
        if (selectedCurrency && price.currency !== selectedCurrency) return false;
        if (storeQuery && !price.retailer.toLowerCase().includes(storeQuery.toLowerCase())) return false;
        return true;
    });

    // Determine how many prices to show initially
    const visiblePrices = showAllPrices ? filteredPrices : filteredPrices.slice(0, 6);

    const bestPriceSource = filteredPrices.length ? filteredPrices : prices;
    const bestPrice = bestPriceSource.reduce((best, price) => {
        if (!best) return price;
        return price.amount < best.amount ? price : best;
    }, undefined as typeof prices[number] | undefined);

    const bestPriceLabel = bestPrice
        ? `${formatPrice(bestPrice.amount, bestPrice.currency)} · ${bestPrice.retailer}`
        : 'No price data yet';

    const currencies = Array.from(new Set(prices.map((p) => p.currency))).filter(Boolean);
    const regions = Array.from(new Set(prices.map((p) => p.country_code))).filter(Boolean);
    const retailers = Array.from(new Set(prices.map((p) => p.retailer))).filter(Boolean);

    // All media items for lightbox
    const allMediaItems = [
        ...(media.screenshots || []),
        ...(media.artworks || []),
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Library', href: '/games' },
                { title: game.name, href: `/games/${game.id}` },
            ]}
        >
            <Head title={game.name} />

            <div
                className="relative min-h-screen text-white selection:bg-[var(--game-primary)] selection:text-white"
                style={{
                    ...themeStyles,
                    backgroundColor: 'var(--game-background)',
                }}
            >
                <GameHeroBackground backgrounds={uniqueBackgrounds} currentBgIndex={currentBgIndex} />

                <div
                    className={`relative z-10 px-4 py-12 transition-all duration-1000 sm:px-6 lg:px-8 ${
                        true
                            ? 'translate-y-0 opacity-100'
                            : 'translate-y-8 opacity-0'
                    }`}
                >
                    <div className="mx-auto max-w-7xl">
                        <div className="grid grid-cols-1 gap-12 lg:grid-cols-12">
                            {/* Left Column: Poster & Key Info */}
                            <div
                                className={`transition-all delay-150 duration-700 lg:col-span-4 xl:col-span-3 ${
                                    true
                                        ? 'translate-x-0 opacity-100'
                                        : '-translate-x-8 opacity-0'
                                }`}
                            >
                                <GameSidebar
                                    game={game}
                                    media={media}
                                    ratings={ratings}
                                    statistics={statistics}
                                    vtName={vtName}
                                    authUser={auth?.user}
                                    liked={liked}
                                    isLiking={isLiking}
                                    onToggleLike={toggleLike}
                                />
                            </div>

                            {/* Right Column: Content */}
                            <div
                                className={`transition-all delay-300 duration-700 lg:col-span-8 xl:col-span-9 ${
                                    true
                                        ? 'translate-x-0 opacity-100'
                                        : 'translate-x-8 opacity-0'
                                }`}
                            >
                                {/* Header Section */}
                                <div className="mb-10">
                                    {media.logo ? (
                                        <img
                                            src={media.logo}
                                            alt={game.name}
                                            className="mb-6 max-h-32 w-auto object-contain transition-transform duration-500 hover:scale-105 lg:max-h-40"
                                        />
                                    ) : (
                                        <h1 className="mb-4 text-4xl font-black tracking-tight text-white lg:text-6xl">
                                            {game.name}
                                        </h1>
                                    )}

                                    {game.summary && (
                                        <div className="mb-4">
                                            <h2 className="mb-2 text-sm font-semibold tracking-wide text-[var(--game-accent)] uppercase">
                                                Summary
                                            </h2>
                                            <p className="max-w-3xl text-lg leading-relaxed text-gray-300">
                                                {typeof game.summary ===
                                                'string'
                                                    ? game.summary
                                                    : 'No summary available.'}
                                            </p>
                                        </div>
                                    )}

                                    {game.storyline && (
                                        <div className="mt-6">
                                            <h2 className="mb-2 text-sm font-semibold tracking-wide text-[var(--game-accent)] uppercase">
                                                Storyline
                                            </h2>
                                            <p className="max-w-3xl text-base leading-relaxed text-gray-400">
                                                {game.storyline}
                                            </p>
                                        </div>
                                    )}
                                </div>


                                <div className="mb-10 grid gap-4 md:grid-cols-3">
                                    <div className="rounded-xl border border-[var(--game-primary)]/20 bg-[var(--game-surface)]/80 p-5 shadow-lg">
                                        <div className="text-xs font-semibold uppercase tracking-widest text-[var(--game-accent)]/80">Best Price</div>
                                        <div className="mt-2 text-2xl font-black text-white">{bestPriceLabel}</div>
                                        <div className="mt-1 text-xs text-gray-400">Across {statistics.unique_countries} markets</div>
                                    </div>
                                    <div className="rounded-xl border border-[var(--game-primary)]/20 bg-[var(--game-surface)]/80 p-5 shadow-lg">
                                        <div className="text-xs font-semibold uppercase tracking-widest text-[var(--game-accent)]/80">Coverage</div>
                                        <div className="mt-2 text-2xl font-black text-white">{statistics.total_prices}</div>
                                        <div className="mt-1 text-xs text-gray-400">Total price points</div>
                                    </div>
                                    <div className="rounded-xl border border-[var(--game-primary)]/20 bg-[var(--game-surface)]/80 p-5 shadow-lg">
                                        <div className="text-xs font-semibold uppercase tracking-widest text-[var(--game-accent)]/80">Track Price</div>
                                        <div className="mt-2">
                                            {auth?.user ? (
                                                <a href="#" onClick={(e) => { e.preventDefault(); setAlertOpen(true); setAlertSaved(false); }} className="inline-flex items-center rounded-full bg-[var(--game-primary)] px-4 py-2 text-xs font-black uppercase tracking-widest text-white transition hover:opacity-90">Create Alert</a>
                                            ) : (
                                                <a href="/register" className="inline-flex items-center rounded-full bg-white/10 px-4 py-2 text-xs font-black uppercase tracking-widest text-white transition hover:bg-white/20">Sign in to Track</a>
                                            )}
                                        </div>
                                        <div className="mt-1 text-xs text-gray-400">Email alerts when prices drop</div>
                                    </div>
                                </div>

                                <Sheet open={alertOpen} onOpenChange={setAlertOpen}>
                                    <SheetContent side="right" className="w-full max-w-md bg-[#0b0f1a] text-white">
                                        <SheetHeader>
                                            <SheetTitle>Price Alert</SheetTitle>
                                            <SheetDescription className="text-white/60">
                                                Get notified when the price drops below your target.
                                            </SheetDescription>
                                        </SheetHeader>

                                        <form
                                            className="mt-6 space-y-4"
                                            method="post"
                                            action="/alerts"
                                        >
                                            <input type="hidden" name="_token" value={(document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content || ''} />
                                            <input type="hidden" name="video_game_id" value={game.id} />

                                            <div>
                                                <label className="text-xs font-semibold uppercase tracking-widest text-white/60">Target Price</label>
                                                <input name="target_price" type="number" step="0.01" min="0" className="mt-2 w-full rounded-lg border border-white/10 bg-black/40 px-3 py-2 text-sm" required />
                                            </div>

                                            <div>
                                                <label className="text-xs font-semibold uppercase tracking-widest text-white/60">Currency</label>
                                                <select name="currency" className="mt-2 w-full rounded-lg border border-white/10 bg-black/40 px-3 py-2 text-sm" defaultValue={currencies[0] || 'USD'}>
                                                    {(currencies.length ? currencies : ['USD']).map((cur) => (
                                                        <option key={cur} value={cur}>{cur}</option>
                                                    ))}
                                                </select>
                                            </div>

                                            <div>
                                                <label className="text-xs font-semibold uppercase tracking-widest text-white/60">Region (optional)</label>
                                                <select name="region_code" className="mt-2 w-full rounded-lg border border-white/10 bg-black/40 px-3 py-2 text-sm" defaultValue="">
                                                    <option value="">Any</option>
                                                    {regions.map((region) => (
                                                        <option key={region} value={region}>{region}</option>
                                                    ))}
                                                </select>
                                            </div>

                                            {!auth?.user && (
                                                <div>
                                                    <label className="text-xs font-semibold uppercase tracking-widest text-white/60">Email</label>
                                                    <input name="email" type="email" className="mt-2 w-full rounded-lg border border-white/10 bg-black/40 px-3 py-2 text-sm" required />
                                                </div>
                                            )}

                                            <button type="submit" className="w-full rounded-full bg-[var(--game-primary)] px-4 py-3 text-xs font-black uppercase tracking-widest text-white">
                                                Save Alert
                                            </button>

                                            {alertSaved && (
                                                <div className="text-center text-xs text-emerald-400">Alert saved.</div>
                                            )}
                                        </form>
                                    </SheetContent>
                                </Sheet>

                                {/* Price Matrix */}
                                <div className="mb-12">
                                    <div className="mb-6 flex items-center justify-between">
                                        <h2 className="text-2xl font-bold text-white">
                                            Global Prices
                                        </h2>
                                        <div className="flex items-center gap-3">
                                            <span className="rounded-full border border-[var(--game-primary)]/20 bg-[var(--game-primary)]/10 px-3 py-1 text-xs font-medium text-[var(--game-accent)]">
                                                {statistics.unique_countries}{' '}
                                                Countries
                                            </span>
                                            <span className="rounded-full border border-[var(--game-primary)]/20 bg-[var(--game-primary)]/10 px-3 py-1 text-xs font-medium text-[var(--game-accent)]">
                                                {filteredPrices.length} Prices
                                            </span>
                                        </div>
                                    </div>

                                    <div className="overflow-hidden rounded-xl border border-white/5 bg-[var(--game-surface)]/90 shadow-xl">
                                        <div
                                            className={`grid grid-cols-1 divide-y divide-white/5 transition-all duration-500 sm:grid-cols-2 lg:grid-cols-3 lg:divide-x lg:divide-y-0 ${
                                                showAllPrices
                                                    ? 'max-h-[2000px]'
                                                    : 'max-h-[600px]'
                                            }`}
                                        >

                                            {filteredPrices.length === 0 && (
                                                <div className="p-6 text-center text-sm text-gray-400">
                                                    No prices available yet for this title.
                                                </div>
                                            )}

                                            {visiblePrices.map(
                                                (price, index) => (
                                                    <a
                                                        key={price.id}
                                                        href={price.url || '#'}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="group flex items-center justify-between p-4 transition-all hover:bg-white/5"
                                                        style={{
                                                            animation:
                                                                showAllPrices
                                                                    ? `fadeInUp 0.3s ease-out ${index * 0.03}s both`
                                                                    : 'none',
                                                        }}
                                                    >

                                                        <div className="flex items-center gap-3">
                                                            <div className="flex h-8 w-8 items-center justify-center rounded bg-gray-800 text-xs font-bold text-gray-400 transition-transform group-hover:scale-110">
                                                                {
                                                                    price.country_code
                                                                }
                                                            </div>
                                                            <div>
                                                                <div className="text-sm font-medium text-gray-200 group-hover:text-white">
                                                                    {
                                                                        price.retailer
                                                                    }
                                                                </div>
                                                                <div className="text-xs text-gray-500">
                                                                    {
                                                                        price.currency
                                                                    }
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div className="text-right">
                                                            <div className="font-mono font-bold text-green-400">
                                                                {formatPrice(
                                                                    price.amount,
                                                                    price.currency,
                                                                )}
                                                            </div>
                                                            {price.discount_percent >
                                                                0 && (
                                                                <div className="text-xs text-red-400">
                                                                    -
                                                                    {
                                                                        price.discount_percent
                                                                    }
                                                                    %
                                                                </div>
                                                            )}
                                                            {price.btc_amount && (
                                                                <div className="text-xs text-gray-500">
                                                                    {price.btc_amount.toFixed(
                                                                        6,
                                                                    )}{' '}
                                                                    BTC
                                                                </div>
                                                            )}
                                                        </div>
                                                    </a>
                                                ),
                                            )}
                                        </div>

                                        {filteredPrices.length > 6 && (
                                            <div className="border-t border-white/5 bg-white/5 p-3 text-center">
                                                <button
                                                    onClick={() =>
                                                        setShowAllPrices(
                                                            !showAllPrices,
                                                        )
                                                    }
                                                    className="inline-flex items-center gap-2 text-sm font-medium text-[var(--game-accent)] transition-all hover:scale-105 hover:text-[var(--game-primary)]"
                                                >

                                                    {showAllPrices ? (
                                                        <>
                                                            <ChevronUp className="h-4 w-4 transition-transform" />
                                                            Show less
                                                        </>
                                                    ) : (
                                                        <>
                                                            <ChevronDown className="h-4 w-4 transition-transform" />
                                                            View all{' '}
                                                            {filteredPrices.length}{' '}
                                                            prices
                                                        </>
                                                    )}
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {/* Price Disparity Chart */}
                                <div className="mb-12">
                                    <h2 className="mb-6 text-2xl font-bold text-white">
                                        Price Disparity Analysis
                                    </h2>
                                    <div className="rounded-xl border border-white/10 bg-[var(--game-background)]/90 p-6 shadow-2xl">
                                        <div className="mb-8 rounded-2xl border border-white/10 bg-black/40 p-6">
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <div>
                                                    <div className="text-xs font-semibold uppercase tracking-[0.2em] text-white/40">Price History</div>
                                                    <div className="mt-2 text-lg font-bold text-white">Tracking begins now</div>
                                                </div>
                                                <div className="rounded-full border border-emerald-400/40 bg-emerald-400/10 px-4 py-2 text-xs font-semibold text-emerald-200">
                                                    Current low: {bestPrice ? formatPrice(bestPrice.amount, bestPrice.currency) : '—'}
                                                </div>
                                            </div>
                                            <div className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
                                                <div className="rounded-xl border border-white/10 bg-black/30 p-4">
                                                    <div className="text-xs uppercase tracking-[0.2em] text-white/40">Historical low</div>
                                                    <div className="mt-2 text-xl font-bold text-white">Coming soon</div>
                                                </div>
                                                <div className="rounded-xl border border-white/10 bg-black/30 p-4">
                                                    <div className="text-xs uppercase tracking-[0.2em] text-white/40">Average price</div>
                                                    <div className="mt-2 text-xl font-bold text-white">Coming soon</div>
                                                </div>
                                                <div className="rounded-xl border border-white/10 bg-black/30 p-4">
                                                    <div className="text-xs uppercase tracking-[0.2em] text-white/40">Last drop</div>
                                                    <div className="mt-2 text-xl font-bold text-white">Tracking</div>
                                                </div>
                                            </div>
                                            <div className="mt-6 h-24 rounded-xl border border-dashed border-white/10 bg-gradient-to-br from-white/5 to-transparent" />
                                            <div className="mt-3 text-xs text-white/40">
                                                Historical price tracking will appear after the first few store updates.
                                            </div>
                                        </div>

                                        <PriceDisparityChart prices={prices} />
                                    </div>
                                </div>

                                {/* Videos Section */}
                                {media.trailers &&
                                    media.trailers.length > 0 && (
                                        <div className="mb-12">
                                            <div className="mb-6 flex items-center justify-between">
                                                <h2 className="text-2xl font-bold text-white">
                                                    Videos & Trailers
                                                </h2>
                                                <span className="rounded-full border border-[var(--game-primary)]/20 bg-[var(--game-primary)]/10 px-3 py-1 text-xs font-medium text-[var(--game-accent)]">
                                                    {media.trailers.length}{' '}
                                                    Videos
                                                </span>
                                            </div>

                                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                                {media.trailers.map(
                                                    (trailer, index) => (
                                                        <div
                                                            key={index}
                                                            className="overflow-hidden rounded-xl border border-white/10 bg-gray-900/50 transition-all hover:border-white/30 hover:shadow-[var(--game-primary)]/20 hover:shadow-lg"
                                                            style={{
                                                                animation: `fadeInUp 0.5s ease-out ${index * 0.1}s both`,
                                                            }}
                                                        >

                                                            <MediaPlayer
                                                                url={
                                                                    trailer.url
                                                                }
                                                                video_id={
                                                                    trailer.video_id
                                                                }
                                                                thumbnail={
                                                                    media.background ??
                                                                    media.cover ??
                                                                    undefined
                                                                }
                                                                title={
                                                                    trailer.name
                                                                }
                                                                className="aspect-video w-full"
                                                            />
                                                            <div className="p-3">
                                                                <h3 className="text-sm font-medium text-white">
                                                                    {
                                                                        trailer.name
                                                                    }
                                                                </h3>
                                                            </div>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        </div>
                                    )}

                                {/* Screenshots Gallery */}
                                {allMediaItems.length > 0 && (
                                    <div className="mb-12">
                                        <div className="mb-6 flex items-center justify-between">
                                            <h2 className="text-2xl font-bold text-white">
                                                Screenshots & Artwork
                                            </h2>
                                            <span className="rounded-full border border-[var(--game-primary)]/20 bg-[var(--game-primary)]/10 px-3 py-1 text-xs font-medium text-[var(--game-accent)]">
                                                {allMediaItems.length} Images
                                            </span>
                                        </div>

                                        <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
                                            {allMediaItems.map((url, index) => (
                                                <button
                                                    key={index}
                                                    onClick={() =>
                                                        setSelectedImageIndex(
                                                            index,
                                                        )
                                                    }
                                                    className="group relative aspect-video overflow-hidden rounded-lg border border-white/10 bg-gray-800 transition-all hover:scale-[1.02] hover:border-white/30 hover:ring-2 hover:ring-[var(--game-primary)]/50"
                                                    style={{
                                                        animation: `fadeInScale 0.4s ease-out ${index * 0.05}s both`,
                                                    }}
                                                >

                                                    <img
                                                        src={url}
                                                        alt={`Screenshot ${index + 1}`}
                                                        className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-110"
                                                        loading="lazy"
                                                    />
                                                    <div className="absolute inset-0 flex items-center justify-center bg-black/0 opacity-0 transition-all duration-300 group-hover:bg-black/50 group-hover:opacity-100">
                                                        <Eye className="h-8 w-8 text-white" />
                                                    </div>
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Image Lightbox */}
                {selectedImageIndex !== null && (
                    <div
                        className="animate-fade-in fixed inset-0 z-50 flex items-center justify-center bg-black/95 p-4 backdrop-blur-sm"
                        onClick={() => setSelectedImageIndex(null)}
                    >
                        <button
                            className="absolute top-4 right-4 rounded-full bg-white/10 p-2 text-white transition-all hover:rotate-90 hover:bg-white/20"
                            onClick={() => setSelectedImageIndex(null)}
                        >
                            <X className="h-6 w-6" />
                        </button>

                        {selectedImageIndex > 0 && (
                            <button
                                className="absolute top-1/2 left-4 -translate-y-1/2 rounded-full bg-white/10 p-3 text-white transition-all hover:scale-110 hover:bg-white/20"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    setSelectedImageIndex(
                                        selectedImageIndex - 1,
                                    );
                                }}
                            >
                                <svg
                                    className="h-8 w-8"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth={2}
                                        d="M15 19l-7-7 7-7"
                                    />
                                </svg>
                            </button>
                        )}

                        <img
                            src={allMediaItems[selectedImageIndex]}
                            alt={`Screenshot ${selectedImageIndex + 1}`}
                            className="animate-zoom-in max-h-[90vh] max-w-[90vw] rounded-lg object-contain shadow-2xl"
                            onClick={(e) => e.stopPropagation()}
                        />

                        {selectedImageIndex < allMediaItems.length - 1 && (
                            <button
                                className="absolute top-1/2 right-4 -translate-y-1/2 rounded-full bg-white/10 p-3 text-white transition-all hover:scale-110 hover:bg-white/20"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    setSelectedImageIndex(
                                        selectedImageIndex + 1,
                                    );
                                }}
                            >
                                <svg
                                    className="h-8 w-8"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth={2}
                                        d="M9 5l7 7-7 7"
                                    />
                                </svg>
                            </button>
                        )}

                        <div className="absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-black/70 px-4 py-2 text-sm text-white backdrop-blur-sm">
                            {selectedImageIndex + 1} / {allMediaItems.length}
                        </div>
                    </div>
                )}
            </div>

            {/* Custom Keyframe Animations */}
            <style>{`
                @keyframes fadeInUp {
                    from {
                        opacity: 0;
                        transform: translateY(20px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }

                @keyframes fadeInScale {
                    from {
                        opacity: 0;
                        transform: scale(0.9);
                    }
                    to {
                        opacity: 1;
                        transform: scale(1);
                    }
                }

                @keyframes fadeIn {
                    from {
                        opacity: 0;
                    }
                    to {
                        opacity: 1;
                    }
                }

                @keyframes zoomIn {
                    from {
                        opacity: 0;
                        transform: scale(0.8);
                    }
                    to {
                        opacity: 1;
                        transform: scale(1);
                    }
                }

                .animate-fade-in {
                    animation: fadeIn 0.3s ease-out;
                }

                .animate-fade-in-up {
                    animation: fadeInUp 0.5s ease-out;
                }

                .animate-zoom-in {
                    animation: zoomIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
                }
            `}</style>
        </AppLayout>
    );
}
