import { Search } from 'lucide-react';
import { FormEvent } from 'react';

interface DashboardTopBarProps {
    title: string;
    isAuthenticated: boolean;
    searchTerm: string;
    isLoading: boolean;
    onSearchChange: (value: string) => void;
    onSubmit: (event: FormEvent) => void;
}

export default function DashboardTopBar({
    title,
    isAuthenticated,
    searchTerm,
    isLoading,
    onSearchChange,
    onSubmit,
}: DashboardTopBarProps) {
    return (
        <div className="sticky top-16 z-40 border-b border-white/5 bg-black/40 backdrop-blur-xl">
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="flex h-14 items-center justify-between">
                    <div className="flex items-center space-x-4">
                        <h1 className="text-xl font-bold tracking-tight text-white/90">
                            {title}
                        </h1>
                        <div className="hidden items-center gap-1.5 rounded-full border border-blue-500/10 bg-blue-500/5 px-3 py-1 text-[9px] font-bold tracking-[0.2em] text-blue-400 uppercase sm:flex">
                            <div className="h-1.5 w-1.5 animate-pulse rounded-full bg-blue-400" />
                            {isAuthenticated ? 'Titan Node Active' : 'Guest Access'}
                        </div>
                    </div>

                    <form onSubmit={onSubmit} className="flex items-center">
                        <div className="group relative">
                            <div className="absolute inset-0 bg-blue-500/5 opacity-0 blur-md transition-opacity group-focus-within:opacity-100" />
                            <input
                                type="text"
                                value={searchTerm}
                                onChange={(e) => onSearchChange(e.target.value)}
                                placeholder="Scan protocols..."
                                className="relative w-48 rounded-full border border-white/5 bg-white/5 px-4 py-1.5 text-xs text-white placeholder-gray-500 transition-all focus:w-64 focus:border-blue-500/30 focus:bg-white/10 focus:outline-none sm:w-64"
                            />
                            <button
                                type="submit"
                                disabled={isLoading}
                                className="absolute top-1/2 right-3 -translate-y-1/2 transform text-gray-500 transition-colors hover:text-white"
                            >
                                <Search className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    );
}
