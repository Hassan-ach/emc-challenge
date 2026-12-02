(function () {
    'use strict';

    document.documentElement.classList.add('js');

    var figure = document.querySelector('[data-scan]');
    if (!figure) {
        return;
    }

    var canvas = figure.querySelector('canvas');
    var toggle = figure.querySelector('[data-scan-toggle]');
    var context = canvas && canvas.getContext('2d');
    if (!context) {
        return;
    }

    var styles = getComputedStyle(document.documentElement);
    var token = function (name) {
        return styles.getPropertyValue(name).trim();
    };

    var colors = {
        paper: token('--color-paper'),
        lo: token('--point-lo'),
        mid: token('--point-mid'),
        hi: token('--point-hi'),
        found: token('--color-accent')
    };

    function random(seed) {
        return function () {
            seed |= 0;
            seed = (seed + 0x6d2b79f5) | 0;
            var t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
            t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }

    var rand = random(20261202);
    var stops = [
        { x: -0.82, z: 0.62 },
        { x: -0.08, z: 0.12 },
        { x: 0.78, z: -0.58 }
    ];
    var points = [];

    function height(x, z) {
        return 0.16 * Math.sin(3.1 * x) + 0.11 * Math.cos(3.8 * z) + 0.07 * Math.sin(2.2 * x + 2.9 * z);
    }

    for (var i = 0; i < 2400; i += 1) {
        var x = rand() * 2.1 - 1.05;
        var z = rand() * 2.1 - 1.05;
        points.push({ x: x, z: z, y: height(x, z), found: false });
    }

    for (var leg = 0; leg < stops.length - 1; leg += 1) {
        var from = stops[leg];
        var to = stops[leg + 1];
        for (var step = 0; step < 130; step += 1) {
            var ratio = step / 130;
            var px = from.x + (to.x - from.x) * ratio + (rand() - 0.5) * 0.03;
            var pz = from.z + (to.z - from.z) * ratio + (rand() - 0.5) * 0.03;
            points.push({ x: px, z: pz, y: height(px, pz) + 0.02, found: true });
        }
    }

    var width = 0;
    var heightPx = 0;
    var angle = 0;
    var lastFrame = 0;
    var sweepPhase = 0;
    var running = false;
    var visible = false;
    var held = false;
    var hovered = false;
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)');

    function resize() {
        var rect = canvas.getBoundingClientRect();
        var ratio = Math.min(window.devicePixelRatio || 1, 2);
        width = Math.max(1, Math.round(rect.width));
        heightPx = Math.max(1, Math.round(rect.height));
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(heightPx * ratio);
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
    }

    function shade(value) {
        if (value < 0.42) {
            return colors.lo;
        }
        if (value < 0.74) {
            return colors.mid;
        }
        return colors.hi;
    }

    function draw() {
        var scale = Math.min(width, heightPx) * 0.72;
        var centerX = width * 0.5;
        var centerY = heightPx * 0.5;
        var cosine = Math.cos(angle);
        var sine = Math.sin(angle);
        var sweep = sweepPhase * 2.8 - 1.4;

        context.fillStyle = colors.paper;
        context.fillRect(0, 0, width, heightPx);

        var ordered = points.slice().sort(function (a, b) {
            var da = a.x * sine + a.z * cosine;
            var db = b.x * sine + b.z * cosine;
            return da - db;
        });

        for (var index = 0; index < ordered.length; index += 1) {
            var point = ordered[index];
            var depth = point.x * sine + point.z * cosine;
            var lateral = point.x * cosine - point.z * sine;
            var sx = centerX + lateral * scale;
            var sy = centerY + depth * scale * 0.46 - point.y * scale * 0.95;
            if (sx < 0 || sx > width || sy < 0 || sy > heightPx) {
                continue;
            }

            var lit = Math.abs(lateral - sweep) < 0.09;
            var value = (point.y + 0.34) / 0.68;
            context.globalAlpha = Math.max(0.28, 1 - Math.max(0, depth + 0.8) * 0.42);
            context.fillStyle = point.found ? colors.found : lit ? colors.hi : shade(value);
            var size = point.found ? 2.2 : lit ? 1.9 : 1.25;
            context.fillRect(sx, sy, size, size);
        }
        context.globalAlpha = 1;
    }

    function frame(now) {
        if (!running) {
            return;
        }
        var elapsed = lastFrame ? Math.min(now - lastFrame, 100) : 0;
        lastFrame = now;
        angle += (elapsed / 120000) * Math.PI * 2;
        sweepPhase = (sweepPhase + elapsed / 7000) % 1;
        draw();
        window.requestAnimationFrame(frame);
    }

    function sync() {
        var shouldRun = visible && !held && !hovered && !reduce.matches && !document.hidden;
        if (shouldRun === running) {
            return;
        }
        running = shouldRun;
        if (running) {
            lastFrame = 0;
            window.requestAnimationFrame(frame);
        } else {
            draw();
        }
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            held = !held;
            toggle.setAttribute('aria-pressed', String(held));
            toggle.textContent = held ? (figure.dataset.scanResume || 'Resume scan') : (figure.dataset.scanPause || 'Pause scan');
            sync();
        });
    }

    ['pointerenter', 'focusin'].forEach(function (event) {
        figure.addEventListener(event, function () { hovered = true; sync(); });
    });
    ['pointerleave', 'focusout'].forEach(function (event) {
        figure.addEventListener(event, function () { hovered = false; sync(); });
    });

    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            visible = entries[0].isIntersecting;
            sync();
        }, { threshold: 0.05 }).observe(figure);
    } else {
        visible = true;
    }

    if ('ResizeObserver' in window) {
        new ResizeObserver(function () { resize(); draw(); }).observe(canvas);
    } else {
        window.addEventListener('resize', function () { resize(); draw(); });
    }

    reduce.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);

    resize();
    sweepPhase = 0.42;
    draw();
    sync();
}());
