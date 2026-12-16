import React, { Suspense, useEffect, useMemo, useRef, useState } from 'react';
import { Canvas, useFrame } from '@react-three/fiber';
import { gsap } from 'gsap';
import * as THREE from 'three';
import { Home } from './Icons3D';
import DirtBike from './DirtBike';

function Box({ position, size, color, ...props }) {
  return <mesh position={position} castShadow receiveShadow {...props}><boxGeometry args={size} /><meshStandardMaterial color={color} /></mesh>;
}

function DoorNumber({ number }) {
  const texture = useMemo(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 128;
    canvas.height = 128;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#f8f6e9';
    ctx.fillRect(0, 0, 128, 128);
    ctx.fillStyle = '#254a31';
    ctx.font = 'bold 88px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(String(number), 64, 68);
    const map = new THREE.CanvasTexture(canvas);
    map.colorSpace = THREE.SRGBColorSpace;
    return map;
  }, [number]);
  useEffect(() => () => texture.dispose(), [texture]);
  return <mesh position={[0, 1.5, .065]}><planeGeometry args={[.22, .22]} /><meshBasicMaterial map={texture} /></mesh>;
}

function Door({ position, side = false, number }) {
  return (
    <group position={position} rotation={[0, side ? Math.PI / 2 : 0, 0]}>
      <Box position={[0, .62, .015]} size={[.49, 1.24, .06]} color="#ae7958" />
      <Box position={[0, .62, .055]} size={[.38, 1.12, .03]} color="#c18c68" />
      <Box position={[.14, .59, .08]} size={[.04, .06, .03]} color="#e5d3a1" />
      <Box position={[0, 1.29, .02]} size={[.57, .08, .08]} color="#f7f6ed" />
      <Box position={[0, 1.49, .02]} size={[.52, .2, .04]} color="#98b5a6" />
      <DoorNumber number={number} />
    </group>
  );
}

function HouseSign() {
  const texture = useMemo(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 1024;
    canvas.height = 256;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#f5f5eb';
    ctx.fillRect(0, 0, 1024, 256);
    ctx.fillStyle = '#315b3d';
    ctx.font = 'bold 145px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('RumahIjo', 512, 132);
    const map = new THREE.CanvasTexture(canvas);
    map.colorSpace = THREE.SRGBColorSpace;
    return map;
  }, []);
  useEffect(() => () => texture.dispose(), [texture]);
  return <mesh position={[-.45, 1.08, -1.285]}><planeGeometry args={[1.02, .255]} /><meshBasicMaterial map={texture} /></mesh>;
}

function TiledRoof() {
  return (
    <group position={[1.7, 3.62, -2.1]}>
      {[-1, 1].map(side => (
        <group key={side} position={[side * .55, .29, 0]} rotation={[0, 0, -side * .48]}>
          <Box position={[0, 0, 0]} size={[1.27, .12, 1.9]} color="#708c6d" />
          {Array.from({ length: 9 }, (_, i) => <Box key={i} position={[0, .075, -.8 + i * .2]} size={[1.27, .045, .04]} color="#4e7054" />)}
          {[-.35, 0, .35].map(x => <Box key={x} position={[x, .078, 0]} size={[.025, .025, 1.86]} color="#83a081" />)}
        </group>
      ))}
      <Box position={[0, .6, 0]} size={[.12, .12, 1.98]} color="#4a6a50" />
    </group>
  );
}

function RoofWing({ position, length, rotation = 0 }) {
  return (
    <group position={position} rotation={[0, rotation, 0]}>
      {[-1, 1].map(side => (
        <group key={side} position={[0, .24, side * .43]} rotation={[side * .48, 0, 0]}>
          <Box position={[0, 0, 0]} size={[length, .13, 1.03]} color="#708c6d" />
          {Array.from({ length: Math.ceil(length / .24) }, (_, i) => <Box key={i} position={[-length / 2 + .12 + i * .24, .09, 0]} size={[.035, .04, 1.02]} color="#526f55" />)}
          {[-.27, 0, .27].map(z => <Box key={z} position={[0, .095, z]} size={[length, .035, .035]} color="#89a487" />)}
        </group>
      ))}
      <Box position={[0, .48, 0]} size={[length, .12, .12]} color="#4b6950" />
    </group>
  );
}

function Rail({ from, to }) {
  const mid = useMemo(() => new THREE.Vector3(...from).add(new THREE.Vector3(...to)).multiplyScalar(.5), [...from, ...to]);
  const dir = useMemo(() => new THREE.Vector3(...to).sub(new THREE.Vector3(...from)), [...from, ...to]);
  const q = useMemo(() => new THREE.Quaternion().setFromUnitVectors(new THREE.Vector3(0, 1, 0), dir.clone().normalize()), [dir]);
  return <mesh position={mid} quaternion={q} castShadow><cylinderGeometry args={[.025, .025, dir.length(), 8]} /><meshStandardMaterial color="#677c6a" /></mesh>;
}

function SpiralStair() {
  const count = 18;
  const radius = .55;
  const cx = 3.13;
  const cz = -.05;
  const start = 1.45;
  const turn = Math.PI * 2 * 1.25;
  const points = useMemo(() => Array.from({ length: count }, (_, i) => {
    const a = start + i * turn / (count - 1);
    return { a, x: cx + radius * Math.cos(a), z: cz + radius * Math.sin(a), y: .12 + i * 2.06 / (count - 1) };
  }), []);
  return (
    <group>
      <mesh position={[cx, 1.2, cz]} castShadow><cylinderGeometry args={[.075, .075, 2.5, 12]} /><meshStandardMaterial color="#687a6a" /></mesh>
      {points.map((p, i) => (
        <group key={i}>
          <Box position={[p.x, p.y, p.z]} size={[.62, .075, .24]} rotation={[0, -p.a, 0]} color="#d4d5c8" />
          <mesh position={[cx + .83 * Math.cos(p.a), p.y + .35, cz + .83 * Math.sin(p.a)]}><cylinderGeometry args={[.025, .025, .7, 8]} /><meshStandardMaterial color="#708674" /></mesh>
        </group>
      ))}
      {points.slice(1).map((p, i) => <Rail key={i} from={[cx + .83 * Math.cos(points[i].a), points[i].y + .7, cz + .83 * Math.sin(points[i].a)]} to={[cx + .83 * Math.cos(p.a), p.y + .7, cz + .83 * Math.sin(p.a)]} />)}
      <Box position={[2.65, 2.13, -.92]} size={[1.22, .16, .85]} color="#d8d8c8" />
    </group>
  );
}

function House({ rotationTarget, reduced }) {
  const group = useRef();
  useFrame((state, delta) => {
    if (group.current) {
      if (!rotationTarget.current.dragging && !reduced) rotationTarget.current.y += delta * .12;
      group.current.rotation.y += (rotationTarget.current.y - group.current.rotation.y) * Math.min(1, delta * 8);
      if (reduced && Math.abs(rotationTarget.current.y - group.current.rotation.y) > .001) state.invalidate();
    }
  });

  return (
    <group ref={group} position={[0, -.75, 0]}>
      <Box position={[0, -.13, 0]} size={[8.5, .24, 7.2]} color="#bdcba9" />
      <Box position={[0, .015, .2]} size={[6.4, .05, 5.5]} color="#dce1ce" />
      <Box position={[0, 1, -2.1]} size={[6.9, 2, 1.55]} color="#f6f5eb" />
      <Box position={[-2.675, 1, .43]} size={[1.55, 2, 3.5]} color="#f2f2e7" />
      <Box position={[1.75, 2.04, -2.1]} size={[3.5, .15, 1.78]} color="#d8d8c8" />
      <RoofWing position={[-1.75, 2.08, -2.1]} length={3.6} />
      <RoofWing position={[-2.675, 2.08, .43]} length={3.65} rotation={Math.PI / 2} />
      {[-1.3, .4, 2.1].map((x, i) => <Door key={'back' + x} number={i + 1} position={[x, 0, -1.29]} />)}
      {[-.55, .6, 1.72].map((z, i) => <Door key={'side' + z} number={i + 4} position={[-1.87, 0, z]} side />)}
      <HouseSign />
      <Box position={[1.7, 2.82, -2.1]} size={[1.85, 1.5, 1.42]} color="#f8f7ee" />
      <Door position={[1.7, 2.08, -1.355]} number={7} />
      <TiledRoof />
      {[.18, .66, 1.14, 1.62, 2.10, 2.58].map(x => <Box key={'front' + x} position={[x, 2.47, -1.17]} size={[.045, .8, .045]} color="#607b65" />)}
      <Box position={[1.38, 2.84, -1.17]} size={[2.45, .06, .06]} color="#607b65" />
      {[-2.75, -2.3, -1.85, -1.4].map(z => <Box key={'right' + z} position={[3.43, 2.47, z]} size={[.045, .8, .045]} color="#607b65" />)}
      <Box position={[3.43, 2.84, -2.07]} size={[.06, .06, 1.55]} color="#607b65" />
      {[.25, .8, 1.35, 1.9, 2.45, 3.0, 3.43].map(x => <Box key={'back' + x} position={[x, 2.47, -2.94]} size={[.045, .8, .045]} color="#607b65" />)}
      <Box position={[1.84, 2.84, -2.94]} size={[3.25, .06, .06]} color="#607b65" />
      <SpiralStair />
      <DirtBike position={[-.55, .02, 2.08]} color="#c52f28" rotation={-.12} />
      <DirtBike position={[1.3, .02, 2.65]} color="#263747" rotation={-.12} />
      <Box position={[-3.65, .28, 2.65]} size={[.15, .55, .15]} color="#896d53" />
      <mesh position={[-3.65, .83, 2.65]} castShadow><sphereGeometry args={[.45, 9, 7]} /><meshStandardMaterial color="#9eb77d" /></mesh>
      <Box position={[2.55, .13, 2.8]} size={[.4, .25, .4]} color="#c4a485" />
      <mesh position={[2.55, .44, 2.8]}><sphereGeometry args={[.29, 8, 6]} /><meshStandardMaterial color="#789b6f" /></mesh>
    </group>
  );
}

class HouseBoundary extends React.Component {
  constructor(p) {
    super(p);
    this.state = { failed: false };
  }
  static getDerivedStateFromError() {
    return { failed: true };
  }
  render() {
    return this.state.failed
      ? <div className="house-fallback"><Home size={110} /><span>RumahIjo</span></div>
      : this.props.children;
  }
}

export default function HouseViewer3D() {
  const viewer = useRef(null);
  const target = useRef({ y: 0, dragging: false });
  const last = useRef(0);
  const velocity = useRef(0);
  const activePointer = useRef(null);
  const invalidate = useRef(() => {});
  const [reduced, setReduced] = useState(true);
  const [inView, setInView] = useState(false);
  const [pageVisible, setPageVisible] = useState(false);
  const canRender = inView && pageVisible;
  const frameLoop = canRender ? (reduced ? 'demand' : 'always') : 'never';

  useEffect(() => {
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const updateMotion = () => setReduced(motion.matches);
    const updateVisibility = () => setPageVisible(!document.hidden);
    const resetDrag = () => {
      target.current.dragging = false;
      activePointer.current = null;
      velocity.current = 0;
    };
    const observer = new IntersectionObserver(([entry]) => setInView(entry.isIntersecting && entry.intersectionRatio > 0));
    observer.observe(viewer.current);
    updateMotion();
    updateVisibility();
    motion.addEventListener('change', updateMotion);
    document.addEventListener('visibilitychange', updateVisibility);
    window.addEventListener('blur', resetDrag);
    return () => {
      observer.disconnect();
      motion.removeEventListener('change', updateMotion);
      document.removeEventListener('visibilitychange', updateVisibility);
      window.removeEventListener('blur', resetDrag);
      gsap.killTweensOf(target.current);
    };
  }, []);

  useEffect(() => {
    if (!canRender) {
      target.current.dragging = false;
      activePointer.current = null;
      gsap.killTweensOf(target.current);
    } else {
      invalidate.current();
    }
  }, [canRender, reduced]);

  function down(e) {
    if (!canRender || e.isPrimary === false || activePointer.current !== null) return;
    activePointer.current = e.pointerId;
    try { e.currentTarget.setPointerCapture(e.pointerId); } catch {}
    target.current.dragging = true;
    last.current = e.clientX;
    velocity.current = 0;
    gsap.killTweensOf(target.current);
  }

  function move(e) {
    if (!target.current.dragging || e.pointerId !== activePointer.current) return;
    const dx = e.clientX - last.current;
    last.current = e.clientX;
    velocity.current = dx * .012;
    target.current.y += velocity.current;
    invalidate.current();
  }

  function up(e) {
    if (activePointer.current !== null && e?.pointerId !== undefined && e.pointerId !== activePointer.current) return;
    const wasDragging = target.current.dragging;
    target.current.dragging = false;
    activePointer.current = null;
    if (!wasDragging) return;
    if (e?.type === 'pointerup' && Math.abs(velocity.current) > .001) {
      gsap.to(target.current, { y: target.current.y + velocity.current * 8, duration: 1.1, ease: 'power3.out', onUpdate: () => invalidate.current() });
    }
    velocity.current = 0;
  }

  return (
    <div
      ref={viewer}
      className="viewer"
      data-render-mode={frameLoop}
      onPointerDown={down}
      onPointerMove={move}
      onPointerUp={up}
      onPointerCancel={up}
      onLostPointerCapture={up}
      role="img"
      aria-label="Ilustrasi rumah kost berbentuk L dengan enam pintu di bawah, satu pintu di atas, dan tangga spiral, atap genteng, pagar dan dua motor trail. Geser untuk memutar"
    >
      <HouseBoundary>
        <Canvas frameloop={frameLoop} onCreated={state => { invalidate.current = state.invalidate; }} shadows dpr={[1, 1.5]} camera={{ position: [8.1, 7.3, 8.9], fov: 37 }} gl={{ antialias: true, alpha: true }}>
          <ambientLight intensity={1.8} />
          <directionalLight position={[5, 9, 5]} intensity={2.4} castShadow />
          <Suspense fallback={null}>
            <House rotationTarget={target} reduced={reduced} />
          </Suspense>
        </Canvas>
      </HouseBoundary>
    </div>
  );
}
