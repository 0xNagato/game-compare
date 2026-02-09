interface DashboardEmptyStateProps {
    title: string;
    description: string;
    actionLabel: string;
    onAction: () => void;
}

export default function DashboardEmptyState({
    title,
    description,
    actionLabel,
    onAction,
}: DashboardEmptyStateProps) {
    return (
        <div className="py-48 text-center">
            <div className="text-2xl font-black tracking-widest text-gray-700 uppercase">
                {title}
            </div>
            <p className="mt-4 font-medium text-gray-500">{description}</p>
            <button
                onClick={onAction}
                className="mt-8 rounded-full border border-white/10 bg-white/5 px-6 py-2 text-xs font-bold tracking-widest text-white uppercase hover:bg-white/10"
            >
                {actionLabel}
            </button>
        </div>
    );
}
