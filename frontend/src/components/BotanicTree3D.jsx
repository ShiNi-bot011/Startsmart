import React, { useEffect, useRef, useState } from 'react';
import * as THREE from 'three';

function makeGlowTexture(hexColor, innerWhite = true) {
  const c = document.createElement('canvas');
  c.width = 128;
  c.height = 128;
  const ctx = c.getContext('2d');
  const g = ctx.createRadialGradient(64, 64, 1, 64, 64, 62);
  g.addColorStop(0, innerWhite ? '#ffffff' : hexColor);
  g.addColorStop(0.22, hexColor);
  g.addColorStop(0.55, hexColor + '55');
  g.addColorStop(1, 'rgba(0,0,0,0)');
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, 128, 128);
  return new THREE.CanvasTexture(c);
}

function makeBarkTexture() {
  const c = document.createElement('canvas');
  c.width = 256;
  c.height = 512;
  const ctx = c.getContext('2d');
  ctx.fillStyle = '#382c20';
  ctx.fillRect(0, 0, 256, 512);
  for (let i = 0; i < 180; i++) {
    const x = Math.random() * 256;
    const w = 1 + Math.random() * 4;
    ctx.fillStyle = Math.random() > 0.45 ? 'rgba(20,14,9,0.55)' : 'rgba(92,75,54,0.35)';
    ctx.fillRect(x, 0, w, 512);
  }
  const tex = new THREE.CanvasTexture(c);
  tex.wrapS = THREE.RepeatWrapping;
  tex.wrapT = THREE.RepeatWrapping;
  tex.repeat.set(2, 4);
  return tex;
}

function makeMoonTexture() {
  const c = document.createElement('canvas');
  c.width = 128;
  c.height = 128;
  const ctx = c.getContext('2d');
  const g = ctx.createRadialGradient(54, 52, 8, 64, 64, 56);
  g.addColorStop(0, '#fffdf5');
  g.addColorStop(0.55, '#dcd8cc');
  g.addColorStop(0.75, '#9aa2a8');
  g.addColorStop(1, 'rgba(0,0,0,0)');
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, 128, 128);
  return new THREE.CanvasTexture(c);
}

function createTaperedBranch(points, r0, r1, segs, radSegs, mat) {
  const curve = new THREE.CatmullRomCurve3(points);
  const geom = new THREE.TubeGeometry(curve, segs, 1, radSegs, false);
  const pos = geom.attributes.position;
  const v = new THREE.Vector3();
  const ring = radSegs + 1;
  for (let i = 0; i <= segs; i++) {
    const t = i / segs;
    const center = curve.getPointAt(t);
    const r = r0 * Math.pow(1 - t, 0.85) + r1 * t;
    for (let j = 0; j < ring; j++) {
      const idx = i * ring + j;
      v.fromBufferAttribute(pos, idx);
      v.sub(center).multiplyScalar(r).add(center);
      pos.setXYZ(idx, v.x, v.y, v.z);
    }
  }
  geom.computeVertexNormals();
  return new THREE.Mesh(geom, mat);
}

export default function BotanicTree3D({
  fruits,
  isMorning,
  activeView,
  branchFilter,
  selectedFruitId,
  onSelectFruit,
  cameraCmd,
}) {
  const containerRef = useRef(null);
  const worldRef = useRef(null);
  const propsRef = useRef({ activeView, selectedFruitId, onSelectFruit, isMorning });
  propsRef.current = { activeView, selectedFruitId, onSelectFruit, isMorning };

  const [tooltip, setTooltip] = useState({ visible: false, x: 0, y: 0, code: '', title: '' });

  // Initialize Three.js World once
  useEffect(() => {
    const box = containerRef.current;
    if (!box) return;

    const w = box.clientWidth || window.innerWidth;
    const h = box.clientHeight || window.innerHeight;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(42, w / h, 0.1, 140);
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(w, h);
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.15;
    box.appendChild(renderer.domElement);

    const hemi = new THREE.HemisphereLight(0xcce6ff, 0x090d0a, 0.55);
    scene.add(hemi);
    const key = new THREE.DirectionalLight(0xffefc2, 0.95);
    key.position.set(5, 10, 7);
    scene.add(key);
    const rim = new THREE.DirectionalLight(0x88b4ff, 0.55);
    rim.position.set(-7, 6, -6);
    scene.add(rim);
    const canopyGlow = new THREE.PointLight(0xffdfa0, 1.35, 11);
    canopyGlow.position.set(0, 3.8, 0.6);
    scene.add(canopyGlow);

    const treeRoot = new THREE.Group();
    scene.add(treeRoot);

    const barkTex = makeBarkTexture();
    const barkMat = new THREE.MeshStandardMaterial({ map: barkTex, color: 0x8a7962, roughness: 0.92 });
    const archBarkMat = new THREE.MeshStandardMaterial({ map: barkTex, color: 0x6e655a, roughness: 0.94 });
    const groundMossMat = new THREE.MeshStandardMaterial({ map: barkTex, color: 0x2e3624, roughness: 0.96, flatShading: true });

    // Mossy mound
    const mound = new THREE.Mesh(new THREE.SphereGeometry(2.6, 28, 14, 0, Math.PI * 2, 0, Math.PI * 0.34), groundMossMat);
    mound.scale.set(1.15, 0.28, 1.05);
    mound.position.y = -0.52;
    treeRoot.add(mound);

    // Seeded RNG for balanced tree silhouette
    let seed = 4219;
    const sRand = () => {
      seed = (seed * 16807) % 2147483647;
      return (seed - 1) / 2147483646;
    };

    // Trunk & roots
    treeRoot.add(createTaperedBranch([
      new THREE.Vector3(0, -0.05, 0),
      new THREE.Vector3(0.08, 0.95, -0.05),
      new THREE.Vector3(-0.04, 1.95, 0.06),
      new THREE.Vector3(0.05, 2.85, 0.02),
    ], 0.48, 0.25, 22, 10, barkMat));

    for (let i = 0; i < 7; i++) {
      const a = (i / 7) * Math.PI * 2 + (sRand() - 0.5) * 0.25;
      const len = 1.65 + sRand() * 0.85;
      treeRoot.add(createTaperedBranch([
        new THREE.Vector3(Math.cos(a) * 0.22, 0.52, Math.sin(a) * 0.22),
        new THREE.Vector3(Math.cos(a) * (len * 0.5), 0.26, Math.sin(a) * (len * 0.5)),
        new THREE.Vector3(Math.cos(a) * len, 0.05, Math.sin(a) * len),
      ], 0.18, 0.03, 10, 7, barkMat));
    }

    const twigTips = [];
    function growSubLimbs(startPt, dir, length, radius, depth, mat) {
      const midPt = startPt.clone().addScaledVector(dir, length * 0.52);
      midPt.x += (sRand() - 0.5) * length * 0.28;
      midPt.y += (sRand() - 0.2) * length * 0.22;
      midPt.z += (sRand() - 0.5) * length * 0.28;

      const endPt = startPt.clone().addScaledVector(dir, length);
      endPt.x += (sRand() - 0.5) * length * 0.35;
      endPt.y += (sRand() - 0.15) * length * 0.25;
      endPt.z += (sRand() - 0.5) * length * 0.35;

      treeRoot.add(createTaperedBranch([startPt, midPt, endPt], radius, radius * 0.54, 9, 6, mat));

      const samples = depth <= 1 ? 12 : 6;
      for (let k = 0; k < samples; k++) {
        const frac = 0.25 + (k / samples) * 0.78;
        const pt = new THREE.Vector3().lerpVectors(startPt, endPt, frac);
        pt.x += (sRand() - 0.5) * 0.58;
        pt.y += (sRand() - 0.35) * 0.48;
        pt.z += (sRand() - 0.5) * 0.58;
        twigTips.push(pt);
      }

      if (depth > 0) {
        const children = depth === 2 ? 3 : 2;
        for (let c = 0; c < children; c++) {
          const newDir = dir.clone();
          const yaw = (c - (children - 1) / 2) * (0.62 + sRand() * 0.35);
          newDir.applyAxisAngle(new THREE.Vector3(0, 1, 0), yaw);
          newDir.y = Math.max(0.18, newDir.y + (sRand() - 0.3) * 0.45);
          newDir.normalize();
          const origin = c === 0 ? endPt : midPt.clone().lerp(endPt, 0.55);
          growSubLimbs(origin, newDir, length * (0.68 + sRand() * 0.14), radius * 0.58, depth - 1, mat);
        }
      }
    }

    const anchors = [
      new THREE.Vector3(1.55, 3.55, 0.52),
      new THREE.Vector3(-1.52, 3.85, -0.35),
      new THREE.Vector3(0.62, 4.42, -0.72),
      new THREE.Vector3(-1.45, 2.45, 0.82),
    ];
    const primarySpecs = [
      { pts: [[0.03, 2.5, 0.02], [0.95, 3.25, 0.42], [1.95, 3.78, 0.62]], dir: new THREE.Vector3(0.75, 0.52, 0.28).normalize(), mat: barkMat },
      { pts: [[-0.02, 2.65, 0.02], [-0.95, 3.45, -0.25], [-1.95, 4.1, -0.45]], dir: new THREE.Vector3(-0.78, 0.55, -0.2).normalize(), mat: barkMat },
      { pts: [[0.04, 2.8, 0], [0.35, 3.85, -0.48], [0.75, 4.72, -0.82]], dir: new THREE.Vector3(0.28, 0.85, -0.38).normalize(), mat: barkMat },
      { pts: [[-0.04, 1.85, 0.05], [-0.95, 2.25, 0.62], [-1.85, 2.62, 0.92]], dir: new THREE.Vector3(-0.82, 0.35, 0.42).normalize(), mat: archBarkMat },
    ];
    primarySpecs.forEach((sp) => {
      const vecs = sp.pts.map((p) => new THREE.Vector3(...p));
      treeRoot.add(createTaperedBranch(vecs, 0.2, 0.09, 14, 8, sp.mat));
      growSubLimbs(vecs[2], sp.dir, 1.25, 0.085, 2, sp.mat);
    });

    // Blossom canopy
    const count = twigTips.length;
    const positions = new Float32Array(count * 3);
    const nightColors = new Float32Array(count * 3);
    const dayColors = new Float32Array(count * 3);
    const activeColors = new Float32Array(count * 3);
    const nCols = [new THREE.Color(0xffffff), new THREE.Color(0xfff1c9), new THREE.Color(0xc4f5ec)];
    const dCols = [new THREE.Color(0x3b7a4f), new THREE.Color(0x5fa365), new THREE.Color(0x95c977)];

    twigTips.forEach((pt, i) => {
      positions[i * 3] = pt.x;
      positions[i * 3 + 1] = pt.y;
      positions[i * 3 + 2] = pt.z;
      const nc = nCols[i % 3];
      const dc = dCols[i % 3];
      nightColors.set([nc.r, nc.g, nc.b], i * 3);
      activeColors.set([nc.r, nc.g, nc.b], i * 3);
      dayColors.set([dc.r, dc.g, dc.b], i * 3);
    });

    const bGeom = new THREE.BufferGeometry();
    bGeom.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    bGeom.setAttribute('color', new THREE.BufferAttribute(activeColors, 3));
    const blossomMat = new THREE.PointsMaterial({
      map: makeGlowTexture('#ffffff', true),
      size: 0.34,
      vertexColors: true,
      transparent: true,
      opacity: 0.94,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
    });
    const blossomPoints = new THREE.Points(bGeom, blossomMat);
    treeRoot.add(blossomPoints);

    // Bioluminescent root mushrooms
    const mushroomMats = [];
    [[0.06, 0.16, 0.72, 1.3], [-0.14, 0.14, 0.8, 1.0], [1.1, 0.08, 0.35, 1.0], [-1.18, 0.08, 0.52, 1.1]].forEach(([x, y, z, sc]) => {
      const g = new THREE.Group();
      g.position.set(x, y, z);
      const capMat = new THREE.MeshStandardMaterial({ color: 0x7efcff, emissive: 0x22f0ff, emissiveIntensity: 1.2, roughness: 0.25 });
      mushroomMats.push(capMat);
      const stalk = new THREE.Mesh(new THREE.CylinderGeometry(0.016 * sc, 0.024 * sc, 0.24 * sc, 6), capMat);
      stalk.position.y = 0.12 * sc;
      g.add(stalk);
      const cap = new THREE.Mesh(new THREE.SphereGeometry(0.095 * sc, 12, 8, 0, Math.PI * 2, 0, Math.PI * 0.55), capMat);
      cap.position.y = 0.23 * sc;
      g.add(cap);
      treeRoot.add(g);
    });

    // Moon & Fireflies & Stars
    const moonSprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: makeMoonTexture(), transparent: true, opacity: 0.92, depthWrite: false }));
    moonSprite.position.set(5.4, 5.2, -12);
    moonSprite.scale.set(1.65, 1.65, 1);
    scene.add(moonSprite);

    const fCount = 140;
    const fPos = new Float32Array(fCount * 3);
    for (let i = 0; i < fCount; i++) {
      fPos[i * 3] = (Math.random() - 0.5) * 11;
      fPos[i * 3 + 1] = Math.random() * 6.8 + 0.5;
      fPos[i * 3 + 2] = (Math.random() - 0.5) * 11;
    }
    const fGeom = new THREE.BufferGeometry();
    fGeom.setAttribute('position', new THREE.BufferAttribute(fPos, 3));
    const fireflies = new THREE.Points(fGeom, new THREE.PointsMaterial({
      map: makeGlowTexture('#fff3c4', true), size: 0.22, transparent: true, opacity: 0.82,
      blending: THREE.AdditiveBlending, depthWrite: false,
    }));
    scene.add(fireflies);

    const fruitGroupRoot = new THREE.Group();
    treeRoot.add(fruitGroupRoot);

    const state3D = {
      scene, camera, renderer, treeRoot, fruitGroupRoot,
      lights: { hemi, key, rim, canopyGlow },
      barkMat, groundMossMat, blossomPoints, nightColors, dayColors, basePos: positions.slice(),
      mushroomMats, moonSprite, fireflies, anchors,
      fruits: [],
      theta: 0.28, targetTheta: 0.28, phi: 1.32, targetPhi: 1.32, radius: 11.2, targetRadius: 11.2,
      lookAt: new THREE.Vector3(0, 2.75, 0), targetLookAt: new THREE.Vector3(0, 2.75, 0),
      dragging: false, moved: false, lx: 0, ly: 0, hovered: null,
      raycaster: new THREE.Raycaster(), pointer: new THREE.Vector2(-10, -10),
    };
    worldRef.current = state3D;

    const dom = renderer.domElement;
    const onDown = (e) => { state3D.dragging = true; state3D.moved = false; state3D.lx = e.clientX; state3D.ly = e.clientY; };
    const onMove = (e) => {
      const rect = dom.getBoundingClientRect();
      state3D.pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
      state3D.pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
      if (state3D.dragging) {
        const dx = e.clientX - state3D.lx;
        const dy = e.clientY - state3D.ly;
        if (Math.abs(dx) > 3 || Math.abs(dy) > 3) state3D.moved = true;
        state3D.targetTheta -= dx * 0.008;
        state3D.targetPhi = Math.max(0.48, Math.min(1.48, state3D.targetPhi - dy * 0.007));
        state3D.lx = e.clientX;
        state3D.ly = e.clientY;
      }
    };
    const onUp = () => {
      if (state3D.dragging && !state3D.moved && state3D.hovered && propsRef.current.activeView === 'tree') {
        propsRef.current.onSelectFruit(state3D.hovered.data.id);
      }
      state3D.dragging = false;
    };
    const onWheel = (e) => {
      if (propsRef.current.activeView !== 'tree') return;
      e.preventDefault();
      state3D.targetRadius = Math.max(4.6, Math.min(16, state3D.targetRadius + e.deltaY * 0.006));
    };
    const onResize = () => {
      const nw = box.clientWidth || window.innerWidth;
      const nh = box.clientHeight || window.innerHeight;
      camera.aspect = nw / nh;
      camera.updateProjectionMatrix();
      renderer.setSize(nw, nh);
    };

    dom.addEventListener('pointerdown', onDown);
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    dom.addEventListener('wheel', onWheel, { passive: false });
    window.addEventListener('resize', onResize);

    const clock = new THREE.Clock();
    let raf = 0;
    const loop = () => {
      raf = requestAnimationFrame(loop);
      const t = clock.getElapsedTime();

      if (!state3D.dragging && !propsRef.current.selectedFruitId) {
        state3D.targetTheta += 0.0012;
      }
      state3D.theta += (state3D.targetTheta - state3D.theta) * 0.075;
      state3D.phi += (state3D.targetPhi - state3D.phi) * 0.075;
      state3D.radius += (state3D.targetRadius - state3D.radius) * 0.075;
      state3D.lookAt.lerp(state3D.targetLookAt, 0.08);

      camera.position.set(
        state3D.lookAt.x + state3D.radius * Math.sin(state3D.phi) * Math.sin(state3D.theta),
        state3D.lookAt.y + state3D.radius * Math.cos(state3D.phi),
        state3D.lookAt.z + state3D.radius * Math.sin(state3D.phi) * Math.cos(state3D.theta)
      );
      camera.lookAt(state3D.lookAt);

      const hitsList = [];
      state3D.fruits.forEach((f) => {
        hitsList.push(f.hit);
        const sel = propsRef.current.selectedFruitId === f.data.id;
        const hov = state3D.hovered === f;
        const mult = sel ? 1.35 : hov ? 1.22 : f.dimmed ? 0.65 : 1.0;
        f.group.scale.lerp(new THREE.Vector3(mult, mult, mult), 0.14);
        f.group.rotation.z = Math.sin(t * 1.45 + f.phase) * 0.055;
        f.group.position.y = f.baseY + Math.sin(t * 1.5 + f.phase) * 0.024;
      });

      // Fireflies
      const attr = fireflies.geometry.attributes.position;
      for (let i = 0; i < attr.count; i++) {
        let y = attr.getY(i) + 0.004;
        let x = attr.getX(i) + Math.sin(t * 0.7 + i) * 0.003;
        if (y > 7.4) y = 0.4;
        attr.setXY(i, x, y);
      }
      attr.needsUpdate = true;

      if (propsRef.current.activeView === 'tree' && !state3D.dragging && hitsList.length > 0) {
        state3D.raycaster.setFromCamera(state3D.pointer, camera);
        const hits = state3D.raycaster.intersectObjects(hitsList, false);
        if (hits.length > 0) {
          const fid = hits[0].object.userData.fruitId;
          const entry = state3D.fruits.find((e) => e.data.id === fid);
          state3D.hovered = entry;
          box.classList.add('hovering-fruit');
          const proj = entry.group.position.clone().project(camera);
          const rect = box.getBoundingClientRect();
          setTooltip({
            visible: true,
            x: (proj.x * 0.5 + 0.5) * rect.width,
            y: (-proj.y * 0.5 + 0.5) * rect.height,
            code: `${entry.data.course} · ${entry.data.duration}m`,
            title: entry.data.title,
          });
        } else if (state3D.hovered) {
          state3D.hovered = null;
          box.classList.remove('hovering-fruit');
          setTooltip((prev) => (prev.visible ? { ...prev, visible: false } : prev));
        }
      }

      renderer.render(scene, camera);
    };
    loop();

    return () => {
      cancelAnimationFrame(raf);
      dom.removeEventListener('pointerdown', onDown);
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
      dom.removeEventListener('wheel', onWheel);
      window.removeEventListener('resize', onResize);
      renderer.dispose();
      if (dom.parentNode === box) box.removeChild(dom);
    };
  }, []);

  // Sync fruits onto the 3D tree whenever fruits or branchFilter change
  useEffect(() => {
    const w = worldRef.current;
    if (!w) return;
    while (w.fruitGroupRoot.children.length > 0) {
      w.fruitGroupRoot.remove(w.fruitGroupRoot.children[0]);
    }
    w.fruits = [];

    const list = fruits.length > 0 ? fruits : [
      { id: 'seed_0', num: '01', species: 'Focus Seed', semKey: 'Y3S1', semLabel: 'Active', course: 'StartSmart', title: 'Complete a 2m Seed to Harvest', duration: 2, xp: 25, date: 'Today', steps: ['Click Start in the dock to grow your first glowing fruit.'] },
    ];

    const lathePts = [
      new THREE.Vector2(0, -0.32), new THREE.Vector2(0.08, -0.22), new THREE.Vector2(0.2, -0.06),
      new THREE.Vector2(0.22, 0.04), new THREE.Vector2(0.16, 0.18), new THREE.Vector2(0.08, 0.28), new THREE.Vector2(0, 0.32),
    ];
    const podGeom = new THREE.LatheGeometry(lathePts, 18);

    list.forEach((data, idx) => {
      const anc = w.anchors[idx % w.anchors.length];
      const ang = idx * 1.9;
      const pos = new THREE.Vector3(
        anc.x + Math.cos(ang) * 0.55,
        anc.y - 0.36 - (idx % 3) * 0.14,
        anc.z + Math.sin(ang) * 0.55
      );
      const group = new THREE.Group();
      group.position.copy(pos);

      const bodyMat = new THREE.MeshStandardMaterial({
        color: 0xe69517, emissive: 0xffa010, emissiveIntensity: isMorning ? 0.25 : 0.65, roughness: 0.22,
      });
      group.add(new THREE.Mesh(podGeom, bodyMat));

      const coreMat = new THREE.MeshBasicMaterial({ color: 0xfffbe6, transparent: true, opacity: isMorning ? 0.25 : 0.95 });
      const core = new THREE.Mesh(new THREE.SphereGeometry(0.1, 12, 10), coreMat);
      core.scale.set(1, 1.25, 1);
      group.add(core);

      const haloMat = new THREE.SpriteMaterial({
        map: makeGlowTexture('#ffd166', true), transparent: true, opacity: isMorning ? 0.24 : 0.9,
        blending: THREE.AdditiveBlending, depthWrite: false,
      });
      const halo = new THREE.Sprite(haloMat);
      halo.scale.set(1.45, 1.65, 1);
      group.add(halo);

      const hit = new THREE.Mesh(new THREE.SphereGeometry(0.45, 8, 8), new THREE.MeshBasicMaterial({ visible: false }));
      hit.userData.fruitId = data.id;
      group.add(hit);

      w.fruitGroupRoot.add(group);
      const dimmed = branchFilter !== 'all' && data.semKey !== branchFilter && data.course !== branchFilter;
      w.fruits.push({ data, group, bodyMat, coreMat, haloMat, hit, baseY: pos.y, phase: idx * 0.85, dimmed });
    });
  }, [fruits, branchFilter, isMorning]);

  // Sync Night <-> Morning 3D atmosphere
  useEffect(() => {
    const w = worldRef.current;
    if (!w) return;
    const cAttr = w.blossomPoints.geometry.attributes.color;
    const src = isMorning ? w.dayColors : w.nightColors;
    for (let i = 0; i < cAttr.array.length; i++) cAttr.array[i] = src[i];
    cAttr.needsUpdate = true;

    w.blossomPoints.material.blending = isMorning ? THREE.NormalBlending : THREE.AdditiveBlending;
    w.blossomPoints.material.size = isMorning ? 0.45 : 0.34;
    w.blossomPoints.material.needsUpdate = true;
    w.lights.hemi.intensity = isMorning ? 1.2 : 0.55;
    w.lights.key.intensity = isMorning ? 1.5 : 0.95;
    w.lights.canopyGlow.intensity = isMorning ? 0.15 : 1.35;
    w.groundMossMat.color.setHex(isMorning ? 0x4b7040 : 0x2e3624);
    w.moonSprite.visible = !isMorning;
    w.fireflies.material.opacity = isMorning ? 0.45 : 0.82;
    w.mushroomMats.forEach((m) => { m.emissiveIntensity = isMorning ? 0.12 : 1.2; });
  }, [isMorning]);

  // Camera commands (zoomIn / zoomOut / reset)
  useEffect(() => {
    const w = worldRef.current;
    if (!w || !cameraCmd) return;
    if (cameraCmd.type === 'zoomIn') w.targetRadius = Math.max(4.8, w.targetRadius - 1.5);
    if (cameraCmd.type === 'zoomOut') w.targetRadius = Math.min(15.5, w.targetRadius + 1.5);
    if (cameraCmd.type === 'reset') {
      w.targetLookAt.set(0, 2.75, 0);
      w.targetRadius = 11.2;
      w.targetTheta = 0.28;
      w.targetPhi = 1.32;
    }
  }, [cameraCmd]);

  return (
    <>
      <div className="world-stage">
        <div className="night-backdrop" />
        <div className="meadow-backdrop" />
        <div id="treeCanvasContainer" ref={containerRef} />
      </div>
      <div
        className={`fruit-tooltip ${tooltip.visible && activeView === 'tree' ? 'visible' : ''}`}
        style={{ left: tooltip.x, top: tooltip.y }}
      >
        <div className="tt-code">{tooltip.code}</div>
        <div className="tt-title">{tooltip.title}</div>
      </div>
    </>
  );
}
