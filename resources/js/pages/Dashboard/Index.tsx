import { SpotlightCarousel } from '@/components/compare/spotlight-carousel';
import DashboardEmptyState from '@/components/dashboard/DashboardEmptyState';
import DashboardMetaCard from '@/components/dashboard/DashboardMetaCard';
import DashboardSection from '@/components/dashboard/DashboardSection';
import DashboardShell from '@/components/dashboard/DashboardShell';
import DashboardTopBar from '@/components/dashboard/DashboardTopBar';
import { GameCard } from '@/components/GameCard';
import Header from '@/components/Header';
import { SpatialCarouselContainer } from '@/components/SpatialCarouselContainer';
import { useUserPreferences } from '@/Utils/userPreferences';
import { Head, usePage } from '@inertiajs/react';
import { motion } from 'framer-motion';
import React, { useEffect, useState } from 'react';

interface Game {
    id: number;
    name: string;
    canonical_name: string;
    rating: number;
    release_date: string;
    media: {
        cover_url: string;
        cover_url_thumb: string;
        screenshots: Array<{ url: string; width: number; height: number }>;
        trailers: Array<{
            url?: string;
            thumbnail?: string;
            name?: string;
            video_id?: string;
        }>;
    };
}

interface CarouselRow {
    id: string;
    title: string;
    type: 'user_list' | 'recent' | 'genre' | 'top_rated' | 'new_releases';
    games: Game[];
    genre?: string;
    description: string;
}

interface Props {
    hero: any;
    spotlightGames: any[];
    carouselRows: CarouselRow[];
    searchResults: Game[];
    search: string;
    meta: {
        total_rows: number;
        query_time: number;
    };
}

export default function DashboardIndex({
    hero,
    spotlightGames,
    carouselRows,
    searchResults,
    search,
    meta,
}: Props) {
    const { props } = usePage();
    const isAuthenticated = !!(props.auth as any)?.user;
    const [searchTerm, setSearchTerm] = useState(search);
    const [isLoading, setIsLoading] = useState(false);
    const [populatedRows, setPopulatedRows] = useState<CarouselRow[]>([]);

    // User preferences hook (REACTIVE)
    const preferences = useUserPreferences(isAuthenticated);

    // Populate user preference and recent rows on the frontend
    useEffect(() => {
        const processedRows = carouselRows.map((row) => {
            if (row.type === 'user_list') {
                const favoritesList = preferences
                    .getLists()
                    .find((l) => l.id === 'favorites');
                const wishList = preferences
                    .getLists()
                    .find((l) => l.id === 'wishlist');

                const allUserGameIds = new Set([
                    ...(favoritesList?.games || []),
                    ...(wishList?.games || []),
                ]);

                // Find matching games from all carousel rows
                const userGames: Game[] = [];
                carouselRows.forEach((otherRow) => {
                    if (
                        otherRow.type !== 'user_list' &&
                        otherRow.type !== 'recent'
                    ) {
                        otherRow.games.forEach((game) => {
                            if (
                                allUserGameIds.has(game.id) &&
                                !userGames.find((g) => g.id === game.id)
                            ) {
                                userGames.push(game);
                            }
                        });
                    }
                });

                return { ...row, games: userGames };
            }

            if (row.type === 'recent') {
                const recentGameIds = preferences.getRecentlyViewed();
                const recentGames: Game[] = [];

                recentGameIds.forEach((gameId) => {
                    carouselRows.forEach((otherRow) => {
                        if (
                            otherRow.type !== 'user_list' &&
                            otherRow.type !== 'recent'
                        ) {
                            const game = otherRow.games.find(
                                (g) => g.id === gameId,
                            );
                            if (
                                game &&
                                !recentGames.find((g) => g.id === game.id)
                            ) {
                                recentGames.push(game);
                            }
                        }
                    });
                });

                return { ...row, games: recentGames };
            }

            return row;
        });

        setPopulatedRows(processedRows);
    }, [carouselRows, preferences.lists, preferences.recentlyViewed]);

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        if (!searchTerm.trim()) return;
        setIsLoading(true);
        window.location.href = `/dashboard?search=${encodeURIComponent(searchTerm)}`;
    };

    const validRows = populatedRows.filter((row) => row.games.length > 0);

    return (
        <>
            <Head title="Game Dashboard" />

            <DashboardShell backgroundImage={hero?.media?.cover_url}>
                <Header />
                <DashboardTopBar
                    title="Browse Universe"
                    isAuthenticated={isAuthenticated}
                    searchTerm={searchTerm}
                    isLoading={isLoading}
                    onSearchChange={setSearchTerm}
                    onSubmit={handleSearch}
                />

                <main className="relative z-10">
                    {/* Spotlight Section */}
                    {!search && (
                        <div className="relative -mt-16 mb-8 overflow-hidden">
                            <SpotlightCarousel
                                spotlight={spotlightGames}
                                hero={hero}
                            />
                            <div className="pointer-events-none absolute right-0 bottom-0 left-0 h-64 bg-gradient-to-t from-[#050505] to-transparent" />
                        </div>
                    )}

                    <div className="mx-auto max-w-[100rem] px-4 pb-24 sm:px-6 lg:px-12">
                        {/* Search Results */}
                        {search && searchResults.length > 0 && (
                            <DashboardSection
                                title={`Results for "${search}"`}
                                subtitle="Signal lock"
                            >
                                <div className="grid grid-cols-2 gap-6 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-4 2xl:grid-cols-5">
                                    {searchResults.map((game, i) => (
                                        <motion.div
                                            key={game.id}
                                            initial={{ opacity: 0, y: 20 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            transition={{ delay: i * 0.05 }}
                                            onClick={() =>
                                                preferences.addToRecentlyViewed(
                                                    game.id,
                                                )
                                            }
                                        >
                                            <GameCard
                                                game={game}
                                                className="aspect-[3/4]"
                                            />
                                        </motion.div>
                                    ))}
                                </div>
                            </DashboardSection>
                        )}

                        {/* Search state message */}
                        {search && searchResults.length === 0 && (
                            <DashboardEmptyState
                                title="Zero Results Detected"
                                description="Try refining your search parameters or provider IDs."
                                actionLabel="Return to Nexus"
                                onAction={() => window.history.back()}
                            />
                        )}

                        {/* Carousel Rows */}
                        {!search && (
                            <div className="space-y-12">
                                {validRows.map((row, i) => {
                                    const carouselGames = row.games.map(
                                        (game) => ({
                                            ...game,
                                            media: {
                                                ...game.media,
                                                cover_url:
                                                    game.media
                                                        .cover_url_thumb ||
                                                    game.media.cover_url,
                                                cover_url_thumb:
                                                    game.media
                                                        .cover_url_thumb ||
                                                    game.media.cover_url,
                                                cover: {
                                                    url:
                                                        game.media
                                                            .cover_url_thumb ||
                                                        game.media.cover_url,
                                                    width: 0,
                                                    height: 0,
                                                },
                                            },
                                        }),
                                    ) as any[];

                                    return (
                                        <motion.div
                                            key={row.id}
                                            initial={{ opacity: 0, x: -20 }}
                                            whileInView={{ opacity: 1, x: 0 }}
                                            viewport={{
                                                once: true,
                                                margin: '-100px',
                                            }}
                                            transition={{
                                                duration: 0.8,
                                                delay: i * 0.1,
                                            }}
                                            onClick={(e) => {
                                                const target =
                                                    e.target as HTMLElement;
                                                const gameLink =
                                                    target.closest('a');
                                                if (gameLink) {
                                                    const href =
                                                        gameLink.getAttribute(
                                                            'href',
                                                        );
                                                    const match =
                                                        href?.match(
                                                            /\/dashboard\/(\d+)/,
                                                        );
                                                    if (match) {
                                                        preferences.addToRecentlyViewed(
                                                            parseInt(match[1]),
                                                        );
                                                    }
                                                }
                                            }}
                                            className="group relative"
                                        >
                                            <div className="absolute top-0 bottom-0 -left-6 hidden w-1 rounded-full bg-gradient-to-b from-blue-500/40 to-transparent opacity-0 transition-opacity group-hover:opacity-100 lg:block" />
                                            <DashboardSection
                                                title={row.title}
                                                subtitle="Game sector"
                                            >
                                                <SpatialCarouselContainer
                                                    title={row.title}
                                                    games={row.games as any}
                                                />
                                            </DashboardSection>
                                        </motion.div>
                                    );
                                })}
                            </div>
                        )}

                        {/* Performance & Meta */}
                        {!search && (
                            <motion.div
                                initial={{ opacity: 0 }}
                                whileInView={{ opacity: 1 }}
                                viewport={{ once: true }}
                            >
                                <DashboardMetaCard
                                    totalRows={meta.total_rows}
                                    queryTime={meta.query_time}
                                />
                            </motion.div>
                        )}
                    </div>
                </main>
            </DashboardShell>
        </>
    );
}
