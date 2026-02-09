interface DashboardMetaCardProps {
    totalRows: number;
    queryTime: number;
}

export default function DashboardMetaCard({
    totalRows,
    queryTime,
}: DashboardMetaCardProps) {
    return (
        <div className="mt-32 rounded-3xl border border-white/5 bg-white/[0.01] p-8 backdrop-blur-2xl">
            <div className="flex flex-wrap items-center justify-between gap-8 text-[10px] font-black tracking-[0.2em] text-gray-500 uppercase">
                <div className="flex items-center gap-6">
                    <span className="flex items-center gap-2">
                        <span className="h-1.5 w-1.5 rounded-full bg-blue-500" />
                        {totalRows} Titles Synthesized
                    </span>
                    <span className="h-4 w-px bg-white/10" />
                    <span>Version 2.4.9 Omega</span>
                </div>
                <div className="flex items-center gap-3">
                    <div className="h-2 w-2 animate-pulse rounded-full bg-emerald-500/50 shadow-[0_0_10px_rgba(16,185,129,0.5)]" />
                    <span>
                        System Latency: {(queryTime * 1000).toFixed(2)}ms
                    </span>
                </div>
            </div>
        </div>
    );
}
