// Seasonal decoration and the automatic day/night cycle.
// Season comes from the local month; the night factor (0..1) is interpolated through
// dawn and sunset windows and exposed as the --night CSS variable.
(function () {
    'use strict';

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var KINDS = { winter: 'snow', spring: 'petal', summer: 'fly', autumn: 'leaf' };
    var COUNTS = { snow: 16, petal: 11, fly: 9, leaf: 13 };

    function monthSeason() {
        var month = new Date().getMonth() + 1;
        if (month === 12 || month <= 2) {
            return 'winter';
        }
        if (month <= 5) {
            return 'spring';
        }
        if (month <= 8) {
            return 'summer';
        }
        return 'autumn';
    }

    function buildSeason() {
        var season = monthSeason();
        var kind = KINDS[season];
        document.body.setAttribute('data-season', season);

        var layer = document.createElement('div');
        layer.className = 'season-layer is-' + kind;
        layer.setAttribute('aria-hidden', 'true');

        var count = reduced ? Math.max(4, Math.round(COUNTS[kind] / 2)) : COUNTS[kind];
        if (window.innerWidth < 480) {
            count = Math.max(4, Math.round(count * 0.6));
        }
        for (var i = 0; i < count; i++) {
            var particle = document.createElement('i');
            particle.className = 'sp sp-' + kind;
            particle.style.left = (Math.random() * 100).toFixed(2) + '%';
            particle.style.animationDelay = '-' + (Math.random() * 16).toFixed(2) + 's';
            particle.style.animationDuration = ((reduced ? 30 : 17) + Math.random() * 15).toFixed(1) + 's';
            particle.style.setProperty('--sp-size', (5 + Math.random() * 7).toFixed(1) + 'px');
            particle.style.setProperty('--sp-drift', (Math.random() * 70 - 35).toFixed(0) + 'px');
            layer.appendChild(particle);
        }
        document.body.appendChild(layer);
    }

    // 0 = full day, 1 = full night. The value is interpolated through the dawn and
    // sunset windows so the palette drifts instead of flipping.
    function smoothStep(t) {
        t = Math.min(1, Math.max(0, t));
        return t * t * (3 - 2 * t);
    }

    function nightFactor(date) {
        var hour = date.getHours() + date.getMinutes() / 60;
        if (hour < 5 || hour >= 21) {
            return 1;
        }
        if (hour < 7.5) {
            return 1 - smoothStep((hour - 5) / 2.5);
        }
        if (hour < 17.5) {
            return 0;
        }
        return smoothStep((hour - 17.5) / 3.5);
    }

    function applyNight() {
        var factor = nightFactor(new Date());
        var twilight = 1 - Math.abs(2 * factor - 1);
        document.documentElement.style.setProperty('--night', factor.toFixed(3));
        document.documentElement.style.setProperty('--twilight', twilight.toFixed(3));
    }

    applyNight();
    buildSeason();
    window.setInterval(applyNight, 30000);
}());
