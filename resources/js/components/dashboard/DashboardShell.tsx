import { PropsWithChildren } from 'react';

interface DashboardShellProps {
    backgroundImage?: string | null;
}

export default function DashboardShell({
    children,
    backgroundImage,
}: PropsWithChildren<DashboardShellProps>) {
    return (
        <div className="relative min-h-screen overflow-hidden bg-[#050505] text-white selection:bg-blue-500 selection:text-white">
            <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top,_rgba(59,130,246,0.15),_transparent_55%)]" />
            <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_70%_20%,_rgba(16,185,129,0.12),_transparent_45%)]" />
            <div className="pointer-events-none absolute inset-0 opacity-[0.35] mix-blend-screen [background-image:linear-gradient(rgba(255,255,255,0.04)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,0.04)_1px,transparent_1px)] [background-size:120px_120px]" />
            {backgroundImage && (
                <div
                    className="pointer-events-none absolute inset-0 opacity-10"
                    style={{
                        backgroundImage: `url(${backgroundImage})`,
                        backgroundSize: 'cover',
                        backgroundPosition: 'center',
                        maskImage:
                            'linear-gradient(to bottom, transparent, rgba(0,0,0,0.9))',
                        WebkitMaskImage:
                            'linear-gradient(to bottom, transparent, rgba(0,0,0,0.9))',
                    }}
                />
            )}
            {children}
        </div>
    );
}
