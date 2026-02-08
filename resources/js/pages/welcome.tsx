import EndlessCarousel from '@/components/EndlessCarousel';
import Header from '@/components/Header';
import IgdbAttribution from '@/components/igdb-attribution';
import HeroStage from '@/components/landing/HeroStage';
import IntroSplash from '@/components/landing/IntroSplash';
import { type GameRowData, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { motion, AnimatePresence } from 'framer-motion';
import { useState } from 'react';

interface WelcomeProps {
    canRegister?: boolean;
    hero: any;
    spotlightGames?: any[];
    spotlightRows?: GameRowData[];
    rows: GameRowData[];
    landingStats?: any;
}

export default function Welcome({
    hero,
    spotlightGames = [],
    spotlightRows = [],
    rows = [],
    landingStats,
}: WelcomeProps) {
    const [showSplash, setShowSplash] = useState(true);

    return (
        <div className=\"landing-shell relative min-h-screen text-white bg-[#030712] overflow-x-hidden\">
            <Head title=\"Game Price Compare | Premium Discovery\" />
            
            <AnimatePresence mode=\"wait\">
                {showSplash && (
                    <IntroSplash key=\"intro-splash\" onComplete={() => setShowSplash(false)} />
                )}
            </AnimatePresence>

            <div className=\"landing-scanlines pointer-events-none absolute inset-0 z-0 opacity-20\" />
            
            <motion.div 
                initial={{ opacity: 0 }}
                animate={{ opacity: showSplash ? 0 : 1 }}
                transition={{ duration: 1 }}
                className=\"relative z-10 flex min-h-screen flex-col\"
            >
                <Header />

                {/* Hero Billboard */}
                <main className=\"flex-1\">
                    <HeroStage hero={hero} spotlightGames={spotlightGames} />

                    {/* Spotlight 2020–2025 */}
                    <section className="relative z-20 flex flex-col gap-12 bg-[#040404] py-20 border-t border-white/5">
                        {spotlightRows && spotlightRows.length > 0 ? (
                            spotlightRows.map((row) => (
                                <EndlessCarousel
                                    key={row.id}
                                    title={row.title}
                                    games={row.games}
                                    className="pl-6 lg:pl-12"
                                />
                            ))
                        ) : (
                            <div className="flex flex-col items-center justify-center py-20 text-white/20">
                                <span className="text-sm font-bold uppercase tracking-[0.3em]">Spotlight warming up...</span>
                            </div>
                        )}
                    </section>

                    {/* Discovery Rows */}
                    <section id=\"rows\" className=\"relative z-20 flex flex-col gap-12 bg-[#050505] py-24 shadow-[0_-50px_100px_rgba(0,0,0,0.5)] border-t border-white/5\">
                        {rows && rows.length > 0 ? (
                            rows.map((row) => (
                                <EndlessCarousel
                                    key={row.id}
                                    title={row.title}
                                    games={row.games}
                                    className=\"pl-6 lg:pl-12\"
                                />
                            ))
                        ) : (
                            <div className=\"flex flex-col items-center justify-center py-20 text-white/20\">
                                <span className=\"text-sm font-bold uppercase tracking-[0.3em]\">Discovery feed warming up...</span>
                            </div>
                        )}
                    </section>

                    {/* Product Hub */}
                    <section className=\"relative z-20 py-32 bg-[#020205] border-t border-white/5\">
                        <div className=\"mx-auto max-w-7xl px-6 lg:px-8\">
                            <div className=\"mb-20 text-center\">\n                                <h2 className=\"text-sm font-black tracking-[0.5em] text-blue-500 uppercase mb-4\">\n                                    Product Ecosystem\n                                </h2>\n                                <h3 className=\"text-5xl font-black tracking-tight text-white sm:text-6xl uppercase leading-none\">\n                                    Specialized Views\n                                </h3>\n                            </div>\n                            \n                            <div className=\"grid grid-cols-1 gap-10 md:grid-cols-2 lg:grid-cols-4\">\n                                {/* 1. Game Dashboard */}\n                                <Link \n                                    href=\"/dashboard\"\n                                    className=\"group relative h-[450px] overflow-hidden rounded-[3rem] border border-white/10 bg-zinc-900/30 transition-all hover:border-blue-500/50 shadow-2xl hover:bg-zinc-900/50\"\n                                >\n                                    <div className=\"absolute inset-0 bg-gradient-to-br from-blue-600/20 via-transparent to-black opacity-0 group-hover:opacity-100 transition-opacity duration-700\" />\n                                    <div className=\"relative z-10 h-full flex flex-col justify-between p-10\">\n                                        <div className=\"h-14 w-14 rounded-2xl bg-blue-500/20 flex items-center justify-center border border-blue-500/30\">\n                                            <svg xmlns=\"http://www.w3.org/2000/svg\" width=\"28\" height=\"28\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" strokeWidth=\"2.5\" strokeLinecap=\"round\" strokeLinejoin=\"round\" className=\"text-blue-400\"><rect width=\"7\" height=\"9\" x=\"3\" y=\"3\" rx=\"1\"/><rect width=\"7\" height=\"5\" x=\"14\" y=\"3\" rx=\"1\"/><rect width=\"7\" height=\"9\" x=\"14\" y=\"12\" rx=\"1\"/><rect width=\"7\" height=\"5\" x=\"3\" y=\"16\" rx=\"1\"/></svg>\n                                        </div>\n                                        <div>\n                                            <h4 className=\"text-3xl font-black text-white mb-4 uppercase italic\">DASHBOARD</h4>\n                                            <p className=\"text-slate-400 text-xs leading-relaxed mb-8 font-medium\">Personal game tracking, collections, and price monitoring hub.</p>\n                                            <div className=\"inline-flex items-center gap-3 px-6 py-3 rounded-full bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest shadow-lg shadow-blue-600/20\">\n                                                Open Nexus\n                                            </div>\n                                        </div>\n                                    </div>\n                                </Link>\n\n                                {/* 2. ARC Raiders */}\n                                <Link \n                                    href=\"/arc-raiders\"\n                                    className=\"group relative h-[450px] overflow-hidden rounded-[3rem] border border-white/10 bg-zinc-900/30 transition-all hover:border-emerald-500/50 shadow-2xl hover:bg-zinc-900/50\"\n                                >\n                                    <div className=\"absolute inset-0 bg-gradient-to-br from-emerald-600/20 via-transparent to-black opacity-0 group-hover:opacity-100 transition-opacity duration-700\" />\n                                    <div className=\"relative z-10 h-full flex flex-col justify-between p-10\">\n                                        <div className=\"h-14 w-14 rounded-2xl bg-emerald-500/20 flex items-center justify-center border border-emerald-500/30\">\n                                            <svg xmlns=\"http://www.w3.org/2000/svg\" width=\"28\" height=\"28\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" strokeWidth=\"2.5\" strokeLinecap=\"round\" strokeLinejoin=\"round\" className=\"text-emerald-400\"><path d=\"M12 2v20\"/><path d=\"M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6\"/></svg>\n                                        </div>\n                                        <div>\n                                            <h4 className=\"text-3xl font-black text-white mb-4 uppercase italic\">ARC RAIDERS</h4>\n                                            <p className=\"text-slate-400 text-xs leading-relaxed mb-8 font-medium\">Profit calculators and material analysis for the high-stakes extraction.</p>\n                                            <div className=\"inline-flex items-center gap-3 px-6 py-3 rounded-full bg-emerald-600 text-white text-[10px] font-black uppercase tracking-widest shadow-lg shadow-emerald-600/20\">\n                                                Initialize\n                                            </div>\n                                        </div>\n                                    </div>\n                                </Link>\n\n                                {/* 3. Resume Service */}\n                                <Link \n                                    href=\"/resume-service\"\n                                    className=\"group relative h-[450px] overflow-hidden rounded-[3rem] border border-white/10 bg-zinc-900/30 transition-all hover:border-violet-500/50 shadow-2xl hover:bg-zinc-900/50\"\n                                >\n                                    <div className=\"absolute inset-0 bg-gradient-to-br from-violet-600/20 via-transparent to-black opacity-0 group-hover:opacity-100 transition-opacity duration-700\" />\n                                    <div className=\"relative z-10 h-full flex flex-col justify-between p-10\">\n                                        <div className=\"h-14 w-14 rounded-2xl bg-violet-500/20 flex items-center justify-center border border-violet-500/30\">\n                                            <svg xmlns=\"http://www.w3.org/2000/svg\" width=\"28\" height=\"28\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" strokeWidth=\"2.5\" strokeLinecap=\"round\" strokeLinejoin=\"round\" className=\"text-violet-400\"><path d=\"M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z\"/><polyline points=\"14 2 14 8 20 8\"/></svg>\n                                        </div>\n                                        <div>\n                                            <h4 className=\"text-3xl font-black text-white mb-4 uppercase italic\">RESUME</h4>\n                                            <p className=\"text-slate-400 text-xs leading-relaxed mb-8 font-medium\">World-class technical profile optimization for elite engineers.</p>\n                                            <div className=\"inline-flex items-center gap-3 px-6 py-3 rounded-full bg-violet-600 text-white text-[10px] font-black uppercase tracking-widest shadow-lg shadow-violet-600/20\">\n                                                Optimize\n                                            </div>\n                                        </div>\n                                    </div>\n                                </Link>\n\n                                {/* 4. Global Market Insights */}\n                                <Link \n                                    href=\"/compare\"\n                                    className=\"group relative h-[450px] overflow-hidden rounded-[3rem] border border-white/10 bg-zinc-900/30 transition-all hover:border-cyan-500/50 shadow-2xl hover:bg-zinc-900/50\"\n                                >\n                                    <div className=\"absolute inset-0 bg-gradient-to-br from-cyan-600/20 via-transparent to-black opacity-0 group-hover:opacity-100 transition-opacity duration-700\" />\n                                    <div className=\"relative z-10 h-full flex flex-col justify-between p-10\">\n                                        <div className=\"h-14 w-14 rounded-2xl bg-cyan-500/20 flex items-center justify-center border border-cyan-500/30\">\n                                            <svg xmlns=\"http://www.w3.org/2000/svg\" width=\"28\" height=\"28\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" strokeWidth=\"2.5\" strokeLinecap=\"round\" strokeLinejoin=\"round\" className=\"text-cyan-400\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><line x1=\"2\" y1=\"12\" x2=\"22\" y2=\"12\"/><path d=\"M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z\"/></svg>\n                                        </div>\n                                        <div>\n                                            <h4 className=\"text-3xl font-black text-white mb-4 uppercase italic\">COMPARE</h4>\n                                            <p className=\"text-slate-400 text-xs leading-relaxed mb-8 font-medium\">Cross-platform price parity and global availability engine.</p>\n                                            <div className=\"inline-flex items-center gap-3 px-6 py-3 rounded-full bg-cyan-600 text-white text-[10px] font-black uppercase tracking-widest shadow-lg shadow-cyan-600/20\">\n                                                Explore\n                                            </div>\n                                        </div>\n                                    </div>\n                                </Link>\n                            </div>\n                        </div>\n                    </section>\n                </main>\n\n                <footer className=\"mt-auto border-t border-white/10 bg-black pt-24 pb-16 backdrop-blur\">\n                    <div className=\"mx-auto max-w-7xl px-6 lg:px-8\">\n                        \n                        {landingStats && (\n                            <div className=\"mb-20 grid grid-cols-2 gap-12 border-b border-white/5 pb-16 md:grid-cols-3\">\n                                <div className=\"flex flex-col items-center gap-2 text-center\">\n                                    <span className=\"text-3xl font-black text-blue-400 tracking-tighter\">{(landingStats.active_prices / 1000).toFixed(0)}K+</span>\n                                    <span className=\"text-[10px] font-black tracking-[0.4em] text-white/30 uppercase\">Active Offers</span>\n                                </div>\n                                <div className=\"flex flex-col items-center gap-2 text-center\">\n                                    <span className=\"text-3xl font-black text-cyan-400 tracking-tighter\">{landingStats.priced_games}</span>\n                                    <span className=\"text-[10px] font-black tracking-[0.4em] text-white/30 uppercase\">Tracked Titles</span>\n                                </div>\n                                <div className=\"hidden flex-col items-center gap-2 text-center md:flex\">\n                                    <span className=\"text-3xl font-black text-indigo-400 tracking-tighter\">{landingStats.markets}</span>\n                                    <span className=\"text-[10px] font-black tracking-[0.4em] text-white/30 uppercase\">Global Markets</span>\n                                </div>\n                            </div>\n                        )}\n\n                        <div className=\"flex flex-col items-center justify-between gap-10 md:flex-row\">\n                            <div className=\"flex items-center gap-6\">\n                                <IgdbAttribution />\n                            </div>\n                            <p className=\"text-[10px] font-bold tracking-[0.3em] text-white/20 uppercase text-center md:text-left\">\n                                © {new Date().getFullYear()} Game Compare. All rights reserved. \n                                <br className=\"md:hidden\" /> \n                                <span className=\"hidden md:inline ml-4 border-l border-white/10 pl-4\">Engineered for Alpha</span>\n                            </p>\n                            <div className=\"flex space-x-10 text-[10px] font-black tracking-[0.2em] text-white/40 uppercase\">\n                                <Link\n                                    href=\"/privacy-policy\"\n                                    className=\"hover:text-blue-400 transition-colors\"\n                                >\n                                    Privacy\n                                </Link>\n                                <Link\n                                    href=\"/terms-of-service\"\n                                    className=\"hover:text-blue-400 transition-colors\"\n                                >\n                                    Terms\n                                </Link>\n                            </div>\n                        </div>\n                    </div>\n                </footer>\n            </motion.div>\n        </div>\n    );\n}\n