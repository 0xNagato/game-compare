import {
    DollarSign,
    Film,
    Flame,
    Globe,
    Heart,
    Image as ImageIcon,
    Star,
    Users,
    Zap,
} from 'lucide-react';

import { GameModel, GameRatings, GameShowMedia, GameStatistics } from '@/types';

type GameSidebarProps = {
    game: GameModel;
    media: GameShowMedia;
    ratings: GameRatings;
    statistics: GameStatistics;
    vtName: string;
    authUser: any;
    liked: boolean;
    isLiking: boolean;
    onToggleLike: () => void;
};

export default function GameSidebar({
    game,
    media,
    ratings,
    statistics,
    vtName,
    authUser,
    liked,
    isLiking,
    onToggleLike,
}: GameSidebarProps) {
    return (
        <div className="sticky top-24 space-y-8">
            {/* Poster / Box Art */}
            <div className="group relative aspect-[2/3] overflow-hidden rounded-xl bg-gray-800 shadow-2xl ring-1 ring-[var(--game-primary)]/30 transition-all duration-500 hover:scale-[1.02] hover:shadow-[0_20px_60px_rgba(59,130,246,0.3)]">
                {media.poster || media.cover ? (
                    <>
                        <img
                            src={media.poster || media.cover || ''}
                            alt={game.name}
                            className="h-full w-full object-cover shadow-inner transition-transform duration-700"
                            style={{
                                viewTransitionName: vtName,
                            }}
                        />
                        {/* Subtle glow on hover */}
                        <div className="pointer-events-none absolute inset-0 bg-gradient-to-t from-[var(--game-primary)]/0 via-transparent to-transparent opacity-0 transition-opacity duration-500 group-hover:opacity-20" />
                    </>
                ) : (
                    <div className="flex h-full w-full items-center justify-center text-gray-500">
                        No Image
                    </div>
                )}
            </div>

            {/* Quick Stats */}
            <div className="animate-fade-in-up rounded-xl border border-[var(--game-primary)]/20 bg-[var(--game-surface)]/80 p-6 ring-1 ring-[var(--game-primary)]/20">
                <h3 className="mb-4 text-xs font-bold tracking-widest text-[var(--game-accent)]/80 uppercase">
                    Game Info
                </h3>

                <dl className="space-y-4 text-sm">
                    <div>
                        <dt className="text-gray-500">Released</dt>
                        <dd className="font-medium text-white">
                            {game.release_date || 'TBA'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Developer</dt>
                        <dd className="font-medium text-white">
                            {typeof game.developer === 'string'
                                ? game.developer
                                : Array.isArray(game.developer)
                                  ? game.developer.join(', ')
                                  : 'Unknown'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Publisher</dt>
                        <dd className="font-medium text-white">
                            {typeof game.publisher === 'string'
                                ? game.publisher
                                : Array.isArray(game.publisher)
                                  ? game.publisher.join(', ')
                                  : 'Unknown'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500">Rating</dt>
                        <dd className="flex items-center gap-2 font-medium text-white">
                            <span
                                className={`inline-flex h-2 w-2 rounded-full ${
                                    Number(game.rating) >= 80
                                        ? 'bg-green-500'
                                        : Number(game.rating) >= 50
                                          ? 'bg-yellow-500'
                                          : 'bg-red-500'
                                }`}
                            />
                            {game.rating ? `${game.rating}%` : 'N/A'}
                        </dd>
                    </div>
                    {game.genres && game.genres.length > 0 && (
                        <div>
                            <dt className="mb-2 text-gray-500">Genres</dt>
                            <dd className="flex flex-wrap gap-1">
                                {game.genres.map((genre, idx) => (
                                    <span
                                        key={idx}
                                        className="rounded-full bg-[var(--game-primary)]/20 px-2 py-1 text-xs text-[var(--game-accent)] transition-transform hover:scale-105"
                                    >
                                        {genre}
                                    </span>
                                ))}
                            </dd>
                        </div>
                    )}
                    {game.platforms && game.platforms.length > 0 && (
                        <div>
                            <dt className="mb-2 text-gray-500">Platforms</dt>
                            <dd className="flex flex-wrap gap-1">
                                {game.platforms.map((platform, idx) => (
                                    <span
                                        key={idx}
                                        className="rounded-full border border-white/20 bg-white/5 px-2 py-1 text-xs text-gray-300 transition-transform hover:scale-105"
                                    >
                                        {platform}
                                    </span>
                                ))}
                            </dd>
                        </div>
                    )}
                </dl>
            </div>

            {/* Ratings & Engagement */}
            <div className="animate-fade-in-up rounded-xl border border-[var(--game-primary)]/20 bg-[var(--game-surface)]/80 p-6 ring-1 ring-[var(--game-primary)]/20 [animation-delay:100ms]">
                <h3 className="mb-4 text-xs font-bold tracking-widest text-[var(--game-accent)]/80 uppercase">
                    Community Metrics
                </h3>

                <div className="grid grid-cols-2 gap-4">
                    <div className="flex items-center gap-2 transition-transform hover:scale-105">
                        <Star className="h-4 w-4 text-yellow-500" />
                        <div>
                            <div className="text-xs text-gray-500">IGDB Score</div>
                            <div className="font-bold text-white">{ratings.igdb}%</div>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 transition-transform hover:scale-105">
                        <Users className="h-4 w-4 text-blue-500" />
                        <div>
                            <div className="text-xs text-gray-500">Ratings</div>
                            <div className="font-bold text-white">
                                {ratings.rating_count.toLocaleString()}
                            </div>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 transition-transform hover:scale-105">
                        <Flame className="h-4 w-4 text-orange-500" />
                        <div>
                            <div className="text-xs text-gray-500">Hypes</div>
                            <div className="font-bold text-white">
                                {ratings.hypes.toLocaleString()}
                            </div>
                        </div>
                    </div>
                    {authUser ? (
                        <button
                            onClick={onToggleLike}
                            disabled={isLiking}
                            className="flex items-center gap-2 transition-all hover:scale-110 disabled:cursor-not-allowed disabled:opacity-50"
                            title={liked ? 'Remove from Wishlist' : 'Add to Wishlist'}
                        >
                            <Heart
                                className={`h-4 w-4 transition-all ${
                                    liked
                                        ? 'fill-red-500 text-red-500'
                                        : 'text-red-500 hover:fill-red-500'
                                }`}
                            />
                            <div>
                                <div className="text-xs text-gray-500">
                                    {liked ? 'Wishlisted' : 'Wishlist'}
                                </div>
                                <div className="font-bold text-white">
                                    {liked ? 'Saved' : 'Save'}
                                </div>
                            </div>
                        </button>
                    ) : (
                        <div className="flex items-center gap-2 transition-transform hover:scale-105">
                            <Heart className="h-4 w-4 text-red-500" />
                            <div>
                                <div className="text-xs text-gray-500">Wishlists</div>
                                <div className="font-bold text-white">
                                    {ratings.follows.toLocaleString()}
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Statistics */}
            <div className="animate-fade-in-up rounded-xl border border-[var(--game-primary)]/20 bg-[var(--game-surface)]/80 p-6 ring-1 ring-[var(--game-primary)]/20 [animation-delay:200ms]">
                <h3 className="mb-4 text-xs font-bold tracking-widest text-[var(--game-accent)]/80 uppercase">
                    Data Coverage
                </h3>

                <div className="space-y-3 text-sm">
                    <div className="flex items-center justify-between transition-transform hover:translate-x-1">
                        <div className="flex items-center gap-2 text-gray-400">
                            <Globe className="h-4 w-4" />
                            <span>Countries</span>
                        </div>
                        <span className="font-bold text-white">{statistics.unique_countries}</span>
                    </div>
                    <div className="flex items-center justify-between transition-transform hover:translate-x-1">
                        <div className="flex items-center gap-2 text-gray-400">
                            <DollarSign className="h-4 w-4" />
                            <span>Price Points</span>
                        </div>
                        <span className="font-bold text-white">{statistics.total_prices}</span>
                    </div>
                    <div className="flex items-center justify-between transition-transform hover:translate-x-1">
                        <div className="flex items-center gap-2 text-gray-400">
                            <ImageIcon className="h-4 w-4" />
                            <span>Screenshots</span>
                        </div>
                        <span className="font-bold text-white">
                            {statistics.total_screenshots}
                        </span>
                    </div>
                    <div className="flex items-center justify-between transition-transform hover:translate-x-1">
                        <div className="flex items-center gap-2 text-gray-400">
                            <Film className="h-4 w-4" />
                            <span>Videos</span>
                        </div>
                        <span className="font-bold text-white">{statistics.total_videos}</span>
                    </div>
                    <div className="flex items-center justify-between transition-transform hover:translate-x-1">
                        <div className="flex items-center gap-2 text-gray-400">
                            <Zap className="h-4 w-4" />
                            <span>Artworks</span>
                        </div>
                        <span className="font-bold text-white">{statistics.total_artworks}</span>
                    </div>
                </div>
            </div>
        </div>
    );
}
