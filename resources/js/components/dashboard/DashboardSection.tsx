import { PropsWithChildren, ReactNode } from 'react';

interface DashboardSectionProps {
    title: string;
    subtitle?: string;
    action?: ReactNode;
}

export default function DashboardSection({
    title,
    subtitle,
    action,
    children,
}: PropsWithChildren<DashboardSectionProps>) {
    return (
        <section className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div className="text-xs font-semibold uppercase tracking-[0.3em] text-white/40">
                        {subtitle}
                    </div>
                    <h2 className="mt-2 text-2xl font-black tracking-tight text-white">
                        {title}
                    </h2>
                </div>
                {action}
            </div>
            <div className="h-px w-full bg-gradient-to-r from-blue-500/40 via-white/10 to-transparent" />
            {children}
        </section>
    );
}
