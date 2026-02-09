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
        <div className=\"fixed inset-0 z-[100] bg-[#020205] overflow-hidden\">
            {/* 3D Cinematic Layer */}
            <div className=\"absolute inset-0 z-10\">
                <Canvas shadows gl={{ antialias: true, alpha: true }}>
                    <Suspense fallback={null}>
                        <PerspectiveCamera makeDefault position={[0, 0, 10]} fov={40} />
                        <ambientLight intensity={0.5} />
                        <pointLight position={[10, 10, 10]} intensity={1.5} color=\"#3b82f6\" />
                        
                        <UnboxingAnimation phase={phase} />
                        
                        <Environment preset=\"city\" />
                        <ContactShadows position={[0, -3.5, 0]} opacity={0.4} scale={20} blur={2} />
                        <Sparkles count={100} scale={10} size={1.5} speed={0.4} color=\"#3b82f6\" />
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

            {/* The Final Ripple Reveal */}\n            <AnimatePresence>\n                {phase === 'ripple' && (\n                    <motion.div\n                        key=\"ripple-effect\"\n                        className=\"absolute inset-0 z-50 flex items-center justify-center pointer-events-none\"\n                    >\n                        <motion.div\n                            className=\"rounded-full bg-white\"\n                            initial={{ width: 0, height: 0, opacity: 0.6 }}\n                            animate={{\n                                width: '350vmax',\n                                height: '350vmax',\n                                opacity: 0,\n                            }}\n                            transition={{\n                                duration: 1.5,\n                                ease: [0.22, 1, 0.36, 1],\n                            }}\n                        />\n                    </motion.div>\n                )}\n            </AnimatePresence>\n\n            {/* Background Atmosphere Orbs */}\n            <div className=\"absolute inset-0 -z-10\">\n                <div className=\"absolute top-1/4 left-1/4 h-[600px] w-[600px] rounded-full bg-blue-600/10 blur-[150px] animate-pulse\" />\n                <div className=\"absolute bottom-1/4 right-1/4 h-[600px] w-[600px] rounded-full bg-indigo-600/10 blur-[150px] animate-pulse\" style={{ animationDelay: '1s' }} />\n            </div>\n        </div>\n    );\n}\n\nfunction UnboxingAnimation({ phase }: { phase: string }) {\n    const groupRef = useRef<THREE.Group>(null);\n    const lidRef = useRef<THREE.Mesh>(null);\n    const sidesRef = useRef<THREE.Group>(null);\n    const logoRef = useRef<THREE.Group>(null);\n    \n    useEffect(() => {\n        if (phase === 'vision') {\n            // Unboxing Sequence\n            gsap.to(lidRef.current!.position, { y: 6, opacity: 0, duration: 1.5, ease: 'power4.out' });\n            gsap.to(lidRef.current!.rotation, { x: -Math.PI / 2, duration: 1.5 });\n            \n            sidesRef.current!.children.forEach((side, i) => {\n                gsap.to(side.rotation, { \n                    x: Math.PI / 2.1, \n                    duration: 1.5, \n                    delay: i * 0.1, \n                    ease: 'power4.out' \n                });\n                gsap.to(side.position, { \n                    y: -2, \n                    duration: 1.5, \n                    delay: i * 0.1 \n                });\n                // @ts-ignore\n                gsap.to(side.material, { opacity: 0, duration: 1 });\n            });\n\n            gsap.to(logoRef.current!.scale, { x: 1.2, y: 1.2, z: 1.2, duration: 2, ease: 'elastic.out(1, 0.3)' });\n        }\n    }, [phase]);\n\n    useFrame((state) => {\n        if (groupRef.current) {\n            groupRef.current.rotation.y = Math.sin(state.clock.elapsedTime * 0.5) * 0.1;\n        }\n    });\n\n    return (\n        <group ref={groupRef}>\n            {/* The Logo Plane - Floating inside */}\n            <Float speed={2} rotationIntensity={0.5} floatIntensity={0.5}>\n                <group ref={logoRef} position={[0, 0, 0]}>\n                    <DreiImage \n                        url=\"/GC Landing Page Logo.png\" \n                        scale={[4, 4]} \n                        transparent \n                        toneMapped={false} \n                    />\n                    {/* Glowing Aura behind logo */}\n                    <mesh position={[0, 0, -0.1]}>\n                        <planeGeometry args={[5, 5]} />\n                        <meshBasicMaterial color=\"#3b82f6\" transparent opacity={0.15} blending={THREE.AdditiveBlending} />\n                    </mesh>\n                </group>\n            </Float>\n\n            {/* The Glass Vault / Box */}\n            <group>\n                {/* Top Panel (Lid) */}\n                <mesh ref={lidRef} position={[0, 2.5, 0]}>\n                    <boxGeometry args={[5.1, 0.1, 5.1]} />\n                    <MeshTransmissionMaterial \n                        thickness={0.5} \n                        roughness={0.1} \n                        transmission={1} \n                        ior={1.2} \n                        chromaticAberration={0.02} \n                        color=\"#f8fafc\" \n                        transparent\n                    />\n                </mesh>\n\n                {/* Side Panels */}\n                <group ref={sidesRef}>\n                    {[0, 1, 2, 3].map((i) => (\n                        <group key={i} rotation={[0, (i * Math.PI) / 2, 0]}>\n                            <mesh position={[0, 0, 2.5]}>\n                                <boxGeometry args={[5, 5, 0.1]} />\n                                <MeshTransmissionMaterial \n                                    thickness={0.5} \n                                    roughness={0.1} \n                                    transmission={1} \n                                    ior={1.2} \n                                    chromaticAberration={0.02} \n                                    color=\"#f8fafc\" \n                                    transparent\n                                />\n                            </mesh>\n                        </group>\n                    ))}\n                </group>\n            </group>\n        </group>\n    );\n}\n