/**
 * CineBook 5D Visual Effects:
 * - Three.js Ambient Depth Particle Starfield
 * - Interactive Spotlight Cursor
 * - 3D Card Tilt on Mouse Movement
 * - GSAP Scroll-Triggered Reveals & Hero Parallax
 */

import { State } from './state.js';
 
let threeInitialized = false;
let animFrameId = null;

export function isMotionReduced() {
  return State.reducedMotion || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

export function init5DBackground() {
  if (threeInitialized || isMotionReduced() || typeof window.THREE === 'undefined') {
    return;
  }

  const canvas = document.getElementById('bg-5d-canvas');
  if (!canvas) return;

  try {
    const THREE = window.THREE;
    const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: false, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
    renderer.setSize(window.innerWidth, window.innerHeight);

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(60, window.innerWidth / window.innerHeight, 0.1, 100);
    camera.position.z = 18;

    const count = 90;
    const positions = new Float32Array(count * 3);
    const colors = new Float32Array(count * 3);
    const palette = [
      new THREE.Color('#38bdf8'),
      new THREE.Color('#8b5cf6'),
      new THREE.Color('#ec4899'),
      new THREE.Color('#6366f1'),
    ];

    for (let i = 0; i < count; i++) {
      positions[i * 3] = (Math.random() - 0.5) * 34;
      positions[i * 3 + 1] = (Math.random() - 0.5) * 24;
      positions[i * 3 + 2] = (Math.random() - 0.5) * 22;
      const c = palette[i % palette.length];
      colors[i * 3] = c.r;
      colors[i * 3 + 1] = c.g;
      colors[i * 3 + 2] = c.b;
    }

    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    geometry.setAttribute('color', new THREE.BufferAttribute(colors, 3));

    const material = new THREE.PointsMaterial({
      size: 0.12,
      vertexColors: true,
      transparent: true,
      opacity: 0.72,
    });

    const particles = new THREE.Points(geometry, material);
    scene.add(particles);

    let mouseX = 0;
    let mouseY = 0;
    window.addEventListener('pointermove', (e) => {
      mouseX = (e.clientX / window.innerWidth - 0.5) * 1.4;
      mouseY = (e.clientY / window.innerHeight - 0.5) * 1.4;
    }, { passive: true });

    window.addEventListener('resize', () => {
      camera.aspect = window.innerWidth / window.innerHeight;
      camera.updateProjectionMatrix();
      renderer.setSize(window.innerWidth, window.innerHeight);
    });

    threeInitialized = true;
    let lastFrame = 0;
    const renderLoop = (now = 0) => {
      if (isMotionReduced()) {
        renderer.clear();
        return;
      }
      if (!document.hidden && now - lastFrame > 33) {
        lastFrame = now;
        particles.rotation.y += 0.0012;
        particles.rotation.x += 0.0005;
        camera.position.x += (mouseX - camera.position.x) * 0.04;
        camera.position.y += (-mouseY - camera.position.y) * 0.04;
        renderer.render(scene, camera);
      }
      animFrameId = requestAnimationFrame(renderLoop);
    };
    renderLoop();
  } catch (e) {
    console.warn('WebGL 5D background skipped:', e.message);
  }
}

export function initSpotlightCursor() {
  const spot = document.getElementById('cursor-spotlight');
  if (!spot || window.matchMedia('(pointer: coarse)').matches) return;

  window.addEventListener('pointermove', (e) => {
    if (isMotionReduced()) return;
    document.body.classList.add('has-pointer');
    spot.style.left = `${e.clientX}px`;
    spot.style.top = `${e.clientY}px`;
  }, { passive: true });
}

export function bind3DTiltCards(root = document) {
  if (isMotionReduced() || window.matchMedia('(pointer: coarse)').matches) return;

  root.querySelectorAll('.tilt-3d').forEach((card) => {
    if (card.dataset.tiltBound === '1') return;
    card.dataset.tiltBound = '1';

    card.addEventListener('pointermove', (e) => {
      if (card.classList.contains('is-flipped')) return;
      const rect = card.getBoundingClientRect();
      const x = (e.clientX - rect.left) / rect.width;
      const y = (e.clientY - rect.top) / rect.height;
      const rotateY = (x - 0.5) * 12;
      const rotateX = (0.5 - y) * 12;

      card.style.transform = `perspective(1100px) rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) translateZ(6px)`;
      card.style.setProperty('--mx', `${(x * 100).toFixed(1)}%`);
      card.style.setProperty('--my', `${(y * 100).toFixed(1)}%`);
    });

    card.addEventListener('pointerleave', () => {
      card.style.transform = '';
    });
  });
}

export function runSectionReveals(root = document) {
  bind3DTiltCards(root);
  if (isMotionReduced() || typeof window.gsap === 'undefined') return;

  const gsap = window.gsap;
  if (window.ScrollTrigger) {
    gsap.registerPlugin(window.ScrollTrigger);
  }

  root.querySelectorAll('.reveal-section').forEach((sec) => {
    if (sec.dataset.revealed === '1') return;
    sec.dataset.revealed = '1';

    gsap.from(sec, {
      y: 16,
      duration: 0.48,
      ease: 'power2.out',
      clearProps: 'transform',
      scrollTrigger: window.ScrollTrigger
        ? { trigger: sec, start: 'top 94%', once: true }
        : undefined,
    });
  });

  if (window.ScrollTrigger) {
    window.ScrollTrigger.refresh();
  }
}
