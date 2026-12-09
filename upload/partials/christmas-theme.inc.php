<?php
/**
 * Tema sutil de Navidad (nieve en canvas + gorrito SVG sobre el logo).
 * Controlado por la constante CHRISTMAS_THEME en config.php.
 */
if (!defined('CHRISTMAS_THEME') || !CHRISTMAS_THEME) {
    return;
}
?>
<style id="xmas-theme-styles">
#xmas-snow-canvas {
    position: fixed;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    z-index: 9999;
}

.sidebar-brand-logo,
.topbar .profile-brand .brand-logo-wrap,
.support-header-left,
.agent-login-brand {
    position: relative !important;
    overflow: visible !important;
}

.support-header-left,
.agent-login-brand {
    display: inline-block;
}

.xmas-santa-hat {
    position: absolute;
    pointer-events: none;
    z-index: 10;
    transform: rotate(-18deg);
    transform-origin: center bottom;
    filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.24));
    user-select: none;
}

.sidebar-brand-logo .xmas-santa-hat {
    top: -11px;
    left: 2px;
    width: 30px;
    height: 26px;
}

.topbar .profile-brand .brand-logo-wrap .xmas-santa-hat {
    top: -5px;
    left: -9px;
    width: 24px;
    height: 21px;
}

.support-header-left .xmas-santa-hat {
    top: -12px;
    left: -10px;
    width: 34px;
    height: 30px;
}

.agent-login-brand .xmas-santa-hat {
    top: -13px;
    left: -10px;
    width: 34px;
    height: 30px;
}
</style>
<canvas id="xmas-snow-canvas" aria-hidden="true"></canvas>
<script id="xmas-theme-script">
(function () {
    if (window.__xmasThemeInit) return;
    window.__xmasThemeInit = true;

    // 1. Gorrito SVG minimalista sobre el logo principal visible
    var hatSvg = '<svg class="xmas-santa-hat" viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        + '<path d="M12 40C14 20 26 8 43 10C48 10.6 52 13 54 17C46 16 40 20 38 26C36.5 30.5 40 35 45 40H12Z" fill="#dc2626"/>'
        + '<path d="M12 40C15 24 23 14 35 11C28 16 24 25 24 40H12Z" fill="#b91c1c" opacity="0.35"/>'
        + '<circle cx="55" cy="18" r="6.5" fill="#ffffff"/>'
        + '<rect x="7" y="37" width="42" height="10" rx="5" fill="#ffffff"/>'
        + '</svg>';

    var targets = document.querySelectorAll(
        '.sidebar-brand-logo, .topbar .profile-brand .brand-logo-wrap, .support-header-left, .agent-login-brand'
    );
    for (var i = 0; i < targets.length; i++) {
        var el = targets[i];
        if (!el.querySelector('.xmas-santa-hat')) {
            el.insertAdjacentHTML('beforeend', hatSvg);
        }
    }

    // 2. Nieve sutil en canvas (pausa si la pestaña está oculta)
    var canvas = document.getElementById('xmas-snow-canvas');
    if (!canvas || !canvas.getContext) return;

    var ctx = canvas.getContext('2d');
    var width = 0;
    var height = 0;
    var dpr = Math.min(window.devicePixelRatio || 1, 2);
    var flakes = [];
    var rafId = null;

    function resize() {
        width = window.innerWidth;
        height = window.innerHeight;
        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function createFlake(randomY) {
        return {
            x: Math.random() * width,
            y: randomY ? Math.random() * height : -10,
            r: 1.3 + Math.random() * 2.2,
            speedY: 0.45 + Math.random() * 0.85,
            swayAmp: 0.25 + Math.random() * 0.55,
            swayPhase: Math.random() * Math.PI * 2,
            swaySpeed: 0.01 + Math.random() * 0.015,
            alpha: 0.42 + Math.random() * 0.42
        };
    }

    function initFlakes() {
        var count = width < 768 ? 24 : 40;
        flakes = [];
        for (var j = 0; j < count; j++) {
            flakes.push(createFlake(true));
        }
    }

    function isDarkSurface() {
        var b = document.body;
        return !!(b && (b.classList.contains('dark-mode') || b.classList.contains('agent-login')));
    }

    function draw() {
        if (document.hidden) {
            rafId = null;
            return;
        }
        var dark = isDarkSurface();
        ctx.clearRect(0, 0, width, height);
        ctx.shadowColor = dark ? 'rgba(15, 23, 42, 0.35)' : 'rgba(51, 65, 85, 0.45)';
        ctx.shadowBlur = dark ? 3 : 4;

        for (var k = 0; k < flakes.length; k++) {
            var f = flakes[k];
            f.swayPhase += f.swaySpeed;
            f.y += f.speedY;
            f.x += Math.sin(f.swayPhase) * f.swayAmp;

            if (f.y > height + 8) {
                flakes[k] = createFlake(false);
                continue;
            }
            if (f.x > width + 8) f.x = -8;
            else if (f.x < -8) f.x = width + 8;

            ctx.beginPath();
            ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
            ctx.fillStyle = dark
                ? ('rgba(255, 255, 255, ' + f.alpha.toFixed(2) + ')')
                : ('rgba(226, 238, 252, ' + Math.min(0.95, f.alpha + 0.15).toFixed(2) + ')');
            ctx.fill();
        }

        rafId = window.requestAnimationFrame(draw);
    }

    resize();
    initFlakes();
    draw();

    var resizeTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            resize();
            initFlakes();
        }, 150);
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && rafId === null) {
            draw();
        }
    });
})();
</script>
