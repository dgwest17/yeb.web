/**
 * hero-lines.js — the homepage's line drawings (David, Dec 2026: "less emoji/AI,
 * more Three.js … single line tracing, nothing crazy").
 *
 *   [data-art="learn|quote|own|talk"]  the four door icons:
 *        learn  someone studying the sun (reading, a sun on the page and in the sky)
 *        quote  someone comparing suns (holding a scale, a sun on each side)
 *        own    someone holding the sun
 *        talk   a sun on the phone
 *   #hero-lines                       behind the hero: an ocean swell that rises
 *                                     into a house with panels, and the sun
 *
 * How it loads, lightest first:
 *   1. Right away, each drawing is an inline SVG that traces itself in (CSS),
 *      so there is never an emoji or an empty box, even without WebGL.
 *   2. When the browser is idle, Three.js (jsDelivr, pinned) takes over:
 *      one WebGL context draws the four icons (copied into their own canvases)
 *      and a second draws the hero, traced as one line, then a slow swell.
 *   Skipped on Save-Data; reduced motion gets the finished drawings, still.
 *   Animation stops when the hero is off screen or the tab is hidden.
 */
(function () {
  'use strict';

  /* ------------------------------------------------------------ drawings */
  // Each drawing: a box size, and strokes in drawing order: { p: [[x,y]…], c: 'ink'|'sun' }.
  // Coordinates are SVG-like (y down).
  var TAU = Math.PI * 2;
  function arc(cx, cy, r, a0, a1, n) {
    a0 = a0 || 0; a1 = a1 == null ? TAU : a1; n = n || 40;
    var out = [];
    for (var i = 0; i <= n; i++) { var a = a0 + (a1 - a0) * i / n; out.push([cx + r * Math.cos(a), cy + r * Math.sin(a)]); }
    return out;
  }
  function rays(cx, cy, r1, r2, k, off, skip) {
    var out = [];
    for (var i = 0; i < k; i++) {
      var a = (off || 0) + i * TAU / k;
      if (skip && skip(a)) continue;
      out.push({ p: [[cx + r1 * Math.cos(a), cy + r1 * Math.sin(a)], [cx + r2 * Math.cos(a), cy + r2 * Math.sin(a)]], c: 'sun' });
    }
    return out;
  }
  function ink(p) { return { p: p, c: 'ink' }; }
  function sun(cx, cy, r, k, r1, r2, off, skip) {
    return [{ p: arc(cx, cy, r, -Math.PI / 2, Math.PI * 1.5, 48), c: 'sun' }].concat(rays(cx, cy, r1, r2, k, off, skip));
  }
  function person(x, y) {   // head centre x,y; ~38 tall
    return [ink(arc(x, y, 5.5, Math.PI / 2, Math.PI / 2 + TAU, 32)), ink([[x, y + 5.5], [x, y + 26]]),
            ink([[x - 7, y + 38], [x, y + 26], [x + 7, y + 38]])];
  }
  function roundRect(x0, y0, x1, y1, r) {
    var p = [];
    p = p.concat(arc(x1 - r, y0 + r, r, -Math.PI / 2, 0, 8), arc(x1 - r, y1 - r, r, 0, Math.PI / 2, 8),
                 arc(x0 + r, y1 - r, r, Math.PI / 2, Math.PI, 8), arc(x0 + r, y0 + r, r, Math.PI, Math.PI * 1.5, 8));
    p.push(p[0]);
    return p;
  }

  var ART = {
    learn: { w: 100, h: 100, strokes: [].concat(
      person(30, 44),
      [ink([[30, 56], [37, 71]]), ink([[30, 56], [44, 59], [55, 70]]),
       ink([[36, 66], [45, 60], [45, 70], [36, 75], [36, 66]]), ink([[45, 60], [55, 64], [55, 73], [45, 70]]),
       { p: arc(50, 67.5, 2.2, 0, TAU, 16), c: 'sun' }],
      [ink([[36, 39], [41, 36.5]]), ink([[46, 34], [51, 31.5]]), ink([[56, 29], [61, 26.5]])],
      sun(76, 20, 9, 8, 12.5, 17.5, 0)) },

    quote: { w: 100, h: 100, strokes: [].concat(
      person(50, 66),
      [ink([[50, 75], [50, 56]]), ink([[50, 75], [59, 84]]),
       ink([[50, 56], [50, 30]]), ink([[13, 33], [87, 27]]),
       ink([[6, 33], [20, 33]]), ink([[80, 27], [94, 27]])],
      sun(13, 22, 6, 8, 8.5, 11.5, 0, function (a) { return Math.sin(a) > 0.6; }),
      sun(87, 13, 8.5, 10, 11.5, 15.5, 0, function (a) { return Math.sin(a) > 0.6; })) },

    own: { w: 100, h: 100, strokes: [].concat(
      person(50, 61),
      [ink([[50, 71], [37, 57], [39, 45]]), ink([[50, 71], [63, 57], [61, 45]])],
      sun(50, 30, 12, 12, 15.5, 22, -Math.PI / 2, function (a) { var s = Math.sin(a); return s > 0.35; })) },

    talk: { w: 100, h: 100, strokes: [].concat(
      [ink(roundRect(33, 10, 67, 90, 6)), ink([[45, 17], [55, 17]]), ink(arc(50, 83, 2.4, 0, TAU, 16))],
      sun(50, 47, 8, 8, 11, 15, 0),
      [ink(arc(67, 47, 9, -0.7, 0.7, 12)), ink(arc(67, 47, 15, -0.7, 0.7, 14)),
       ink(arc(33, 47, 9, Math.PI - 0.7, Math.PI + 0.7, 12)), ink(arc(33, 47, 15, Math.PI - 0.7, Math.PI + 0.7, 14))]) }
  };

  // The hero: one line — swell, up into the house, along the roof, down, swell again —
  // then the panels, the door and the sun.
  var HERO = { w: 1600, h: 400 };
  var HOUSE = [1010, 1190], BASE = 318;
  function swellY(x, t) {
    var env = x < HOUSE[0] ? Math.min(1, (HOUSE[0] - x) / 160) : Math.min(1, (x - HOUSE[1]) / 160);
    return BASE + env * (13 * Math.sin(x / 92 + t) + 6 * Math.sin(x / 37 - t * 1.7 + 1));
  }
  function heroStrokes(t) {
    var line = [], x;
    for (x = 0; x <= HOUSE[0]; x += 8) line.push([x, swellY(x, t)]);
    line.push([HOUSE[0], BASE], [HOUSE[0], 236], [1100, 170], [HOUSE[1], 236], [HOUSE[1], BASE]);
    for (x = HOUSE[1]; x <= 1600; x += 8) line.push([x, swellY(x, t)]);
    var P = function (s, d) { var n = Math.hypot(60, 90); return [HOUSE[0] + 90 * s + 66 * d / n, 236 - 66 * s + 90 * d / n * 0.8]; };
    var panel = [P(0.16, 8), P(0.84, 8), P(0.84, 30), P(0.16, 30), P(0.16, 8)];
    var back = [];
    for (x = 0; x <= 1600; x += 10) back.push([x, 352 + 6 * Math.sin(x / 120 - t * 0.8)]);
    return [ink(line), ink(panel), ink([P(0.39, 8), P(0.39, 30)]), ink([P(0.62, 8), P(0.62, 30)]),
            ink([[1118, BASE], [1118, 276], [1146, 276], [1146, BASE]]),
            { p: back, c: 'ink', faint: true }]
      .concat(sun(1390, 120, 44, 12, 58, 82, -Math.PI / 2));
  }

  /* ------------------------------------------------------------ helpers */
  var COLORS = { ink: '#5CC5CE', sun: '#FB9B47' };
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var saveData = navigator.connection && navigator.connection.saveData;

  function lengthOf(p) { var L = 0; for (var i = 1; i < p.length; i++) L += Math.hypot(p[i][0] - p[i - 1][0], p[i][1] - p[i - 1][1]); return L; }
  // Even spacing, so a partly drawn line grows smoothly
  function resample(p, step) {
    var out = [p[0]];
    for (var i = 1; i < p.length; i++) {
      var a = p[i - 1], b = p[i], d = Math.hypot(b[0] - a[0], b[1] - a[1]), n = Math.max(1, Math.ceil(d / step));
      for (var k = 1; k <= n; k++) out.push([a[0] + (b[0] - a[0]) * k / n, a[1] + (b[1] - a[1]) * k / n]);
    }
    return out;
  }

  /* ------------------------------------------------------------ 1. SVG, right away */
  var SVGNS = 'http://www.w3.org/2000/svg';
  function svgFor(art, width) {
    var s = document.createElementNS(SVGNS, 'svg');
    s.setAttribute('viewBox', '0 0 ' + art.w + ' ' + art.h);
    s.setAttribute('class', 'line-art__svg');
    s.setAttribute('aria-hidden', 'true');
    var delay = 0, total = 0;
    art.strokes.forEach(function (st) { total += lengthOf(st.p); });
    art.strokes.forEach(function (st) {
      var el = document.createElementNS(SVGNS, 'polyline'), L = lengthOf(st.p);
      el.setAttribute('points', st.p.map(function (q) { return q[0].toFixed(1) + ',' + q[1].toFixed(1); }).join(' '));
      el.setAttribute('fill', 'none');
      el.setAttribute('stroke', COLORS[st.c]);
      el.setAttribute('stroke-width', width);
      el.setAttribute('stroke-linecap', 'round');
      el.setAttribute('stroke-linejoin', 'round');
      if (st.faint) el.setAttribute('opacity', '0.45');
      if (!reduce) {
        el.style.strokeDasharray = L + ' ' + L;
        el.style.strokeDashoffset = L;
        el.style.animation = 'line-art-trace ' + (1.4 * L / total).toFixed(3) + 's linear ' + delay.toFixed(3) + 's forwards';
        delay += 1.4 * L / total;
      }
      s.appendChild(el);
    });
    return s;
  }

  var icons = [].slice.call(document.querySelectorAll('[data-art]')).filter(function (el) { return ART[el.dataset.art]; });
  icons.forEach(function (el) { el.textContent = ''; el.appendChild(svgFor(ART[el.dataset.art], 2.6)); });
  var heroBox = document.getElementById('hero-lines');
  if (heroBox) heroBox.appendChild(svgFor({ w: HERO.w, h: HERO.h, strokes: heroStrokes(0) }, 2));

  if (saveData || !window.WebGLRenderingContext) return;

  /* ------------------------------------------------------------ 2. Three.js, when idle */
  var idle = window.requestIdleCallback || function (f) { return setTimeout(f, 1200); };
  idle(function () {
    var V = 'https://cdn.jsdelivr.net/npm/three@0.170.0/';
    Promise.all([
      import(V + 'build/three.module.min.js'),
      import(V + 'examples/jsm/lines/Line2.js'),
      import(V + 'examples/jsm/lines/LineMaterial.js'),
      import(V + 'examples/jsm/lines/LineGeometry.js')
    ]).then(function (m) { start(m[0], m[1].Line2, m[2].LineMaterial, m[3].LineGeometry); })
      .catch(function () { /* the SVGs stay; nothing is lost */ });
  }, { timeout: 4000 });

  function start(THREE, Line2, LineMaterial, LineGeometry) {
    var dpr = Math.min(2, window.devicePixelRatio || 1);

    // A drawing as Line2 objects, plus how to show the first `f` (0–1) of it
    function build(art, scene, width, res) {
      var mats = {}, parts = [], total = 0;
      art.strokes.forEach(function (st) {
        var key = st.c + (st.faint ? 'f' : '');
        if (!mats[key]) mats[key] = new LineMaterial({ color: COLORS[st.c], linewidth: width * dpr, transparent: true, opacity: st.faint ? 0.45 : 0.95 });
        mats[key].resolution.set(res[0], res[1]);
        var pts = resample(st.p, art.w / 220), g = new LineGeometry(), flat = [];
        pts.forEach(function (q) { flat.push(q[0], q[1], 0); });
        g.setPositions(flat);
        var line = new Line2(g, mats[key]);
        scene.add(line);
        var L = lengthOf(st.p);
        parts.push({ line: line, g: g, from: total, len: L, segs: pts.length - 1 });
        total += L;
      });
      return {
        mats: mats, parts: parts,
        show: function (f) {
          var upTo = f * total;
          parts.forEach(function (pt) {
            var k = Math.max(0, Math.min(1, (upTo - pt.from) / pt.len));
            pt.line.visible = k > 0;
            pt.g.instanceCount = Math.max(1, Math.round(k * pt.segs));
          });
        },
        set: function (art2) {   // new positions, same drawing (the swell moving)
          art2.strokes.forEach(function (st, i) {
            if (!parts[i]) return;
            var flat = [];
            resample(st.p, art.w / 220).forEach(function (q) { flat.push(q[0], q[1], 0); });
            if (flat.length / 3 - 1 === parts[i].segs) parts[i].g.setPositions(flat);
          });
        }
      };
    }
    var ease = function (x) { return x < 0.5 ? 2 * x * x : 1 - Math.pow(-2 * x + 2, 2) / 2; };

    /* ---- the four icons: one context, copied into each icon's canvas */
    if (icons.length) {
      var S = 120, r = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
      r.setPixelRatio(1); r.setSize(S * dpr, S * dpr, false); r.setClearColor(0x000000, 0);
      var cam = new THREE.OrthographicCamera(-6, 106, -6, 106, -1, 1);   // y down, a little margin
      var items = icons.map(function (el) {
        var scene = new THREE.Scene(), d = build(ART[el.dataset.art], scene, 2.4, [S * dpr, S * dpr]);
        var c = document.createElement('canvas');
        c.width = S * dpr; c.height = S * dpr; c.className = 'line-art__gl';
        return { el: el, scene: scene, d: d, c: c, ctx: c.getContext('2d'), t0: null };
      });
      var paint = function (it, f) {
        it.d.show(f);
        r.render(it.scene, cam);
        it.ctx.clearRect(0, 0, it.c.width, it.c.height);
        it.ctx.drawImage(r.domElement, 0, 0);
      };
      var trace = function (it) {
        if (reduce) return paint(it, 1);
        var t0 = performance.now();
        (function frame(now) {
          var f = Math.min(1, (now - t0) / 1300);
          paint(it, ease(f));
          if (f < 1) requestAnimationFrame(frame);
        })(t0);
      };
      items.forEach(function (it) {
        paint(it, reduce ? 1 : 0);
        it.el.textContent = '';
        it.el.appendChild(it.c);
        var card = it.el.closest('.hero__card');
        if (card && !reduce) card.addEventListener('mouseenter', function () { trace(it); });
      });
      var io = new IntersectionObserver(function (es) {
        es.forEach(function (e) {
          if (!e.isIntersecting) return;
          io.unobserve(e.target);
          var it = items.find(function (x) { return x.el === e.target; });
          if (it) trace(it);
        });
      }, { threshold: 0.4 });
      items.forEach(function (it) { io.observe(it.el); });
    }

    /* ---- the hero: traced once, then a slow swell while it's on screen */
    if (heroBox) {
      var hr = new THREE.WebGLRenderer({ antialias: true, alpha: true });
      hr.setPixelRatio(dpr); hr.setClearColor(0x000000, 0);
      var hc = hr.domElement; hc.className = 'line-art__gl';
      var hs = new THREE.Scene(), hcam = new THREE.OrthographicCamera(0, 1, 0, 1, -1, 1), hd = null, size = [0, 0];
      var fit = function () {
        var w = heroBox.clientWidth, h = heroBox.clientHeight;
        if (!w || !h) return;
        size = [w, h];
        hr.setSize(w, h, false);
        // The drawing spans the width and sits on the bottom edge
        var s = w / HERO.w;
        hcam.left = 0; hcam.right = HERO.w; hcam.top = HERO.h - h / s; hcam.bottom = HERO.h;
        hcam.updateProjectionMatrix();
        if (hd) Object.keys(hd.mats).forEach(function (k) { hd.mats[k].resolution.set(w * dpr, h * dpr); });
      };
      fit();
      hd = build({ w: HERO.w, h: HERO.h, strokes: heroStrokes(0) }, hs, 2, [size[0] * dpr, size[1] * dpr]);
      heroBox.textContent = '';
      heroBox.appendChild(hc);
      window.addEventListener('resize', fit);

      var onScreen = true, t0 = performance.now(), last = 0, running = false;
      var loop = function (now) {
        running = false;
        if (!onScreen || document.hidden) return;
        var f = Math.min(1, (now - t0) / 3200);
        if (f >= 1 && !reduce && now - last > 33) {   // ~30 fps is plenty for a slow swell
          last = now;
          hd.set({ w: HERO.w, strokes: heroStrokes((now - t0) / 2600) });
        }
        hd.show(reduce ? 1 : ease(f));
        hr.render(hs, hcam);
        if (!reduce || f < 1) { running = true; requestAnimationFrame(loop); }
      };
      var kick = function () { if (!running) { running = true; requestAnimationFrame(loop); } };
      new IntersectionObserver(function (es) { onScreen = es[0].isIntersecting; if (onScreen) kick(); }).observe(heroBox);
      document.addEventListener('visibilitychange', function () { if (!document.hidden) kick(); });
      kick();
    }
  }
})();
