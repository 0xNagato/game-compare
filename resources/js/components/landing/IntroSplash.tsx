import { AnimatePresence, motion } from 'framer-motion';
import { useEffect, useState, Suspense, useRef } from 'react';
import { Canvas, useFrame } from '@react-three/fiber';
import { 
    Environment, 
    Float, 
    MeshTransmissionMaterial, 
    PerspectiveCamera, 
    ContactShadows,
    Sparkles,
    Image as DreiImage
} from '@react-three/drei';
import * as THREE from 'three';
import gsap from 'gsap';

interface IntroSplashProps {
    onComplete: () => void;
}

export default function IntroSplash({ onComplete }: IntroSplashProps) {
    const [phase, setPhase] = useState<'unboxing' | 'vision' | 'ripple' | 'complete'>('unboxing');

    useEffect(() => {
        const visionDelay = 2500;
        const rippleDelay = 4500;
        const completeDelay = 6000;

        const visionTimer = setTimeout(() => {
            setPhase('vision');
        }, visionDelay);

        const rippleTimer = setTimeout(() => {
            setPhase('ripple');
        }, rippleDelay);

        const completeTimer = setTimeout(() => {
            setPhase('complete');
            onComplete();
        }, completeDelay);

        return () => {
            clearTimeout(visionTimer);
            clearTimeout(rippleTimer);
            clearTimeout(completeTimer);
        };
    }, [onComplete]);

    return (
        <motion.div
            initial={{ opacity: 1 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.8, ease: [0.22, 1, 0.36, 1] }}
            className="fixed inset-0 z-[100] bg-[#020205] overflow-hidden"
        >
            {/* 3D Cinematic Layer */}
            <div className="absolute inset-0 z-10">
                <Canvas shadows gl={{ antialias: true, alpha: true }}>
                    <Suspense fallback={null}>
                        <PerspectiveCamera makeDefault position={[0, 0, 10]} fov={40} />
                        <ambientLight intensity={0.5} />
                        <pointLight position={[10, 10, 10]} intensity={1.5} color="#3b82f6" />
                        
                        <UnboxingAnimation phase={phase} />
                        
                        <Environment preset="city" />
                        <ContactShadows position={[0, -3.5, 0]} opacity={0.4} scale={20} blur={2} />
                        <Sparkles count={100} scale={10} size={1.5} speed={0.4} color="#3b82f6" />
                    </Suspense>
                </Canvas>
            </div>

            {/* 2D Overlay UI Layer */}
            <div className="relative z-20 h-full w-full pointer-events-none flex flex-col items-center justify-center">
                <AnimatePresence>
                    {phase === 'unboxing' && (
                        <motion.div
                            initial={{ opacity: 0, scale: 0.9 }}
                            animate={{ opacity: 1, scale: 1 }}
                            exit={{ opacity: 0, scale: 1.05 }}
                            transition={{ duration: 0.8, ease: [0.22, 1, 0.36, 1] }}
                            className="flex flex-col items-center gap-6"
                        >
                            <motion.div
                                animate={{ scale: [1, 1.05, 1] }}
                                transition={{ duration: 2.5, repeat: Infinity, ease: 'easeInOut' }}
                                className="h-20 w-20 rounded-full border border-blue-500/40 bg-blue-500/10 shadow-[0_0_60px_rgba(59,130,246,0.4)]"
                            />
                            <motion.span
                                animate={{ opacity: [0.4, 1, 0.4] }}
                                transition={{ duration: 2, repeat: Infinity }}
                                className="text-[10px] font-black tracking-[1em] text-blue-400 uppercase pl-[1em]"
                            >
                                Initializing Core
                            </motion.span>
                        </motion.div>
                    )}
                    {phase === 'vision' && (
                        <motion.div
                            initial={{ opacity: 0, y: 20 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 1.1 }}
                            className="mt-[20vh] text-center space-y-4"
                        >
                            <motion.span 
                                animate={{ opacity: [0.4, 1, 0.4] }}
                                transition={{ duration: 2, repeat: Infinity }}
                                className="text-[10px] font-black tracking-[1em] text-blue-400 uppercase pl-[1em]"
                            >
                                Spatial Intelligence
                            </motion.span>
                            <h2 className="text-4xl font-extralight tracking-[0.2em] text-white/90 uppercase">Game Compare</h2>
                        </motion.div>
                    )}
                </AnimatePresence>
            </div>

            {/* The Final Ripple Reveal */}
            <AnimatePresence>
                {phase === 'ripple' && (
                    <motion.div
                        key="ripple-effect"
                        className="absolute inset-0 z-50 flex items-center justify-center pointer-events-none"
                    >
                        <motion.div
                            className="rounded-full bg-white"
                            initial={{ width: 0, height: 0, opacity: 0.6 }}
                            animate={{
                                width: '350vmax',
                                height: '350vmax',
                                opacity: 0,
                            }}
                            transition={{
                                duration: 1.5,
                                ease: [0.22, 1, 0.36, 1],
                            }}
                        />
                    </motion.div>
                )}
            </AnimatePresence>

            {/* Background Atmosphere Orbs */}
            <div className="absolute inset-0 -z-10">
                <div className="absolute top-1/4 left-1/4 h-[600px] w-[600px] rounded-full bg-blue-600/10 blur-[150px] animate-pulse" />
                <div className="absolute bottom-1/4 right-1/4 h-[600px] w-[600px] rounded-full bg-indigo-600/10 blur-[150px] animate-pulse" style={{ animationDelay: '1s' }} />
            </div>
        </motion.div>
    );
}

function UnboxingAnimation({ phase }: { phase: string }) {
    const groupRef = useRef<THREE.Group>(null);
    const lidRef = useRef<THREE.Mesh>(null);
    const sidesRef = useRef<THREE.Group>(null);
    const logoRef = useRef<THREE.Group>(null);
    
    useEffect(() => {
        if (phase === 'vision') {
            // Unboxing Sequence
            gsap.to(lidRef.current!.position, { y: 6, opacity: 0, duration: 1.5, ease: 'power4.out' });
            gsap.to(lidRef.current!.rotation, { x: -Math.PI / 2, duration: 1.5 });
            
            sidesRef.current!.children.forEach((side, i) => {
                gsap.to(side.rotation, { 
                    x: Math.PI / 2.1, 
                    duration: 1.5, 
                    delay: i * 0.1, 
                    ease: 'power4.out' 
                });
                gsap.to(side.position, { 
                    y: -2, 
                    duration: 1.5, 
                    delay: i * 0.1 
                });
                // @ts-ignore
                gsap.to(side.material, { opacity: 0, duration: 1 });
            });

            gsap.to(logoRef.current!.scale, { x: 1.2, y: 1.2, z: 1.2, duration: 2, ease: 'elastic.out(1, 0.3)' });
        }
    }, [phase]);

    useFrame((state) => {
        if (groupRef.current) {
            groupRef.current.rotation.y = Math.sin(state.clock.elapsedTime * 0.5) * 0.1;
        }
    });

    return (
        <group ref={groupRef}>
            {/* The Logo Plane - Floating inside */}
            <Float speed={2} rotationIntensity={0.5} floatIntensity={0.5}>
                <group ref={logoRef} position={[0, 0, 0]}>
                    <DreiImage 
                        url="/GC Landing Page Logo.png" 
                        scale={[4, 4]} 
                        transparent 
                        toneMapped={false} 
                    />
                    {/* Glowing Aura behind logo */}
                    <mesh position={[0, 0, -0.1]}>
                        <planeGeometry args={[5, 5]} />
                        <meshBasicMaterial color="#3b82f6" transparent opacity={0.15} blending={THREE.AdditiveBlending} />
                    </mesh>
                </group>
            </Float>

            {/* The Glass Vault / Box */}
            <group>
                {/* Top Panel (Lid) */}
                <mesh ref={lidRef} position={[0, 2.5, 0]}>
                    <boxGeometry args={[5.1, 0.1, 5.1]} />
                    <MeshTransmissionMaterial 
                        thickness={0.5} 
                        roughness={0.1} 
                        transmission={1} 
                        ior={1.2} 
                        chromaticAberration={0.02} 
                        color="#f8fafc" 
                        transparent
                    />
                </mesh>

                {/* Side Panels */}
                <group ref={sidesRef}>
                    {[0, 1, 2, 3].map((i) => (
                        <group key={i} rotation={[0, (i * Math.PI) / 2, 0]}>
                            <mesh position={[0, 0, 2.5]}>
                                <boxGeometry args={[5, 5, 0.1]} />
                                <MeshTransmissionMaterial 
                                    thickness={0.5} 
                                    roughness={0.1} 
                                    transmission={1} 
                                    ior={1.2} 
                                    chromaticAberration={0.02} 
                                    color="#f8fafc" 
                                    transparent
                                />
                            </mesh>
                        </group>
                    ))}
                </group>
            </group>
        </group>
    );
}
