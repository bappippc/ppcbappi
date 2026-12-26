// Super Guppy example: every frame is a pure function of t (seconds).
(function () {
  const W = 1080, H = 1920, T = THREE;
  const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
  const lerp = (a, b, k) => a + (b - a) * k;
  const ease = (k) => { k = clamp(k); return k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2; };
  const seg = (t, a, d) => clamp((t - a) / d);
  const canvas = document.getElementById('gl');
  const R = new T.WebGLRenderer({ canvas, antialias: true, preserveDrawingBuffer: true });
  R.setPixelRatio(1); R.setSize(W, H, false);
  R.shadowMap.enabled = true; R.shadowMap.type = T.PCFSoftShadowMap;
  R.toneMapping = T.ACESFilmicToneMapping; R.toneMappingExposure = 0.98;
  R.autoClear = false;
  const cam = new T.PerspectiveCamera(38, W / H, 0.5, 900);
  const scene = new T.Scene();

  // ---- background: rays from the camera onto a cloud deck far below
  const bgMat = new T.ShaderMaterial({
    depthTest: false, depthWrite: false,
    uniforms: { inv: { value: new T.Matrix4() }, cp: { value: new T.Vector3() }, time: { value: 0 }, mode: { value: 0 } },
    vertexShader: 'varying vec2 p; void main(){ p=position.xy; gl_Position=vec4(position.xy,0.,1.); }',
    fragmentShader: `precision highp float; varying vec2 p; uniform mat4 inv; uniform vec3 cp; uniform float time; uniform float mode;
      float h(vec2 q){ q=fract(q*vec2(123.34,456.21)); q+=dot(q,q+45.32); return fract(q.x*q.y); }
      float n(vec2 q){ vec2 i=floor(q),f=fract(q); f=f*f*f*(f*(f*6.-15.)+10.); return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+vec2(1,1)),f.x),f.y); }
      float fb(vec2 q){ float a=.5,s=0.; for(int i=0;i<6;i++){ s+=a*n(q); q=mat2(1.6,1.2,-1.2,1.6)*q+3.1; a*=.5; } return s; }
      float cl(vec2 q){ vec2 w=vec2(fb(q*.8),fb(q*.8+7.7)); return fb(q+w*1.1); }
      void main(){
        vec4 v=inv*vec4(p,1.,1.); vec3 d=normalize(v.xyz/v.w-cp); vec3 c;
        vec3 sky=mix(vec3(.86,.91,.95),vec3(.30,.50,.74),smoothstep(0.,.7,d.y));
        if(mode>1.5){                                   // the apron
          vec3 air=mix(vec3(.88,.91,.92),vec3(.36,.58,.82),smoothstep(0.,.42,d.y));
          vec2 g=d.xz/max(d.y+.12,.05)*.9+time*.02; float a=cl(g), b=cl(g+vec2(.1,.13));
          c=mix(air,mix(vec3(.74,.79,.86),vec3(1.),clamp(.6+(a-b)*3.,0.,1.)),smoothstep(.46,.66,a)*smoothstep(.0,.12,d.y));
        } else if(mode>.5){                             // scan view
          c=mix(vec3(.030,.006,.12),vec3(.11,.03,.30),fb(p*2.+time*.05));
        } else if(d.y>-.015){ c=sky; }
        else {
          float s=(cp.y+75.)/-d.y; vec2 g=(cp.xz+d.xz*s)*.0145+vec2(time*.16,0.);
          float a=cl(g), b=cl(g+vec2(.10,.13));
          float dens=smoothstep(.40,.60,a);
          float lit=clamp(.62+(a-b)*3.2,0.,1.);
          vec3 cloud=mix(vec3(.47,.55,.70),vec3(.99,.97,.93),lit);
          float r=fb(g*3.4+11.); float r2=fb(g*3.4+11.+vec2(.10,.13));
          vec3 land=mix(vec3(.10,.22,.40),vec3(.24,.42,.62),smoothstep(.3,.7,r))*clamp(1.+(r-r2)*2.6,.55,1.5); land=mix(land,vec3(.78,.86,.94)*clamp(.9+(r-r2)*2.,.6,1.1),smoothstep(.56,.66,r));
          c=mix(land,cloud,dens);
          c=mix(c,vec3(.86,.91,.95),smoothstep(260.,900.,s));
        }
        gl_FragColor=vec4(c,1.);
      }` });
  const bgScene = new T.Scene(), bgCam = new T.Camera();
  const quad = new T.Mesh(new T.PlaneGeometry(2, 2), bgMat); quad.frustumCulled = false; bgScene.add(quad);

  // ---- light
  const sun = new T.DirectionalLight(0xffe9cf, 3.3); sun.position.set(30, 58, 30); sun.castShadow = true;
  sun.shadow.mapSize.set(2048, 2048); Object.assign(sun.shadow.camera, { left: -34, right: 34, top: 34, bottom: -34, near: 1, far: 160 }); sun.shadow.bias = -0.0008; sun.shadow.radius = 5; sun.shadow.normalBias = 0.06;
  const hemi = new T.HemisphereLight(0xdfe4e6, 0x9a8a72, 0.95);
  scene.add(sun, hemi);
  const lamp = new T.PointLight(0xffdca8, 0, 40, 1.2); lamp.position.set(2, 3.6, 7); scene.add(lamp);

  { const es = new T.Scene(), g = new T.SphereGeometry(50, 48, 32), c = document.createElement('canvas'); c.width = 512; c.height = 256; const x = c.getContext('2d'), gr = x.createLinearGradient(0, 0, 0, 256);
    [[0, '#3f74b4'], [0.3, '#8db7de'], [0.47, '#f4f6f5'], [0.5, '#d9d2c4'], [0.53, '#82786a'], [1, '#4b443b']].forEach((q) => gr.addColorStop(...q)); x.fillStyle = gr; x.fillRect(0, 0, 512, 256);
    x.fillStyle = 'rgba(255,255,255,.75)'; [[60, 80, 60, 12], [190, 60, 80, 14], [330, 90, 70, 10], [440, 55, 50, 12]].forEach((q) => { x.beginPath(); x.ellipse(q[0], q[1], q[2], q[3], 0, 0, 7); x.fill(); });
    const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; es.add(new T.Mesh(g, new T.MeshBasicMaterial({ map: t, side: T.BackSide })));
    const sp = new T.Mesh(new T.SphereGeometry(4, 16, 12), new T.MeshBasicMaterial({ color: new T.Color(30, 26, 20) })); sp.position.set(26, 30, 20); es.add(sp);
    scene.environment = new T.PMREMGenerator(R).fromScene(es, 0.02).texture; }

  // ---- metal skin with panel lines
  const seeded = (s) => () => (s = (s * 16807) % 2147483647) / 2147483647;
  function skinTex(kind) {                              // kind: colour, bump or rough, all drawn from the same layout
    const Z = 2048, c = document.createElement('canvas'); c.width = c.height = Z; const x = c.getContext('2d'), rnd = seeded(7), col = kind === 'colour', bump = kind === 'bump';
    x.fillStyle = col ? '#f2f4f5' : bump ? '#a0a0a0' : '#8a8a8a'; x.fillRect(0, 0, Z, Z); const P = 256, n = Z / P;
    for (let i = 0; i < n; i++) for (let j = 0; j < n; j++) { const v = rnd(), split = rnd() > 0.5, g = col ? 222 + v * 33 : bump ? 160 : 95 + v * 85; x.fillStyle = `rgb(${g},${g},${col ? g + 2 : g})`; x.fillRect(i * P, j * P, P, P);
      if (split) { const g2 = g * (0.95 + rnd() * 0.05); x.fillStyle = `rgb(${g2},${g2},${g2})`; x.fillRect(i * P, j * P, P / 2, P); } }
    if (!bump) for (let i = 0; i < 520; i++) { const px = rnd() * Z, py = rnd() * Z, l = 40 + rnd() * 330, w = 1 + rnd() * 5; const g = x.createLinearGradient(px, 0, px + l, 0); g.addColorStop(0, `rgba(58,48,38,${0.05 + rnd() * 0.13})`); g.addColorStop(1, 'rgba(58,48,38,0)'); x.fillStyle = g; x.fillRect(px, py, l, w); }
    if (!bump) for (let i = 0; i < 90; i++) { const px = rnd() * Z, py = rnd() * Z, q = 30 + rnd() * 170, g = x.createRadialGradient(px, py, 0, px, py, q); g.addColorStop(0, `rgba(70,62,52,${0.03 + rnd() * 0.07})`); g.addColorStop(1, 'rgba(70,62,52,0)'); x.fillStyle = g; x.fillRect(px - q, py - q, 2 * q, 2 * q); }
    const line = bump ? '#202020' : col ? 'rgba(38,42,50,.72)' : 'rgba(210,210,210,.6)';
    for (let i = 0; i <= n; i++) { x.fillStyle = line; x.fillRect(i * P - 2, 0, 4, Z); x.fillRect(0, i * P - 2, Z, 4); if (col) { x.fillStyle = 'rgba(255,255,255,.8)'; x.fillRect(i * P + 2, 0, 2, Z); x.fillRect(0, i * P + 2, Z, 2); } }
    x.fillStyle = bump ? '#f0f0f0' : col ? 'rgba(60,64,72,.55)' : 'rgba(60,60,60,.5)';
    for (let i = 0; i < n; i++) for (let k = 0; k < Z; k += 16) for (const o of [10, P - 10]) { x.beginPath(); x.arc(i * P + o, k + 8, 2.1, 0, 7); x.fill(); x.beginPath(); x.arc(k + 8, i * P + o, 2.1, 0, 7); x.fill(); }
    const r2 = seeded(21); for (let i = 0; i < 16; i++) { const px = r2() * Z, py = r2() * Z, w = 40 + r2() * 60, h = 26 + r2() * 40; x.strokeStyle = line; x.lineWidth = 3; x.strokeRect(px, py, w, h); }
    const t = new T.CanvasTexture(c); t.wrapS = t.wrapT = T.RepeatWrapping; if (col) t.colorSpace = T.SRGBColorSpace; t.anisotropy = 8; return t;
  }
  const tex = skinTex('colour'), texB = skinTex('bump'), texR = skinTex('rough');
  const M = (o) => new T.MeshStandardMaterial(Object.assign({ roughness: 0.5, metalness: 0.15 }, o));
  const skin = M({ color: 0xc4c9cf, map: tex, bumpMap: texB, bumpScale: 1.6, roughnessMap: texR, roughness: 0.78, metalness: 0.62 }), skinIn = M({ color: 0x59636f, side: T.BackSide, roughness: 0.9 });
  const blue = M({ color: 0x174f94, roughness: 0.32, bumpMap: texB, bumpScale: 1 }), dark = M({ color: 0x141a22, roughness: 0.15, metalness: 0.5 });
  const white = M({ color: 0xece9e2, map: tex, bumpMap: texB, bumpScale: 1.5, roughness: 0.42, metalness: 0.05 }), black = M({ color: 0x1b1d22 }), rib = M({ color: 0xd9a441, roughness: 0.6 }), copper = M({ color: 0xa8683a, metalness: 0.6, roughness: 0.35 });
  const tyre = M({ color: 0x20232a, roughness: 0.9 });

  // ---- fuselage: two lobes, a small one below and the huge bulge above
  const smooth = (a, b, x) => { const k = clamp((x - a) / (b - a)); return k * k * (3 - 2 * k); };
  let SLIM = false;
  function lobes(x) {
    let r = 1.95, cy = -2.5;
    if (x > 15.5) { const k = clamp((x - 15.5) / 6.5); r = 1.95 * Math.sqrt(Math.max(0, 1 - k * k)) + 0.02; cy = -2.5 - 0.35 * k * k; }
    if (x < -8) { const k = clamp((-8 - x) / 15); r = lerp(1.95, 0.28, Math.pow(k, 1.2)); cy = lerp(-2.5, 0.9, Math.pow(k, 1.15)); }
    let g = x > 10.5 ? 1 - smooth(10.5, 17.6, x) : 1;
    let B = lerp(r, 4.05, g), by = lerp(cy, 1.15, g);
    if (x < -6) { const k = clamp((-6 - x) / 17); B = lerp(4.05, 0.32, Math.pow(k, 1.25)); by = lerp(1.15, 1.35, k); }
    if (SLIM) { B = r; by = cy; }
    return { r, cy, B, by };
  }
  function radial(L, th) {
    const yc = L.B > L.r + 0.02 ? clamp((L.by - L.B + L.cy + L.r) / 2, L.cy - L.r * 0.9, L.cy + L.r * 0.9) : L.cy;
    const dy = Math.sin(th), hit = (cy, r) => { const o = yc - cy, b = o * dy, q = b * b - (o * o - r * r); return q < 0 ? 0 : -b + Math.sqrt(q); };
    const a = hit(L.cy, L.r), b = hit(L.by, L.B), k = 0.25, m = Math.max(a, b), d = Math.max(k - Math.abs(a - b), 0) / k;
    return [Math.max(m + d * d * k * 0.25, 0.01), yc];
  }
  function loft(...a) {
    const g = loft1(...a); SLIM = true; const q = loft1(...a); SLIM = false;
    g.morphAttributes.position = [q.attributes.position]; g.morphAttributes.normal = [q.attributes.normal]; return g;
  }
  function loft1(x0, x1, t0, t1, off = 0, nx = 60, nt = 72) {
    const pos = [], uv = [], idx = [];
    for (let i = 0; i <= nx; i++) { const x = lerp(x0, x1, i / nx), L = lobes(x);
      for (let j = 0; j <= nt; j++) { const th = lerp(t0, t1, j / nt), [d, yc] = radial(L, th);
        pos.push(x, yc + (d + off) * Math.sin(th), (d + off) * Math.cos(th)); uv.push(x / 14, th / 3.2); } }
    for (let i = 0; i < nx; i++) for (let j = 0; j < nt; j++) { const a = i * (nt + 1) + j, b = a + nt + 1; idx.push(a, b, a + 1, b, b + 1, a + 1); }
    const g = new T.BufferGeometry(); g.setAttribute('position', new T.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new T.Float32BufferAttribute(uv, 2)); g.setIndex(idx); g.computeVertexNormals(); return g;
  }
  const mesh = (g, m, parent, cast = true) => { const o = new T.Mesh(g, m); o.castShadow = cast; o.receiveShadow = true; parent.add(o); return o; };
  const hull = (g, parent) => { mesh(g, skin, parent); mesh(g, skinIn, parent, false); };
  const plane = new T.Group(); scene.add(plane);
  const CUT = 10.3, P0 = -6.4, P1 = 9.2, TA = -0.30, TB = 1.45, PI = Math.PI;
  const rear = new T.Group(), nose = new T.Group(), door = new T.Group(); plane.add(rear, nose, door);
  hull(loft(-23, P0, -PI, PI, 0, 60, 110), rear);
  hull(loft(P0, P1, TB, TA + 2 * PI, 0, 30, 90), rear);
  hull(loft(P1, CUT, -PI, PI, 0, 4, 110), rear);
  // panel, hinged along its top edge
  const topR = radial(lobes(2), TB), hy = topR[1] + topR[0] * Math.sin(TB), hz = topR[0] * Math.cos(TB);
  door.position.set(0, hy, hz); const doorIn = new T.Group(); doorIn.position.set(0, -hy, -hz); door.add(doorIn);
  hull(loft(P0, P1, TA, TB, 0, 30, 40), doorIn);
  // nose, hinged on the far side
  nose.position.set(CUT, 0, -4.05); const noseIn = new T.Group(); noseIn.position.set(-CUT, 0, 4.05); nose.add(noseIn);
  hull(loft(CUT, 22, -PI, PI, 0, 80, 110), noseIn);
  for (const [a, b] of [[0.42, 0.78], [0.86, 1.2], [1.28, 1.86], [1.94, 2.28], [2.36, 2.72]]) mesh(loft(17.3, 18.7, a, b, 0.035, 8, 8), dark, noseIn, false);
  mesh(loft(21.2, 21.98, -PI, PI, 0.02, 12, 40), black, noseIn, false);
  // cheat line, both sides
  const stripe = (x0, x1, a, b, g) => { mesh(loft(x0, x1, a, b, 0.03, 60, 4), blue, g, false); mesh(loft(x0, x1, PI - b, PI - a, 0.03, 60, 4), blue, g, false); };
  stripe(CUT, 21, -0.62, -0.40, noseIn); stripe(-21, CUT, -0.62, -0.40, rear);
  // ribs and floor inside
  for (let x = P0 + 0.1; x <= P1; x += 2.2) { const g = loft(x, x + 0.3, TB, TA + 2 * PI, -0.12, 1, 80); const m = mesh(g, rib, rear, false); m.material.side = T.DoubleSide; }
  const rimPts = []; { const L0 = P0, L1 = P1, p = (x, th) => { const [d, y] = radial(lobes(x), th); return new T.Vector3(x, y + d * Math.sin(th), d * Math.cos(th)); };
    for (let i = 0; i <= 20; i++) rimPts.push(p(lerp(L0, L1, i / 20), TA)); for (let i = 1; i <= 24; i++) rimPts.push(p(L1, lerp(TA, TB, i / 24)));
    for (let i = 1; i <= 20; i++) rimPts.push(p(lerp(L1, L0, i / 20), TB)); for (let i = 1; i < 24; i++) rimPts.push(p(L0, lerp(TB, TA, i / 24))); }
  const rim = mesh(new T.TubeGeometry(new T.CatmullRomCurve3(rimPts, true, 'catmullrom', 0.1), 220, 0.13, 8, true), rib, rear, false);
  const lip = (x, par) => { const pts = []; for (let j = 0; j < 90; j++) { const th = -PI + j / 90 * 2 * PI, [d, y] = radial(lobes(x), th); pts.push(new T.Vector3(x, y + (d - 0.1) * Math.sin(th), (d - 0.1) * Math.cos(th))); } return mesh(new T.TubeGeometry(new T.CatmullRomCurve3(pts, true), 180, 0.14, 8, true), rib, par, false); };
  const lips = [lip(CUT, rear), lip(CUT + 0.05, noseIn)];
  const floor = mesh(new T.BoxGeometry(17, 0.18, 4.6), M({ color: 0x6d7681 }), rear); floor.position.set(1.6, -2.35, 0);

  // ---- printed names (the font arrives a moment after the page, so they are painted on the first draw that has it)
  const NAME = window.BRAND || 'আপনার চ্যানেল', prints = [];
  function decal(txt, color, w = 1024, h = 192, size = 130) { const c = document.createElement('canvas'); c.width = w; c.height = h; const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; t.anisotropy = 8;
    prints.push(() => { const x = c.getContext('2d'); x.clearRect(0, 0, w, h); x.font = `700 ${size}px "Hind Siliguri"`; x.fillStyle = color; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(txt, w / 2, h / 2 + 8); t.needsUpdate = true; });
    return M({ map: t, transparent: true, roughness: 0.45, polygonOffset: true, polygonOffsetFactor: -2 }); }
  const unitUV = (g, nx, nt) => { const u = g.attributes.uv; for (let i = 0; i <= nx; i++) for (let j = 0; j <= nt; j++) u.setXY(i * (nt + 1) + j, i / nx, j / nt); return g; };
  document.fonts.load('700 100px "Hind Siliguri"', NAME);
  const label = mesh(unitUV(loft(-6.2, 6.8, 0.02, 0.50, 0.06, 40, 16), 40, 16), decal(NAME, '#174f94'), doorIn, false);
  mesh(loft(18.75, 21.2, 0.95, 2.19, 0.03, 12, 20), black, noseIn, false);                              // anti-glare panel
  for (let x = -13; x < 15; x += 1.35) if (Math.abs(x + 8.75) > 1.6) { const inNose = x > CUT; for (const [a, b] of [[-0.02, 0.24], [PI - 0.24, PI + 0.02]]) { const w = mesh(loft(x, x + 0.55, a - 0.36, b - 0.36, 0.04, 3, 5), dark, inNose ? noseIn : rear, false); w.userData.win = 1; } }
  for (const [x, h] of [[13.5, 1.1], [-3, 0.9], [2.5, 1.3]]) { const a = mesh(new T.CylinderGeometry(0.03, 0.07, h, 6), black, x > CUT ? noseIn : rear); a.position.set(x, -4.55 - h / 2, 0); }

  // ---- wings, tail
  function wing(root, tip, span, sweep, thick, dih) {   // built towards +z
    const N = 14, S = 10, pos = [], idx = [], uv = [];
    for (let s = 0; s <= S; s++) { const k = s / S, c = lerp(root, tip, k), z = span * k, y = dih * k, x0 = -sweep * k;
      for (let i = 0; i < 2 * N; i++) { const a = i / (2 * N) * 2 * PI, u = (1 - Math.cos(a)) / 2, y1 = Math.sin(a) * thick * c * Math.pow(1 - u, 0.6) * 0.9; pos.push(x0 + c * (0.35 - u), y + y1, z); uv.push(u * c / 9, z / 9); } }
    const n = 2 * N; for (let s = 0; s < S; s++) for (let i = 0; i < n; i++) { const a = s * n + i, b = s * n + (i + 1) % n; idx.push(a, a + n, b, b, a + n, b + n); }
    for (let i = 1; i < n - 1; i++) { const o = S * n; idx.push(o, o + i + 1, o + i); }
    const g = new T.BufferGeometry(); g.setAttribute('position', new T.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new T.Float32BufferAttribute(uv, 2)); g.setIndex(idx); g.computeVertexNormals(); return g;
  }
  const skin2 = skin.clone(); skin2.side = T.DoubleSide;
  const wings = new T.Group(); plane.add(wings);
  const props = [], blurs = [];
  for (const s of [1, -1]) {
    const w = mesh(wing(6.2, 2.3, 23.6, 1.6, 0.075, 1.7), skin2, wings); w.position.set(1.5, -3.3, 0); w.scale.z = s;
    const h = mesh(wing(3.6, 1.7, 8.2, 0.9, 0.06, 0.2), skin2, wings); h.position.set(-20.2, 1.5, 0); h.scale.z = s;
    for (const [z, x] of [[7.6, 4.6], [14.2, 4.0]]) {
      const e = new T.Group(); e.position.set(x, -3.3 + 1.7 * z / 23.6 - 0.12, s * z); wings.add(e);
      const b = mesh(new T.CapsuleGeometry(0.78, 4.4, 10, 28), skin, e); b.rotation.z = PI / 2; b.position.x = -0.8;
      const ring = mesh(new T.CylinderGeometry(0.80, 0.80, 0.5, 28), blue, e); ring.rotation.z = PI / 2; ring.position.x = 1.35;
      const sp = mesh(new T.SphereGeometry(0.42, 20, 14), black, e); sp.scale.x = 1.7; sp.position.x = 2.25;
      const lipIn = mesh(new T.TorusGeometry(0.6, 0.16, 10, 28), M({ color: 0xd6d9dc, metalness: 0.95, roughness: 0.18 }), e); lipIn.rotation.y = PI / 2; lipIn.position.x = 1.72; const hole = mesh(new T.CircleGeometry(0.6, 24), M({ color: 0x08090b }), e, false); hole.rotation.y = PI / 2; hole.position.x = 1.7;
      for (const q of [-1, 1]) { const ex = mesh(new T.CylinderGeometry(0.17, 0.2, 1.1, 14), copper, e); ex.rotation.z = PI / 2 + 0.2; ex.position.set(-1.2, -0.5, 0.55 * q); const so = mesh(new T.CylinderGeometry(0.13, 0.13, 1.12, 12), black, e); so.rotation.z = PI / 2 + 0.2; so.position.set(-1.22, -0.5, 0.55 * q); }
      for (const q of [-2.4, -0.9, 0.5]) { const bd = mesh(new T.TorusGeometry(0.785, 0.02, 6, 32), black, e, false); bd.rotation.y = PI / 2; bd.position.x = q; }
      const blur = new T.Mesh(new T.RingGeometry(0.4, 2.25, 48), new T.MeshBasicMaterial({ color: 0x20242b, transparent: true, opacity: 0.2, side: T.DoubleSide, depthWrite: false })); blur.rotation.y = PI / 2; blur.position.x = 2.35; e.add(blur); blurs.push(blur);
      const p = new T.Group(); p.position.x = 2.3; e.add(p); props.push(p);
      for (let i = 0; i < 4; i++) { const bl = mesh(new T.BoxGeometry(0.07, 2.1, 0.32), black, p); bl.geometry.translate(0, 1.15, 0); bl.rotation.x = i * PI / 2; const tp = mesh(new T.BoxGeometry(0.08, 0.2, 0.33), rib, p); tp.geometry.translate(0, 2.12, 0); tp.rotation.x = i * PI / 2; }
    }
  }
  const fin = mesh(wing(6.4, 3.0, 8.6, 2.6, 0.05, 0), skin2, wings); fin.rotation.x = -PI / 2; fin.position.set(-18.6, 1.6, 0);
  const tail = [fin]; const rud = mesh(wing(6.5, 5.5, 1.9, 0.6, 0.053, 0), blue, wings); rud.material = blue.clone(); rud.material.side = T.DoubleSide; rud.rotation.x = -PI / 2; rud.position.set(-19.6, 4.9, 0); rud.scale.set(0.82, 1.06, 1); tail.push(rud); wings.children.filter((o) => o.isMesh && o.position.y === 1.5).forEach((o) => tail.push(o)); tail.forEach((o) => { o.userData.y = o.position.y; });
  for (const s of [1, -1]) { const nav = new T.Mesh(new T.SphereGeometry(0.2, 12, 10), new T.MeshBasicMaterial({ color: s > 0 ? 0x37ff7a : 0xff3b30 })); nav.position.set(0.5, -1.6, 23.6 * s); wings.add(nav);
    for (const [z0, z1] of [[2.6, 9.2], [9.6, 16.4], [16.8, 22.4]]) { const c = (z) => { const k = z / 23.6, ch = lerp(6.2, 2.3, k); return new T.Vector3(1.5 - 1.6 * k + ch * (0.35 - 0.72), -3.3 + 1.7 * k + ch * 0.031, z * s); }; mesh(new T.TubeGeometry(new T.LineCurve3(c(z0), c(z1)), 12, 0.035, 5), black, wings, false); } }
  // wheels (ground shot only)
  const gear = new T.Group(); plane.add(gear);
  for (const [x, z, y] of [[0.5, 7.6, -3], [0.5, -7.6, -3], [13, 0, -4]]) { const st = mesh(new T.CylinderGeometry(0.16, 0.16, 4, 10), white, gear); st.position.set(x, y - 1.2, z);
    for (const q of [-0.45, 0.45]) { const wh = mesh(new T.CylinderGeometry(0.85, 0.85, 0.5, 26), tyre, gear); wh.rotation.x = PI / 2; wh.position.set(x, -6.15, z + q); const hb = mesh(new T.CylinderGeometry(0.42, 0.42, 0.54, 20), white, gear); hb.rotation.x = PI / 2; hb.position.copy(wh.position); const cp = mesh(new T.CylinderGeometry(0.14, 0.14, 0.6, 12), black, gear); cp.rotation.x = PI / 2; cp.position.copy(wh.position); } const dr = mesh(new T.BoxGeometry(1.7, 1.5, 0.08), skin, gear); dr.position.set(x - 0.1, y - 1.15, z + 0.75); const sc = mesh(new T.CylinderGeometry(0.07, 0.07, 2.4, 8), black, gear); sc.rotation.z = 0.6; sc.position.set(x - 0.7, y - 1.5, z); }

  const steel0 = M({ color: 0xaab0b6, metalness: 0.85, roughness: 0.3 });
  // ---- the cargo: a rocket stage
  const rocket = new T.Group(); plane.add(rocket); const rc = (r0, r1, l, x, m) => { const o = mesh(new T.CylinderGeometry(r0, r1, l, 56), m, rocket); o.rotation.z = -PI / 2; o.position.x = x; return o; };
  rc(2.95, 2.95, 9.4, 1.6, white); rc(2.97, 2.97, 0.9, 5.4, black); rc(2.97, 2.97, 0.5, -1.2, black);
  rc(2.6, 2.95, 0.9, 6.75, white); const dome = mesh(new T.SphereGeometry(2.6, 48, 20, 0, 2 * PI, 0, PI / 2), copper, rocket); dome.rotation.z = -PI / 2; dome.scale.y = 0.35; dome.position.x = 7.2;
  rc(2.95, 1.7, 1.1, -3.65, black); const bell = rc(0.45, 1.25, 1.9, -5.0, copper); bell.material = copper.clone(); bell.material.side = T.DoubleSide;
  for (let i = 0; i < 4; i++) { const a = i * PI / 2 + PI / 4, o = mesh(new T.BoxGeometry(8.6, 0.14, 0.3), black, rocket); o.position.set(1.6, 3.0 * Math.sin(a), 3.0 * Math.cos(a)); o.rotation.x = -a; }
  for (let i = 0; i < 28; i++) { const a = i / 28 * 2 * PI, o = mesh(new T.BoxGeometry(0.8, 0.09, 0.2), white, rocket, false); o.position.set(-2.4, 2.98 * Math.sin(a), 2.98 * Math.cos(a)); o.rotation.x = -a; const q = o.clone(); q.position.x = 6.0; rocket.add(q); }
  for (let i = 0; i < 5; i++) { const o = mesh(new T.TorusGeometry(lerp(0.52, 1.24, i / 4), 0.045, 8, 36), steel0, rocket, false); o.rotation.y = PI / 2; o.position.x = lerp(-4.15, -5.92, i / 4); }
  for (const [y, z, l] of [[1.0, 2.86, 7.6], [0.7, 2.96, 7.6]]) { const o = mesh(new T.CylinderGeometry(0.07, 0.07, l, 8), steel0, rocket); o.rotation.z = PI / 2; o.position.set(1.8, y, z); }
  for (const sd of [1, -1]) { const g = new T.CylinderGeometry(2.99, 2.99, 5.6, 40, 1, true, -0.24, 0.48); g.rotateZ(PI / 2); const m = decal(NAME, '#15181d'); m.map.center.set(0.5, 0.5); m.map.rotation = -PI / 2; m.map.repeat.set(1, 1); const o = mesh(g, m, rocket, false); o.position.x = 2.1; o.userData.tag = 1; o.geometry.computeBoundingBox(); const bb = o.geometry.boundingBox; o.rotation.x = (Math.abs(bb.max.z) > 2.9 ? 0 : bb.max.y > 2.9 ? PI / 2 : bb.min.y < -2.9 ? -PI / 2 : PI) + (sd < 0 ? PI : 0); }
  rocket.position.y = 0.85;
  const cradle = []; for (const x of [-1.8, 4.6]) { const o = mesh(new T.BoxGeometry(0.6, 0.9, 4.4), rib, rocket); o.position.set(x, -2.95, 0); cradle.push(o); }

  // ---- glowing rings (measure the belly)
  const rings = []; for (let i = 0; i < 4; i++) { const g = new T.Group(); for (const [w, o] of [[0.09, 1], [0.24, 0.32], [0.55, 0.12]]) { const m = new T.Mesh(new T.TorusGeometry(1, w / 5, 10, 120), new T.MeshBasicMaterial({ color: w < 0.1 ? 0xffd08a : 0xff6b1a, transparent: true, opacity: o, blending: w < 0.1 ? T.NormalBlending : T.AdditiveBlending, depthWrite: false, toneMapped: false })); m.userData.o = o; g.add(m); } g.rotation.y = PI / 2; scene.add(g); rings.push(g); }

  // ---- wind: white streaks that slide past the hull
  const wind = [], wr = seeded(41), wmat = new T.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.75, depthWrite: false }); for (let i = 0; i < 90; i++) { const o = new T.Mesh(new T.CapsuleGeometry(0.035 + wr() * 0.035, 1.6 + wr() * 3.4, 3, 6), wmat); o.rotation.z = PI / 2; o.userData = { a: wr() * 2 * PI, d: 0.35 + wr() * 3.2, p: wr(), v: 0.8 + wr() * 0.5 }; scene.add(o); wind.push(o); }
  function blow(t, on) { for (const o of wind) { o.visible = on; if (!on) continue; const d = o.userData, x = 30 - 62 * ((d.p + t * d.v) % 1), L = lobes(clamp(x, -22.5, 21.5)), [q, yc] = radial(L, d.a), f = x > 21.5 ? 0.4 : 1; o.position.set(x, yc + (q * f + d.d) * Math.sin(d.a) + plane.position.y, (q * f + d.d) * Math.cos(d.a)); } }

  // ---- scan view materials
  const fres = (c, p, a, base) => new T.ShaderMaterial({ transparent: true, depthWrite: false, side: T.DoubleSide, blending: T.AdditiveBlending, uniforms: { c: { value: new T.Color(c) }, sweep: { value: 99 } },
    vertexShader: 'varying vec3 n,v; varying float wx; void main(){ vec4 m=modelViewMatrix*vec4(position,1.); wx=(modelMatrix*vec4(position,1.)).x; n=normalize(normalMatrix*normal); v=normalize(-m.xyz); gl_Position=projectionMatrix*m; }',
    fragmentShader: `varying vec3 n,v; varying float wx; uniform vec3 c; uniform float sweep; void main(){ float f=pow(1.-abs(dot(n,v)),${p.toFixed(1)}); float s=exp(-abs(wx-sweep)*1.6); gl_FragColor=vec4(c*(f+${base.toFixed(2)})+vec3(1.,.75,.3)*s*.5,${a.toFixed(2)}); }` });
  const xHull = fres('#3f7bff', 2.2, 0.75, 0.03);
  const xRocket = new T.ShaderMaterial({ uniforms: {}, side: T.DoubleSide, vertexShader: 'varying vec3 n,v; void main(){ vec4 m=modelViewMatrix*vec4(position,1.); n=normalize(normalMatrix*normal); v=normalize(-m.xyz); gl_Position=projectionMatrix*m; }',
    fragmentShader: 'varying vec3 n,v; void main(){ float f=abs(dot(n,v)); vec3 a=vec3(.62,.05,.36),b=vec3(1.,.42,.10),c=vec3(1.,.90,.45); gl_FragColor=vec4(f<.6?mix(a,b,f/.6):mix(b,c,(f-.6)/.4),1.); }' });
  const orig = new Map(); plane.traverse((o) => { if (o.isMesh) orig.set(o, o.material); });
  const inRocket = new Set(); rocket.traverse((o) => inRocket.add(o));
  let scanOn = null;
  function setScan(on) { if (on === scanOn) return; scanOn = on; for (const [o, m] of orig) { o.material = on ? (inRocket.has(o) ? xRocket : xHull) : m; o.renderOrder = on && !inRocket.has(o) ? 2 : 0; } }

  // ---- the apron
  const apron = new T.Group(); scene.add(apron);
  function noiseTex(Z, seed, fn) { const rnd = seeded(seed), G = 256, g = Array.from({ length: G * G }, rnd), c = document.createElement('canvas'); c.width = c.height = Z; const x = c.getContext('2d'), im = x.createImageData(Z, Z);
    const v = (u, w, f) => { const a = u * f, b = w * f, i = Math.floor(a), j = Math.floor(b), p = a - i, q = b - j, e = p * p * (3 - 2 * p), h = q * q * (3 - 2 * q), k = (m, n) => g[(((n % f) + f) % f) % G * G + (((m % f) + f) % f) % G]; return lerp(lerp(k(i, j), k(i + 1, j), e), lerp(k(i, j + 1), k(i + 1, j + 1), e), h); };
    for (let j = 0; j < Z; j++) for (let i = 0; i < Z; i++) { const u = i / Z, w = j / Z; let f = 0; [[4, .34], [9, .24], [21, .18], [52, .13], [128, .11]].forEach(([q, a]) => { f += a * v(u, w, q); }); const o = fn(f, g[(i * 7 + j * 131) % (G * G)]), k = (j * Z + i) * 4; im.data[k] = o[0]; im.data[k + 1] = o[1]; im.data[k + 2] = o[2]; im.data[k + 3] = 255; }
    x.putImageData(im, 0, 0); const t = new T.CanvasTexture(c); t.wrapS = t.wrapT = T.RepeatWrapping; t.anisotropy = 8; return [t, c]; }
  { const [t] = noiseTex(1024, 11, (f, n) => { const k = clamp((f - 0.28) * 2.2), g = (n - 0.5) * 26; return [lerp(112, 178, k) + g * 0.7, lerp(97, 152, k) + g * 0.7, lerp(80, 124, k) + g * 0.7]; }); t.colorSpace = T.SRGBColorSpace; t.repeat.set(14, 14);
    const [tb] = noiseTex(512, 5, (f, n) => { const g = 90 + f * 90 + n * 60; return [g, g, g]; }); tb.repeat.set(90, 90);
    const g = new T.Mesh(new T.PlaneGeometry(900, 900), new T.MeshStandardMaterial({ map: t, bumpMap: tb, bumpScale: 2.2, roughness: 0.96, envMapIntensity: 0.5 })); g.rotation.x = -PI / 2; g.position.y = -7; g.receiveShadow = true; apron.add(g);
    const c = document.createElement('canvas'); c.width = c.height = 2048; const x = c.getContext('2d'), rnd = seeded(31), m = (v) => (v + 80) / 160 * 2048;
    for (let i = 0; i < 70; i++) { const px = rnd() * 2048, py = rnd() * 2048, q = 14 + rnd() * 90, gr = x.createRadialGradient(px, py, 0, px, py, q); gr.addColorStop(0, `rgba(38,32,26,${0.08 + rnd() * 0.16})`); gr.addColorStop(1, 'rgba(38,32,26,0)'); x.fillStyle = gr; x.fillRect(px - q, py - q, 2 * q, 2 * q); }
    x.lineCap = 'butt'; for (let i = 0; i < 16; i++) { const y = m(-6 + rnd() * 34), h = (rnd() - 0.5) * 260; for (const o of [0, 26]) { x.strokeStyle = `rgba(52,42,32,${0.05 + rnd() * 0.07})`; x.lineWidth = 9; x.beginPath(); x.moveTo(0, y + o); x.bezierCurveTo(700, y + o + h, 1300, y + o - h, 2048, y + o + h * 0.4); x.stroke(); } }
    x.strokeStyle = 'rgba(236,232,220,.82)'; x.lineWidth = 8; x.beginPath(); x.arc(m(10), m(4), 330, 0, 7); x.stroke(); x.lineWidth = 5; x.beginPath(); x.arc(m(10), m(4), 300, 0, 7); x.stroke();
    x.strokeStyle = 'rgba(226,172,62,.62)'; x.lineWidth = 6; x.beginPath(); x.moveTo(0, m(0)); x.lineTo(2048, m(0)); x.stroke(); x.beginPath(); x.moveTo(m(23), m(0)); x.lineTo(m(23), 2048); x.stroke();
    x.globalCompositeOperation = 'destination-out'; for (let i = 0; i < 5200; i++) { x.fillStyle = `rgba(0,0,0,${rnd() * 0.75})`; x.fillRect(rnd() * 2048, rnd() * 2048, 1 + rnd() * 8, 1 + rnd() * 5); }
    const dt = new T.CanvasTexture(c); dt.colorSpace = T.SRGBColorSpace; dt.anisotropy = 8; const d = new T.Mesh(new T.PlaneGeometry(160, 160), new T.MeshStandardMaterial({ map: dt, transparent: true, roughness: 0.95, polygonOffset: true, polygonOffsetFactor: -4 })); d.rotation.x = -PI / 2; d.position.y = -6.96; d.receiveShadow = true; apron.add(d);
    const rs = seeded(77), sg = new T.InstancedMesh(new T.IcosahedronGeometry(0.16, 0), new T.MeshStandardMaterial({ color: 0x7c7060, roughness: 1 }), 420), mm = new T.Matrix4(), qq = new T.Quaternion(); for (let i = 0; i < 420; i++) { const k = 0.4 + rs() * 1.5; mm.compose(new T.Vector3(-45 + rs() * 100, -6.97, -28 + rs() * 72), qq.setFromEuler(new T.Euler(rs() * 6, rs() * 6, 0)), new T.Vector3(k, k * 0.6, k)); sg.setMatrixAt(i, mm); } sg.castShadow = true; apron.add(sg);
    const [rk] = noiseTex(1024, 19, (f, n) => { const k = clamp((f - 0.25) * 2.1), g = (n - 0.5) * 18; return [lerp(98, 168, k) + g, lerp(82, 142, k) + g, lerp(68, 118, k) + g]; }); rk.colorSpace = T.SRGBColorSpace; rk.repeat.set(7, 2); const [rb] = noiseTex(1024, 23, (f) => [f * 255, f * 255, f * 255]); rb.repeat.set(7, 2);
    const hg = new T.PlaneGeometry(700, 170, 220, 60), hp = hg.attributes.position, hr = seeded(9), hs = Array.from({ length: 64 * 64 }, hr); const vn = (u, w) => { const i = Math.floor(u), j = Math.floor(w), p = u - i, q = w - j, e = p * p * (3 - 2 * p), h = q * q * (3 - 2 * q), k = (m, n) => hs[(n & 63) * 64 + (m & 63)]; return lerp(lerp(k(i, j), k(i + 1, j), e), lerp(k(i, j + 1), k(i + 1, j + 1), e), h); };
    for (let i = 0; i < hp.count; i++) { const x = hp.getX(i), k = (hp.getY(i) + 85) / 170, u = x / 34 + 12, w = k * 5 + 3, n = vn(u, w) + 0.5 * vn(u * 2.3, w * 2.3) + 0.25 * vn(u * 5, w * 5); hp.setXYZ(i, x + 10 * n, k * 118 + 9 * n * k, -k * 95 + 22 * n * (0.25 + k) + Math.max(0, Math.abs(x) - 95) * 0.95); } hg.computeVertexNormals();
    const hill = new T.Mesh(hg, new T.MeshStandardMaterial({ map: rk, bumpMap: rb, bumpScale: 9, roughness: 1, envMapIntensity: 0.5, side: T.DoubleSide })); hill.position.set(0, -8, -118); apron.add(hill); }
  function ribbed(v) { const c = document.createElement('canvas'); c.width = c.height = 64; const x = c.getContext('2d'), g = v ? x.createLinearGradient(0, 0, 0, 64) : x.createLinearGradient(0, 0, 64, 0); g.addColorStop(0, '#222'); g.addColorStop(0.5, '#eee'); g.addColorStop(1, '#222'); x.fillStyle = g; x.fillRect(0, 0, 64, 64); const t = new T.CanvasTexture(c); t.wrapS = t.wrapT = T.RepeatWrapping; t.repeat.set(v ? 1 : 10, v ? 46 : 1); t.anisotropy = 8; return t; }
  // small side door, cart, crew, hangars
  const hatch = mesh(loft(-9.6, -7.9, -0.28, 0.42, 0.05, 6, 8), dark, plane, false);
  const paint = (c, o = {}) => M(Object.assign({ color: c, roughness: 0.7 }, o));
  const box = (w, h, d, x, y, z, m, par) => { const o = mesh(new T.BoxGeometry(w, h, d), m, par); o.position.set(x, y, z); return o; };
  const yel = paint(0xf0b31c), steel = paint(0x596572), wall = paint(0xb3a27c, { bumpMap: ribbed(0), bumpScale: 5 }), roof = paint(0x66796a, { bumpMap: ribbed(1), bumpScale: 6, roughness: 0.55, metalness: 0.35 }), door2 = paint(0x3f4a57, { bumpMap: ribbed(0), bumpScale: 5, metalness: 0.3 }), glass = paint(0x1b2a3a, { roughness: 0.2 });
  const cart = new T.Group(); scene.add(cart);
  const bed = box(11, 0.5, 4.8, 1.6, 0, 0, yel, cart), posts = []; for (const x of [-2, 5]) for (const z of [-1.4, 1.4]) posts.push(box(0.5, 1, 0.5, x, 0, z, steel, cart));
  box(11.6, 0.8, 5, 1.6, -5.9, 0, steel, cart); for (const x of [-3, 1.6, 6.2]) for (const z of [-2.3, 2.3]) { const w = mesh(new T.CylinderGeometry(0.65, 0.65, 0.5, 22), tyre, cart); w.rotation.x = PI / 2; w.position.set(x, -6.35, z); }
  // ---- jointed soldiers: real proportions, 1.85 tall, posed from t
  const cloth = (() => { const [t] = noiseTex(256, 3, (f, n) => { const q = f > 0.57 ? [108, 112, 74] : f > 0.47 ? [168, 164, 122] : f > 0.41 ? [92, 92, 62] : [186, 178, 138]; return q.map((v) => v + (n - 0.5) * 22); }); t.colorSpace = T.SRGBColorSpace; t.repeat.set(3, 3); return M({ map: t, roughness: 0.95, metalness: 0, envMapIntensity: 0.5 }); })();
  const webb = paint(0x4b5a38, { roughness: 0.95, metalness: 0 }), helm = paint(0x5d6844, { roughness: 0.75, metalness: 0 }), flesh = paint(0xb67f5a, { roughness: 0.65, metalness: 0 }), boot = paint(0x6b452c, { roughness: 0.7, metalness: 0 });
  const PG = { torso: new T.CapsuleGeometry(0.17, 0.26, 6, 16), hip: new T.CapsuleGeometry(0.145, 0.08, 6, 14), uarm: new T.CapsuleGeometry(0.058, 0.2, 5, 10), farm: new T.CapsuleGeometry(0.048, 0.18, 5, 10), thigh: new T.CapsuleGeometry(0.088, 0.28, 5, 12), shin: new T.CapsuleGeometry(0.066, 0.28, 5, 12), head: new T.SphereGeometry(0.105, 18, 14), helm: new T.SphereGeometry(0.142, 20, 12, 0, 2 * PI, 0, PI * 0.56), rim: new T.TorusGeometry(0.139, 0.012, 6, 24), hand: new T.SphereGeometry(0.052, 10, 8), nose: new T.SphereGeometry(0.02, 8, 6), neck: new T.CylinderGeometry(0.05, 0.06, 0.1, 10), belt: new T.CylinderGeometry(0.172, 0.168, 0.06, 18), pack: new T.BoxGeometry(0.17, 0.42, 0.34, 2, 2, 2), pocket: new T.BoxGeometry(0.07, 0.13, 0.12), boot: new T.CapsuleGeometry(0.058, 0.15, 5, 10), roll: new T.CapsuleGeometry(0.07, 0.3, 5, 10) };
  const crew = [];
  function person(x, z, face, pose, seed) {
    const g = new T.Group(), J = {}; apron.add(g); g.scale.setScalar(1.3);
    const jt = (n, par, px, py, pz) => { const o = new T.Group(); o.position.set(px, py, pz); par.add(o); J[n] = o; return o; };
    const put = (geo, m, par, px, py, pz, sx = 1, sy = 1, sz = 1) => { const o = mesh(geo, m, par); o.position.set(px, py, pz); o.scale.set(sx, sy, sz); return o; };
    const hip = jt('hip', g, 0, 0.96, 0); put(PG.hip, cloth, hip, 0, 0, 0, 0.9, 1, 1.12); put(PG.belt, webb, hip, 0, 0.12, 0, 0.92, 1, 1.12);
    const sp = jt('spine', hip, 0, 0.1, 0); put(PG.torso, cloth, sp, 0, 0.26, 0, 0.86, 1, 1.14); put(PG.torso, webb, sp, 0.012, 0.27, 0, 0.92, 0.72, 1.12);
    for (const q of [-0.11, 0, 0.11]) put(PG.pocket, webb, sp, 0.155, 0.13, q); put(PG.pack, webb, sp, -0.23, 0.29, 0); put(PG.pocket, webb, sp, -0.33, 0.2, 0.08, 1, 1.2, 1); put(PG.pocket, webb, sp, -0.33, 0.2, -0.08, 1, 1.2, 1); const rl = put(PG.roll, cloth, sp, -0.23, 0.56, 0); rl.rotation.x = PI / 2;
    put(PG.neck, flesh, sp, 0.01, 0.52, 0); const hd = jt('head', sp, 0.015, 0.64, 0); put(PG.head, flesh, hd, 0, 0, 0, 1, 1.18, 0.9); put(PG.nose, flesh, hd, 0.108, -0.01, 0); put(PG.helm, helm, hd, -0.005, 0.015, 0, 1.06, 1, 1); const rm = put(PG.rim, helm, hd, -0.005, -0.008, 0, 1, 1.06, 1); rm.rotation.set(PI / 2, 0, PI / 2);
    for (const q of [1, -1]) { const n = q > 0 ? 'R' : 'L';
      const sh = jt('sh' + n, sp, 0, 0.43, 0.235 * q); put(PG.uarm, cloth, sh, 0, -0.13, 0); const el = jt('el' + n, sh, 0, -0.28, 0); put(PG.farm, cloth, el, 0, -0.11, 0); put(PG.hand, flesh, el, 0.01, -0.26, 0, 0.8, 1.25, 0.65);
      const th = jt('th' + n, hip, 0, -0.05, 0.095 * q); put(PG.thigh, cloth, th, 0, -0.2, 0); put(PG.pocket, cloth, th, 0, -0.22, 0.075 * q, 1.4, 1.1, 0.4); const kn = jt('kn' + n, th, 0, -0.42, 0); put(PG.shin, cloth, kn, 0, -0.18, 0); const bt = put(PG.boot, boot, kn, 0.055, -0.415, 0); bt.rotation.z = PI / 2; put(PG.uarm, boot, kn, 0, -0.34, 0, 1.15, 0.45, 1.15); }
    crew.push({ g, J, x, z, face, pose, seed });
  }
  function poseCrew(t, u) { for (const c of crew) { const J = c.J, s = c.seed, w = Math.sin(t * 1.6 + s * 2.1); let x = c.x, z = c.z, bob = 0;
      for (const n in J) J[n].rotation.set(0, 0, 0);
      J.shR.rotation.x = -0.12; J.shL.rotation.x = 0.12; J.elR.rotation.z = J.elL.rotation.z = 0.18;
      if (c.pose === 'walk') { const p = t * 6.2 + s, v = u * 1.5; x += Math.cos(c.face) * v; z += Math.sin(c.face) * v; const a = Math.sin(p);
        J.thR.rotation.z = a * 0.5; J.thL.rotation.z = -a * 0.5; J.knR.rotation.z = -Math.max(0, Math.cos(p)) * 0.95 - 0.06; J.knL.rotation.z = -Math.max(0, -Math.cos(p)) * 0.95 - 0.06; J.shR.rotation.z = -a * 0.45; J.shL.rotation.z = a * 0.45; J.elR.rotation.z = J.elL.rotation.z = 0.5; J.spine.rotation.z = -0.06; J.spine.rotation.y = a * 0.08; bob = Math.abs(Math.cos(p)) * 0.035 - 0.03; }
      else { J.spine.rotation.z = -0.02 + 0.012 * w; J.head.rotation.y = 0.35 * Math.sin(t * 0.8 + s); J.thR.rotation.x = -0.09; J.thL.rotation.x = 0.09; bob = -0.004;
        if (c.pose === 'point') { J.shR.rotation.z = 1.45 + 0.08 * w; J.shR.rotation.x = -0.1; J.elR.rotation.z = 0.08; J.shL.rotation.x = 0.55; J.elL.rotation.x = -1.35; J.head.rotation.y = 0; }
        if (c.pose === 'signal') { const q = 0.35 * Math.sin(t * 5 + s); J.shR.rotation.x = -2.35 - q; J.shL.rotation.x = 2.35 + q; J.elR.rotation.x = -0.35; J.elL.rotation.x = 0.35; J.elR.rotation.z = J.elL.rotation.z = 0; }
        if (c.pose === 'push') { J.spine.rotation.z = -0.42; J.shR.rotation.z = J.shL.rotation.z = 1.75; J.elR.rotation.z = J.elL.rotation.z = 0.25; J.thR.rotation.z = 0.45; J.knR.rotation.z = -0.5; J.thL.rotation.z = -0.42; J.head.rotation.z = 0.25; J.head.rotation.y = 0; bob = -0.09; }
        if (c.pose === 'hips') { J.shR.rotation.x = -0.75; J.elR.rotation.x = 1.75; J.shL.rotation.x = 0.75; J.elL.rotation.x = -1.75; J.elR.rotation.z = J.elL.rotation.z = 0; J.head.rotation.z = 0.3; } }
      c.g.position.set(x, -7 + 0.03 + bob, z); c.g.rotation.y = -c.face; } }
  // [x, z, facing (0 = towards the nose, PI/2 = towards the camera side), pose]
  const squad = [[29.5, 6.5, -2.4, 'signal'], [27.5, 9.4, -2.3, 'point']]; for (let q = 0; q < 4; q++) for (let k = 0; k < 4; k++) squad.push([19 - k * 2.5 + q * 0.5, 16.5 + q * 2.5, -1.35, q === 0 && k === 1 ? 'point' : k === 3 && q === 1 ? 'hips' : 'stand']);
  for (let k = 0; k < 4; k++) squad.push([-3 - k * 2.2, 21 + (k % 2) * 1.6, 0.05, 'walk']); squad.push([-16, 8, -0.6, 'signal']);
  squad.forEach((q, i) => person(...q, i * 1.7));
  for (const [x, z] of [[-34, -62], [6, -62], [46, -62], [-74, -62]]) { const g = new T.Group(); g.position.set(x, -7, z); apron.add(g);
    const c = mesh(new T.CylinderGeometry(17, 17, 40, 40, 1, false, 0, PI), roof, g); c.rotation.set(PI / 2, 0, PI / 2, 'YXZ'); c.rotation.set(0, 0, 0); c.geometry.rotateZ(0); c.geometry.rotateX(PI / 2); c.geometry.computeBoundingBox();
    const bb = c.geometry.boundingBox; if (bb.min.y < -1) c.geometry.rotateZ(bb.max.y < 1 ? PI : (bb.min.x > -1 ? PI / 2 : -PI / 2)); 
    for (let k = 0; k < 6; k++) { const a = mesh(new T.TorusGeometry(17.1, 0.22, 8, 40, PI), wall, g); a.position.z = 20 - k * 8; }
    const f = mesh(new T.CircleGeometry(16.9, 40, 0, PI), wall, g); f.position.z = 20.05;
    for (let k = 0; k < 6; k++) box(3.6, 10, 0.3, -9.5 + k * 3.8, 5, 20.2, door2, g); box(23.4, 0.5, 0.5, 0, 10.3, 20.3, steel, g); box(22, 0.9, 0.12, 0, 8.3, 20.42, glass, g); for (const q of [3.4, 6.2]) box(22, 0.16, 0.14, 0, q, 20.42, steel, g);
    for (let k = 0; k < 7; k++) box(9.5, 0.26, 0.4, 0, 11.7 + k * 0.52, 20.2, door2, g);
    for (const q of [-12.6, 12.6]) for (let k = 0; k < 8; k++) box(0.7, 0.42, 0.7, q, 0.21 + k * 0.42, 21, k % 2 ? black : yel, g); }
  for (const [x, z] of [[-16, -30], [26, -33], [50, -26], [2, -34], [-34, -27]]) { const g = new T.Group(); g.position.set(x, -7, z); apron.add(g); box(5, 1.5, 2.4, 0, 1.3, 0, yel, g); box(1.8, 1.4, 2.2, 1.4, 2.7, 0, glass, g); box(2, 0.2, 2.4, 1.4, 3.5, 0, yel, g); for (const a of [-1.5, 1.5]) for (const b of [-1.2, 1.2]) { const w = mesh(new T.CylinderGeometry(0.55, 0.55, 0.4, 18), tyre, g); w.rotation.x = PI / 2; w.position.set(a, 0.55, b); const hb = mesh(new T.CylinderGeometry(0.26, 0.26, 0.44, 14), white, g); hb.rotation.x = PI / 2; hb.position.copy(w.position); } box(0.2, 0.35, 2.5, 2.6, 0.8, 0, steel, g); box(5.1, 0.12, 2.5, 0, 0.62, 0, steel, g); for (const b of [-0.8, 0.8]) box(0.08, 0.28, 0.4, 2.54, 1.5, b, white, g); for (let q = 0; q < 4; q++) box(0.08, 0.7, 2.3, -2.3 + q * 0.75, 2.4, 0, steel, g); box(2.4, 0.08, 2.3, -1.2, 2.75, 0, steel, g); }
  for (const x of [-26, 14, 56]) { const o = mesh(new T.CylinderGeometry(0.2, 0.3, 20, 10), steel, apron); o.position.set(x, 3, -38); for (const q of [-1.1, 0, 1.1]) { const f = box(0.9, 0.7, 0.35, x + q, 13.1, -37.7, dark, apron); f.rotation.x = 0.5; } box(3.6, 0.16, 0.3, x, 12.7, -38, steel, apron); box(1, 1.8, 1, x, -6.1, -38, paint(0x3d4a34), apron); }
  const fogG = new T.Fog(0xcbbfae, 70, 420);

  // ---- camera moves
  const orbit = (az, el, dist, x, y, z) => { const a = az * PI / 180, e = el * PI / 180; cam.position.set(x + dist * Math.cos(e) * Math.cos(a), y + dist * Math.sin(e), z + dist * Math.cos(e) * Math.sin(a)); cam.lookAt(x, y, z); };
  const S = window.SHOTS || [0, 3.2, 5.8, 8.8, 11, 13, 16.2, 20];
  const out = (k) => 1 - Math.pow(1 - clamp(k), 2.4);
  const back = (k) => { k = clamp(k); const c = 2.2; return 1 + (c + 1) * Math.pow(k - 1, 3) + c * Math.pow(k - 1, 2); };
  const crewWins = []; plane.traverse((o) => { if (o.userData.win) crewWins.push(o); });
  // cue('word', shot): the second that word is spoken in that shot. Actions start on the word that names them.
  const cue = (w, shot) => { const c = (window.CUES || []).find((q) => q[0].startsWith(w) && q[2] === shot); if (!c) throw new Error(`cue: "${w}" is not in line ${shot + 1} of the script`); return c[1] - S[shot]; };
  const C = { rocket: cue('রকেট', 1), belly: cue('পেটের', 1), inflate: cue('ফুলিয়ে', 2), inside: cue('ভেতরে', 3), wide: cue('সাড়ে', 3), stuck: cue('ঢোকে', 4), nose: cue('নাকটাই', 5), open: cue('খুলে', 5), shut: cue('একটা', 6) };
  const morphs = []; plane.traverse((o) => { if (o.isMesh && o.geometry.morphAttributes.position) { o.updateMorphTargets(); morphs.push(o); } });
  const cargo = (x, y, z, ry, onCart) => { rocket.visible = true; rocket.position.set(x, y, z); rocket.rotation.y = ry; cart.visible = onCart; if (onCart) { cart.position.set(x, 0, z); cart.rotation.y = ry; bed.position.y = y - 3.6; posts.forEach((p) => { const h = Math.max(0.1, y - 3.8 + 5.5); p.scale.y = h; p.position.y = -5.5 + h / 2; }); } };
  const ringAt = (q, x, y, z, rad, f, face) => { const r = rings[q]; r.visible = f > 0; r.position.set(x, y, z); r.scale.setScalar(rad); r.rotation.y = face; r.children.forEach((c) => { c.material.opacity = c.userData.o * f; }); };
  function draw(t) {
    let i = 0; while (i < 6 && t >= S[i + 1]) i++;
    const len = S[i + 1] - S[i], u = t - S[i], k = clamp(u / len), air = i === 3 || i === 6;
    door.rotation.x = 0; nose.rotation.y = 0; rocket.visible = false; cart.visible = false; lamp.intensity = 0;
    gear.visible = apron.visible = !air; scene.fog = air ? null : fogG; rim.visible = false; lips.forEach((l) => { l.visible = i === 5; }); hatch.visible = i === 4 || i === 2;
    plane.rotation.set(0, 0, 0); plane.position.set(0, 0, 0); rings.forEach((r) => { r.visible = false; });
    setScan(i === 3); blurs.forEach((b) => { b.visible = i === 6; }); if (prints.length && document.fonts.check('700 100px "Hind Siliguri"', NAME)) prints.splice(0).forEach((f) => f()); bgMat.uniforms.mode.value = i === 3 ? 1 : air ? 0 : 2;
    props.forEach((p, q) => { p.rotation.x = air ? t * 31 + q : 0.5 + q; });
    if (air) { plane.position.y = 0.35 * Math.sin(t * 1.3); plane.rotation.x = 0.03 * Math.sin(t * 0.9 + 1); }
    let slim = i < 2 ? 1 : 0;
    if (!air) poseCrew(t, u); blow(t, i === 6 && u > C.shut - 0.3);
    const drift = 0.5 * Math.sin(t * 1.7), drift2 = 0.4 * Math.sin(t * 1.1 + 2);
    if (i === 0) { cargo(15, -2.9, 13, 0.0, true); orbit(lerp(74, 47, out(k)) + drift, lerp(27, 19, out(k)), lerp(86, 70, out(k)), 12, -1.5, 8); }
    if (i === 1) { const m = ease(u / 0.9); cargo(lerp(40, 27, m), lerp(-2.9, -2.4, m), 0, 0, true); orbit(lerp(34, 60, out(k)) + drift, lerp(22, 15, out(k)), lerp(70, 58, out(k)), 20, -2, 3);
      const a = u - C.rocket - 0.15; const a2 = u - C.belly; if (a > 0) { const f = clamp(a / 0.2) * (0.8 + 0.2 * Math.sin(a * 11)); ringAt(0, 23, -2.4, 0, lerp(6, 3.35, ease(a / 0.45)), f, PI / 2); if (a2 > 0) ringAt(1, 14.5, -2.5, 0, lerp(4.5, 2.35, ease(a2 / 0.45)), f * clamp(a2 / 0.2), PI / 2); } }
    if (i === 2) { slim = 1 - back((u - C.inflate) / 0.75); orbit(lerp(58, 38, k) + drift, lerp(15, 21, k), lerp(84, 76, k), 8, -1.5, 4);
      for (let q = 0; q < 3; q++) { const a = u - C.inflate - 0.1 - q * 0.16; if (a > 0 && a < 0.8) ringAt(q, 6 - q * 5, 0.6, 0, lerp(3, 10, ease(a / 0.8)), 1 - a / 0.8, PI / 2); } }
    if (i === 3) { cargo(0, 0.85, 0, 0, false); orbit(lerp(102, 78, k), lerp(9, 15, k), lerp(92, 62, out(k)), 1, 1, 0); xHull.uniforms.sweep.value = lerp(26, -30, ease((u - C.inside + 0.1) / 1.2)); { const a = u - C.wide; if (a > 0) { const f = clamp(a / 0.2) * (0.85 + 0.15 * Math.sin(a * 11)); ringAt(0, 2, 1.15 + plane.position.y, 0, lerp(7, 4.2, ease(a / 0.45)), f, PI / 2); } } }
    if (i === 4) { const hit = C.stuck, a = u < hit ? Math.pow(u / hit, 2) : 1 - 0.22 * Math.sin(clamp((u - hit) / 0.45) * PI) ; cargo(-8.7, 0.4, lerp(24, 13.6, a), PI / 2, true); cam.fov = 38;
      orbit(lerp(24, 34, k) + drift, lerp(19, 23, k), lerp(62, 52, k), -6.5, -0.4, 9); if (u > hit) { const q = Math.exp(-(u - hit) * 7) * 0.55; cam.position.y += q * Math.sin(u * 70); cam.position.x += q * Math.cos(u * 61); ringAt(0, -8.75, -0.6, 4.4, 1.9, clamp((u - hit) / 0.15) * (0.8 + 0.2 * Math.sin(u * 12)), 0); } }
    if (i === 5) { const o = ease((u - C.nose) / 0.75), r = ease((u - C.open - 0.05) / (len - C.open - 0.1)); nose.rotation.y = o * 1.92; cargo(lerp(27, 1.5, r), 0.85, 0, 0, r < 0.55); if (r >= 0.55) cart.visible = false; orbit(lerp(32, 48, k) + drift * 0.5, lerp(18, 24, k), lerp(76, 68, k), 13, -1, 3); }
    if (i === 6) { const c = 1 - ease((u - C.shut + 0.85) / 0.7), z = ease((u - C.shut + 0.95) / 1.5); cargo(0, 0.85, 0, 0, false); door.rotation.x = -c * 1.75; rim.visible = c > 0.01; lamp.intensity = 90 * c; plane.rotation.x += lerp(0, 0.26, z); orbit(lerp(84, 48, ease(k)) + drift, lerp(11, 24, z), lerp(40, 96, z) + 4 * k, 1.5 * z, 1, 0); }
    morphs.forEach((o) => { o.morphTargetInfluences[0] = slim; }); tail.forEach((o) => { o.position.y = o.userData.y - 1.3 * slim; });
    hatch.visible = hatch.visible && slim < 0.3; floor.visible = slim < 0.5; crewWins.forEach((o) => { o.visible = slim > 0.4; }); label.visible = slim < 0.4 && i !== 3; rocket.children.forEach((o) => { if (o.userData.tag) o.visible = i !== 3; });
    cam.updateProjectionMatrix(); cam.updateMatrixWorld(true);
    bgMat.uniforms.inv.value.copy(cam.matrixWorld).multiply(cam.projectionMatrixInverse); bgMat.uniforms.cp.value.copy(cam.position); bgMat.uniforms.time.value = t;
    R.clear(); R.render(bgScene, bgCam); R.render(scene, cam);
  }
  window.drawScene = draw;
})();
