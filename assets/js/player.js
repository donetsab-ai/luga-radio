(function () {
    'use strict';

    var audio = document.getElementById('radio-audio');
    var playButton = document.getElementById('play-toggle');
    var streamSelect = document.getElementById('stream-quality');
    var volume = document.getElementById('volume');
    var equalizer = document.getElementById('player-equalizer');
    var status = document.getElementById('player-status');
    var menuToggle = document.querySelector('.menu-toggle');
    var navigation = document.getElementById('site-navigation');
    var returnLiveButton = document.getElementById('return-live');
    var trackTicker = document.getElementById('player-track-ticker');
    var trackTitle = document.getElementById('player-track-title');
    var trackTickerTrack = trackTicker ? trackTicker.querySelector('.player-track-ticker-track') : null;
    var radioUrl = audio ? audio.getAttribute('src') : '';
    var isRadioSource = true;
    var visualizerCanvas = equalizer;
    var visualizerContext = null;
    var audioContext = null;
    var audioAnalyser = null;
    var visualizerSource = null;
    var visualizerMute = null;
    var visualizerStream = null;
    var visualizerTrack = null;
    var visualizerFrame = null;
    var waveformData = null;
    var visualizerLevel = 0;
    var visualizerPhase = 0;
    var visualizerLastFrame = 0;
    var visualizerUnavailable = false;
    var captureMutedWarningShown = false;
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Live stream auto-reconnect settings.
    var RECONNECT_WINDOW_MS = 10 * 60 * 1000;   // keep trying this long after the first failure
    var RECONNECT_MAX_DELAY_MS = 15000;         // upper bound of the backoff delay
    var CONNECT_TIMEOUT_MS = 12000;             // an attempt without sound after this long counts as failed
    var STALL_TIMEOUT_MS = 8000;                // no playback progress for this long means a frozen stream
    var STABLE_PLAY_MS = 10000;                 // continuous playback needed to reset the reconnect counters
    var WATCHDOG_INTERVAL_MS = 2000;
    var PAUSE_GUARD_MS = 1000;                  // pause events right after a programmatic source change are not user pauses

    var wantPlaying = false;                    // the listener wants sound (set by play, cleared by a real pause)
    var reconnectTimer = null;
    var reconnectAttempts = 0;
    var reconnectStartedAt = 0;
    var suppressPauseUntil = 0;
    var lastProgressTime = 0;
    var lastProgressAt = Date.now();
    var playingSince = 0;

    function reportVisualizerUnavailable(reason) {
        if (!visualizerUnavailable) {
            console.warn('LRadio audio visualizer unavailable:', reason);
            visualizerUnavailable = true;
        }
    }

    function prepareVisualizer() {
        var AudioContextConstructor;

        if (!audio || !visualizerCanvas || reducedMotion || audioAnalyser || visualizerUnavailable) {
            return;
        }

        AudioContextConstructor = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextConstructor || (!audio.captureStream && !audio.mozCaptureStream)) {
            reportVisualizerUnavailable('This browser does not support media capture for visualization.');
            return;
        }

        try {
            audioContext = new AudioContextConstructor();
            audioAnalyser = audioContext.createAnalyser();
            audioAnalyser.fftSize = 2048;
            audioAnalyser.smoothingTimeConstant = 0.88;
            waveformData = new Uint8Array(audioAnalyser.fftSize);
            visualizerContext = visualizerCanvas.getContext('2d');
            if (!visualizerContext) {
                reportVisualizerUnavailable('Canvas 2D is unavailable.');
                audioAnalyser = null;
                return;
            }
        } catch (error) {
            reportVisualizerUnavailable(error);
            audioAnalyser = null;
            return;
        }

        if (audioContext.state === 'suspended') {
            audioContext.resume().then(null, reportVisualizerUnavailable);
        }
    }

    function resetVisualizer() {
        if (visualizerFrame !== null) {
            window.cancelAnimationFrame(visualizerFrame);
            visualizerFrame = null;
        }
        if (equalizer) {
            equalizer.className = 'equalizer';
        }
        if (visualizerCanvas && visualizerContext) {
            visualizerContext.setTransform(1, 0, 0, 1, 0, 0);
            visualizerContext.clearRect(0, 0, visualizerCanvas.width, visualizerCanvas.height);
        }
        visualizerLevel = 0;
        visualizerLastFrame = 0;
    }

    function warnAboutMutedCapture() {
        resetVisualizer();
        if (!captureMutedWarningShown) {
            console.warn('LRadio audio visualizer capture is muted, possibly due to cross-origin stream restrictions.');
            captureMutedWarningShown = true;
        }
    }

    function drawVisualizer() {
        var width;
        var height;
        var pixelRatio;
        var timestamp = new Date().getTime();
        var deltaTime = visualizerLastFrame ? Math.min(100, timestamp - visualizerLastFrame) : 16;
        var squareSum = 0;
        var sample;
        var targetLevel;
        var smoothing;
        var amplitude;
        var hasAudioSignal;
        var x;
        var progress;
        var wave;
        var i;

        if (!audio || audio.paused || !audioAnalyser || !waveformData || !visualizerContext) {
            resetVisualizer();
            return;
        }

        audioAnalyser.getByteTimeDomainData(waveformData);
        for (i = 0; i < waveformData.length; i += 1) {
            sample = (waveformData[i] - 128) / 128;
            squareSum += sample * sample;
        }
        targetLevel = Math.sqrt(squareSum / waveformData.length);
        smoothing = 1 - Math.exp(-deltaTime / (targetLevel > visualizerLevel ? 240 : 650));
        visualizerLevel += (targetLevel - visualizerLevel) * smoothing;
        hasAudioSignal = visualizerLevel > .018;
        visualizerLastFrame = timestamp;
        visualizerPhase += deltaTime * .0007;

        width = visualizerCanvas.clientWidth;
        height = visualizerCanvas.clientHeight;
        pixelRatio = window.devicePixelRatio || 1;
        if (visualizerCanvas.width !== Math.round(width * pixelRatio) ||
                visualizerCanvas.height !== Math.round(height * pixelRatio)) {
            visualizerCanvas.width = Math.round(width * pixelRatio);
            visualizerCanvas.height = Math.round(height * pixelRatio);
        }
        visualizerContext.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
        visualizerContext.clearRect(0, 0, width, height);
        equalizer.className = hasAudioSignal ? 'equalizer is-active' : 'equalizer';

        if (hasAudioSignal && width > 0 && height > 0) {
            amplitude = Math.min(8, Math.max(0, (visualizerLevel - .018) * 68));
            visualizerContext.beginPath();
            for (i = 0; i <= 48; i += 1) {
                progress = i / 48;
                x = progress * width;
                wave = Math.sin(progress * Math.PI * 4 + visualizerPhase) * .72 +
                    Math.sin(progress * Math.PI * 2 - visualizerPhase * .65) * .28;
                if (i === 0) {
                    visualizerContext.moveTo(x, height / 2 - wave * amplitude);
                } else {
                    visualizerContext.lineTo(x, height / 2 - wave * amplitude);
                }
            }
            visualizerContext.lineWidth = 0.8;
            visualizerContext.strokeStyle = 'rgba(255, 255, 255, 0.22)';
            visualizerContext.shadowColor = 'rgba(255, 255, 255, 0.08)';
            visualizerContext.shadowBlur = 1;
            visualizerContext.stroke();
        }

        visualizerFrame = window.requestAnimationFrame(drawVisualizer);
    }

    function startVisualizer() {
        var capture;

        if (!audio || audio.paused || !audioAnalyser || reducedMotion || visualizerUnavailable) {
            return;
        }

        if (!visualizerStream) {
            capture = audio.captureStream || audio.mozCaptureStream;
            try {
                visualizerStream = capture.call(audio);
                visualizerTrack = visualizerStream.getAudioTracks()[0];
                if (!visualizerTrack) {
                    reportVisualizerUnavailable('The playing stream did not expose an audio track.');
                    visualizerStream = null;
                    return;
                }
                visualizerTrack.addEventListener('mute', warnAboutMutedCapture, false);
                visualizerTrack.addEventListener('unmute', function () {
                    if (!audio.paused) {
                        startVisualizer();
                    }
                }, false);
            } catch (error) {
                reportVisualizerUnavailable(error);
                return;
            }
        }

        if (visualizerTrack.muted) {
            warnAboutMutedCapture();
            return;
        }

        if (!visualizerSource) {
            try {
                visualizerSource = audioContext.createMediaStreamSource(visualizerStream);
                visualizerSource.connect(audioAnalyser);
                visualizerMute = audioContext.createGain();
                visualizerMute.gain.value = 0;
                audioAnalyser.connect(visualizerMute);
                visualizerMute.connect(audioContext.destination);
            } catch (error) {
                reportVisualizerUnavailable(error);
                return;
            }
        }

        if (audioContext.state !== 'running') {
            audioContext.resume().then(startVisualizer, reportVisualizerUnavailable);
            return;
        }
        if (visualizerFrame === null) {
            drawVisualizer();
        }
    }

    // --- Equalizer ------------------------------------------------------------
    // 20 peaking bands (32 Hz … 16 kHz) inside the Web Audio graph, with a live spectrum.
    // Applies to the browser only; the stream is untouched. Settings persist locally.
    var EQ_BAND_CHOICES = [6, 10, 20];
    var eqBandCount = 10;
    var EQ_MIN_GAIN = -12;
    var EQ_MAX_GAIN = 12;
    var EQ_Q = 3;
    var EQ_STORAGE = 'lradio_eq';
    var eqPanel = document.getElementById('eq-panel');
    var eqToggle = document.getElementById('eq-toggle');
    var eqPower = document.getElementById('eq-power');
    var eqPowerLabel = eqPower ? eqPower.querySelector('[data-eq-power-label]') : null;
    var eqBandsBox = document.getElementById('eq-bands');
    var eqBandCountSelect = document.getElementById('eq-band-count');
    var eqSpectrum = document.getElementById('eq-spectrum');
    var eqPreset = document.getElementById('eq-preset');
    var eqReset = document.getElementById('eq-reset');
    var eqClose = document.getElementById('eq-close');
    var eqSource = null;
    var eqFilters = [];
    var eqAnalyser = null;
    var eqOutput = null;
    var eqDryGain = null;
    var eqWetGain = null;
    var eqSpectrumData = null;
    var eqSpectrumCtx = null;
    var eqSpectrumFrame = null;
    var eqSpectrumLine = [];
    var eqValues = [];
    var eqSliders = [];
    var eqEnabled = false;
    var eqReady = false;

    // Presets are defined on a normalised 0…1 axis so they fit any band count.
    var EQ_PRESETS = {
        flat: function () {
            return 0;
        },
        bass: function (t) {
            return Math.round(12 * Math.pow(1 - t, 2));
        },
        trance: function (t) {
            return Math.round(8 * Math.pow(1 - t, 1.6) + 6 * t * t - 3 * Math.sin(t * Math.PI));
        },
        vocal: function (t) {
            return Math.round(10 * Math.exp(-Math.pow((t - 0.45) / 0.16, 2)) - 2 * (1 - t));
        },
        night: function (t) {
            return Math.round(8 * Math.pow(1 - t, 2) - 7 * Math.pow(t, 1.4));
        }
    };

    function eqFrequency(index) {
        return 32 * Math.pow(500, index / (eqBandCount - 1));
    }

    function eqFormatFrequency(value) {
        if (value >= 1000) {
            var thousands = value / 1000;
            return (thousands >= 10 ? thousands.toFixed(0) : thousands.toFixed(1)) + 'k';
        }
        return String(Math.round(value));
    }

    function eqBandLabel(index) {
        var value = eqValues[index] || 0;
        return (value > 0 ? '+' : '') + value;
    }

    function saveEq() {
        try {
            localStorage.setItem(EQ_STORAGE, JSON.stringify({ on: eqEnabled, count: eqBandCount, values: eqValues }));
        } catch (error) {
            /* private mode */
        }
    }

    function loadEq() {
        var saved = null;
        eqValues = [];
        try {
            var raw = localStorage.getItem(EQ_STORAGE);
            saved = raw ? JSON.parse(raw) : null;
        } catch (error) {
            saved = null;
        }
        if (saved && saved.count && EQ_BAND_CHOICES.indexOf(Number(saved.count)) !== -1) {
            eqBandCount = Number(saved.count);
        }
        if (eqBandCountSelect) {
            eqBandCountSelect.value = String(eqBandCount);
        }
        for (var i = 0; i < eqBandCount; i++) {
            var value = (saved && saved.values && typeof saved.values[i] === 'number') ? saved.values[i] : 0;
            eqValues.push(Math.max(EQ_MIN_GAIN, Math.min(EQ_MAX_GAIN, Math.round(value))));
        }
        return !!(saved && saved.on);
    }

    function buildEqBands(force) {
        if (!eqBandsBox) {
            return;
        }
        if (eqSliders.length && !force) {
            return;
        }
        if (force) {
            eqBandsBox.innerHTML = '';
            eqSliders = [];
        }
        for (var i = 0; i < eqBandCount; i++) {
            var row = document.createElement('label');
            row.className = 'eq-band';
            var output = document.createElement('span');
            output.className = 'eq-band-value';
            output.textContent = eqBandLabel(i);
            var input = document.createElement('input');
            input.type = 'range';
            input.min = String(EQ_MIN_GAIN);
            input.max = String(EQ_MAX_GAIN);
            input.step = '1';
            input.value = String(eqValues[i] || 0);
            input.setAttribute('data-band', String(i));
            input.setAttribute('aria-label', eqFormatFrequency(eqFrequency(i)) + ' Hz');
            var name = document.createElement('span');
            name.className = 'eq-band-freq';
            name.textContent = eqFormatFrequency(eqFrequency(i));
            input.addEventListener('input', function () {
                onEqInput(this);
            });
            input.addEventListener('dblclick', function () {
                this.value = '0';
                onEqInput(this);
            });
            eqSliders.push(input);
            row.appendChild(output);
            row.appendChild(input);
            row.appendChild(name);
            eqBandsBox.appendChild(row);
        }
    }

    function onEqInput(input) {
        var index = parseInt(input.getAttribute('data-band'), 10);
        if (isNaN(index) || index < 0 || index >= eqBandCount) {
            return;
        }
        var value = Math.max(EQ_MIN_GAIN, Math.min(EQ_MAX_GAIN, parseInt(input.value, 10) || 0));
        eqValues[index] = value;
        var label = input.parentNode.querySelector('.eq-band-value');
        if (label) {
            label.textContent = eqBandLabel(index);
        }
        if (eqFilters[index]) {
            eqFilters[index].gain.value = value;
        }
        if (eqPreset) {
            eqPreset.value = 'custom';
        }
        saveEq();
    }

    function applyEqPreset(name) {
        var preset = EQ_PRESETS[name];
        if (!preset) {
            return;
        }
        eqValues = [];
        for (var i = 0; i < eqBandCount; i++) {
            var t = eqBandCount > 1 ? i / (eqBandCount - 1) : 0;
            eqValues.push(Math.max(EQ_MIN_GAIN, Math.min(EQ_MAX_GAIN, Math.round(preset(t)))));
        }
        for (var j = 0; j < eqSliders.length; j++) {
            eqSliders[j].value = String(eqValues[j] || 0);
            var label = eqSliders[j].parentNode.querySelector('.eq-band-value');
            if (label) {
                label.textContent = eqBandLabel(j);
            }
            if (eqFilters[j]) {
                eqFilters[j].gain.value = eqValues[j] || 0;
            }
        }
        if (eqPreset) {
            eqPreset.value = name;
        }
        saveEq();
    }

    // Changing the band count keeps the current curve: values are resampled
    // linearly onto the new frequency grid.
    function setEqBandCount(count) {
        count = parseInt(count, 10);
        if (EQ_BAND_CHOICES.indexOf(count) === -1) {
            count = 10;
        }
        if (count === eqBandCount) {
            return;
        }
        var previous = eqValues.slice();
        var previousCount = eqBandCount;
        eqBandCount = count;
        var next = [];
        for (var i = 0; i < count; i++) {
            var t = count > 1 ? i / (count - 1) : 0;
            var position = t * (previousCount - 1);
            var low = Math.floor(position);
            var high = Math.min(previousCount - 1, low + 1);
            var mix = position - low;
            next.push(Math.round((previous[low] || 0) * (1 - mix) + (previous[high] || 0) * mix));
        }
        eqValues = next;
        buildEqBands(true);
        if (eqReady) {
            rebuildEqChain();
        }
        saveEq();
    }

    function ensureEqGraph() {
        if (eqReady) {
            return true;
        }
        var Context = window.AudioContext || window.webkitAudioContext;
        if (!audio || !Context) {
            return false;
        }
        try {
            if (!audioContext) {
                audioContext = new Context();
            }
            eqSource = audioContext.createMediaElementSource(audio);
            eqOutput = audioContext.createGain();
            eqAnalyser = audioContext.createAnalyser();
            eqDryGain = audioContext.createGain();
            eqWetGain = audioContext.createGain();
            eqDryGain.gain.value = eqEnabled ? 0 : 1;
            eqWetGain.gain.value = eqEnabled ? 1 : 0;
            eqDryGain.connect(eqAnalyser);
            eqWetGain.connect(eqAnalyser);
            eqAnalyser.fftSize = 2048;
            eqAnalyser.smoothingTimeConstant = 0.82;
            eqSpectrumData = new Uint8Array(eqAnalyser.frequencyBinCount);
            eqAnalyser.connect(eqOutput);
            eqOutput.connect(audioContext.destination);
            buildEqChain();
            eqReady = true;
            return true;
        } catch (error) {
            console.warn('Equalizer unavailable:', error);
            return false;
        }
    }

    // Builds the filter chain for the current band count. Both paths (dry and filtered) stay
    // wired to the analyser all the time; switching just crossfades their gains.
    function buildEqChain() {
        if (!eqSource || !eqAnalyser || !eqWetGain || !eqDryGain) {
            return;
        }
        try {
            eqSource.disconnect();
        } catch (error) {
            /* not connected yet */
        }
        for (var i = 0; i < eqFilters.length; i++) {
            try {
                eqFilters[i].disconnect();
            } catch (error) {
                /* not connected yet */
            }
        }
        eqFilters = [];
        var previous = eqSource;
        for (var index = 0; index < eqBandCount; index++) {
            var filter = audioContext.createBiquadFilter();
            filter.type = 'peaking';
            filter.frequency.value = eqFrequency(index);
            filter.Q.value = EQ_Q;
            filter.gain.value = eqValues[index] || 0;
            previous.connect(filter);
            previous = filter;
            eqFilters.push(filter);
        }
        previous.connect(eqWetGain);
        eqSource.connect(eqDryGain);
    }

    function applyEqMix(enabled) {
        if (!eqDryGain || !eqWetGain || !audioContext) {
            return;
        }
        var now = audioContext.currentTime;
        var dry = enabled ? 0 : 1;
        var wet = enabled ? 1 : 0;
        if (eqDryGain.gain.setTargetAtTime) {
            eqDryGain.gain.setTargetAtTime(dry, now, 0.02);
            eqWetGain.gain.setTargetAtTime(wet, now, 0.02);
        } else {
            eqDryGain.gain.value = dry;
            eqWetGain.gain.value = wet;
        }
    }

    function rebuildEqChain() {
        buildEqChain();
    }

    function setEqEnabled(enabled) {
        if (enabled && !ensureEqGraph()) {
            enabled = false;
        }
        eqEnabled = enabled && eqReady;
        if (eqReady) {
            applyEqMix(eqEnabled);
        }
        if (eqPower) {
            eqPower.setAttribute('aria-pressed', eqEnabled ? 'true' : 'false');
        }
        if (eqToggle) {
            eqToggle.setAttribute('aria-pressed', eqEnabled ? 'true' : 'false');
        }
        if (eqPowerLabel) {
            eqPowerLabel.textContent = eqEnabled ? 'On' : 'Off';
        }
        if (eqEnabled && audioContext && audioContext.state !== 'running') {
            audioContext.resume();
        }
        if (eqPanel && !eqPanel.hidden) {
            startEqSpectrum();
        } else {
            stopEqSpectrum();
        }
        saveEq();
    }

    function startEqSpectrum() {
        if (eqSpectrumFrame !== null || !eqAnalyser || !eqSpectrum || !eqPanel || eqPanel.hidden) {
            return;
        }
        if (!eqSpectrumCtx) {
            eqSpectrumCtx = eqSpectrum.getContext('2d');
        }
        if (!eqSpectrumCtx) {
            return;
        }
        var draw = function () {
            var width = eqSpectrum.clientWidth;
            var height = eqSpectrum.clientHeight;
            var ratio = window.devicePixelRatio || 1;
            if (eqSpectrum.width !== Math.round(width * ratio) || eqSpectrum.height !== Math.round(height * ratio)) {
                eqSpectrum.width = Math.round(width * ratio);
                eqSpectrum.height = Math.round(height * ratio);
                eqSpectrumLine = [];
            }
            eqSpectrumCtx.setTransform(ratio, 0, 0, ratio, 0, 0);
            eqSpectrumCtx.clearRect(0, 0, width, height);

            // 0 dB and gain grid lines behind the curve.
            eqSpectrumCtx.strokeStyle = 'rgba(255, 255, 255, .06)';
            eqSpectrumCtx.lineWidth = 1;
            for (var g = 0; g <= 4; g++) {
                var gridY = Math.round(height * g / 4) + 0.5;
                eqSpectrumCtx.beginPath();
                eqSpectrumCtx.moveTo(0, gridY);
                eqSpectrumCtx.lineTo(width, gridY);
                eqSpectrumCtx.stroke();
            }

            if (!width || !height || !audio || audio.paused || !eqSpectrumData) {
                eqSpectrumFrame = window.requestAnimationFrame(draw);
                return;
            }

            eqAnalyser.getByteFrequencyData(eqSpectrumData);
            var nyquist = (eqAnalyser.context.sampleRate || 44100) / 2;
            var points = Math.max(32, Math.min(110, Math.round(width / 6)));
            var lastIndex = eqSpectrumData.length - 1;
            var xs = [];
            var ys = [];
            for (var i = 0; i < points; i++) {
                var frequency = 32 * Math.pow(500, i / (points - 1));
                var bin = Math.min(lastIndex, Math.round(frequency / nyquist * lastIndex));
                var level = (eqSpectrumData[bin] || 0) / 255;
                var previous = eqSpectrumLine[i] || 0;
                level = previous + (level - previous) * 0.3;
                eqSpectrumLine[i] = level;
                xs.push(i * (width / (points - 1)));
                ys.push(height - Math.max(0.012, level) * height);
            }

            var gradient = eqSpectrumCtx.createLinearGradient(0, 0, 0, height);
            gradient.addColorStop(0, 'rgba(249, 117, 25, .34)');
            gradient.addColorStop(1, 'rgba(249, 117, 25, .02)');
            eqSpectrumCtx.beginPath();
            eqSpectrumCtx.moveTo(xs[0], height);
            for (var p = 0; p < points; p++) {
                eqSpectrumCtx.lineTo(xs[p], ys[p]);
            }
            eqSpectrumCtx.lineTo(xs[points - 1], height);
            eqSpectrumCtx.closePath();
            eqSpectrumCtx.fillStyle = gradient;
            eqSpectrumCtx.fill();

            eqSpectrumCtx.beginPath();
            eqSpectrumCtx.moveTo(xs[0], ys[0]);
            for (var q = 1; q < points; q++) {
                eqSpectrumCtx.lineTo(xs[q], ys[q]);
            }
            eqSpectrumCtx.strokeStyle = 'rgba(255, 149, 64, .95)';
            eqSpectrumCtx.lineWidth = 1.5;
            eqSpectrumCtx.stroke();

            eqSpectrumFrame = window.requestAnimationFrame(draw);
        };
        draw();
    }

    function stopEqSpectrum() {
        if (eqSpectrumFrame !== null) {
            window.cancelAnimationFrame(eqSpectrumFrame);
            eqSpectrumFrame = null;
        }
    }

    function openEqPanel() {
        if (!eqPanel || !eqToggle) {
            return;
        }
        eqPanel.hidden = false;
        eqToggle.setAttribute('aria-expanded', 'true');
        // The meter needs the audio graph even while the processing itself is off.
        ensureEqGraph();
        if (audioContext && audioContext.state !== 'running') {
            audioContext.resume();
        }
        startEqSpectrum();
    }

    function closeEqPanel() {
        if (!eqPanel || !eqToggle) {
            return;
        }
        eqPanel.hidden = true;
        eqToggle.setAttribute('aria-expanded', 'false');
        stopEqSpectrum();
    }

    // The player button only opens/closes the panel; the power switch lives inside it.
    function toggleEqPanel() {
        if (!eqPanel) {
            return;
        }
        if (eqPanel.hidden) {
            openEqPanel();
        } else {
            closeEqPanel();
        }
    }

    function setStatus(message) {
        if (!status) {
            return;
        }
        status.textContent = message;
        var tone = 'is-idle';
        if (/live|playing mix/i.test(message)) {
            tone = 'is-live';
        } else if (/connect|loading|buffer|reconnect|waiting/i.test(message)) {
            tone = 'is-busy';
        } else if (/unable|unavailable|error|fail/i.test(message)) {
            tone = 'is-error';
        }
        status.className = 'player-status ' + tone;
    }

    function setTrackTitle(title) {
        var value = String(title || '').trim();
        if (!trackTicker || !trackTitle || !streamSelect) {
            return;
        }
        if (trackTitle.textContent === value) {
            updateTrackTicker();
            return;
        }
        trackTitle.textContent = value;
        trackTicker.setAttribute('aria-label', value ? 'Now playing: ' + value : 'Now playing');
        updateTrackTicker();
        restartTrackTicker();
    }

    function restartTrackTicker() {
        if (!trackTickerTrack || trackTicker.hidden) {
            return;
        }
        trackTickerTrack.style.animation = 'none';
        trackTickerTrack.offsetHeight;
        trackTickerTrack.style.animation = '';
    }

    function resizeTrackTicker() {
        if (!trackTickerTrack || !audio || audio.paused || !trackTitle || !trackTitle.textContent) {
            return;
        }
        var oldWidth = trackTickerTrack.style.getPropertyValue('--ticker-width');
        updateTrackTicker();
        if (oldWidth !== trackTickerTrack.style.getPropertyValue('--ticker-width')) {
            restartTrackTicker();
        }
    }

    function updateTrackTicker() {
        var isPlaying = audio && !audio.paused;
        var hasTrackTitle = trackTitle && String(trackTitle.textContent || '').trim() !== '';
        if (!trackTicker) {
            return;
        }
        trackTicker.hidden = !isPlaying || !hasTrackTitle;
        var shouldAnimate = isPlaying && hasTrackTitle;
        var nextClassName = 'player-track-ticker' + (shouldAnimate ? ' is-overflowing' : '');
        var classChanged = trackTicker.className !== nextClassName;
        if (classChanged) {
            trackTicker.className = nextClassName;
        }
        if (streamSelect && streamSelect.parentNode) {
            streamSelect.parentNode.className = shouldAnimate ?
                'stream-select-wrap is-playing-track' : 'stream-select-wrap';
        }
        if (trackTickerTrack && isPlaying) {
            var tickerWidth = trackTicker.clientWidth;
            if (tickerWidth > 0) {
                trackTickerTrack.style.setProperty('--ticker-width', tickerWidth + 'px');
            }
        }
        if (classChanged && shouldAnimate) {
            restartTrackTicker();
        }
    }

    function updatePlaybackState() {
        var isPlaying = audio && !audio.paused;

        if (playButton) {
            playButton.className = isPlaying ? 'play-button is-playing' : 'play-button';
            playButton.setAttribute('aria-label', isPlaying ? 'Pause radio' : 'Play radio');
            playButton.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');
        }

        if (!isPlaying) {
            resetVisualizer();
        }
        updateTrackTicker();
    }

    function cancelReconnect() {
        if (reconnectTimer !== null) {
            window.clearTimeout(reconnectTimer);
            reconnectTimer = null;
        }
        reconnectAttempts = 0;
        reconnectStartedAt = 0;
    }

    function beginSourceChange() {
        // Called before the player itself pauses/replaces the source, so the resulting pause event is not taken as a user pause.
        suppressPauseUntil = Date.now() + PAUSE_GUARD_MS;
        cancelReconnect();
    }

    function currentRadioUrl() {
        var selected = streamSelect ? streamSelect.options[streamSelect.selectedIndex] : null;
        var url = selected ? selected.getAttribute('data-url') : '';
        return url || radioUrl;
    }

    // (Re)opens the live stream from scratch and starts playback at the live edge.
    function connectRadio() {
        var url = currentRadioUrl();

        if (!audio || !url) {
            setStatus('Radio stream is unavailable');
            return false;
        }
        suppressPauseUntil = Date.now() + PAUSE_GUARD_MS;
        isRadioSource = true;
        audio.crossOrigin = 'anonymous';
        audio.src = url;
        audio.load();
        startPlayback();
        return true;
    }

    function giveUpReconnect() {
        cancelReconnect();
        wantPlaying = false;
        suppressPauseUntil = Date.now() + PAUSE_GUARD_MS;
        if (audio) {
            try {
                audio.pause();
            } catch (error) {
                // Nothing to do: the element is already unusable.
            }
        }
        setStatus('Connection lost. Press play to retry');
        updatePlaybackState();
    }

    function attemptReconnect() {
        if (!audio || !isRadioSource || !wantPlaying) {
            return;
        }
        if (navigator.onLine === false) {
            setStatus('Offline · waiting for network…');
            return;
        }
        reconnectAttempts += 1;
        setStatus('Reconnecting… (' + reconnectAttempts + ')');
        if (!connectRadio()) {
            giveUpReconnect();
            return;
        }
        // If this attempt does not produce sound in time, schedule the next one.
        reconnectTimer = window.setTimeout(function () {
            reconnectTimer = null;
            scheduleReconnect(false);
        }, CONNECT_TIMEOUT_MS);
    }

    function scheduleReconnect(immediate) {
        var now = Date.now();
        var delay;

        if (!audio || !isRadioSource || !wantPlaying) {
            return;
        }
        if (!reconnectStartedAt) {
            reconnectStartedAt = now;
        }
        if (now - reconnectStartedAt > RECONNECT_WINDOW_MS) {
            giveUpReconnect();
            return;
        }
        if (reconnectTimer !== null) {
            window.clearTimeout(reconnectTimer);
            reconnectTimer = null;
        }
        if (navigator.onLine === false) {
            // The online event (or the watchdog) resumes the attempts.
            setStatus('Offline · waiting for network…');
            return;
        }
        delay = immediate ? 500 : Math.min(RECONNECT_MAX_DELAY_MS, 1000 * Math.pow(2, reconnectAttempts));
        setStatus('Connection lost. Reconnecting…');
        reconnectTimer = window.setTimeout(function () {
            reconnectTimer = null;
            attemptReconnect();
        }, delay);
    }

    function watchdogTick() {
        var now = Date.now();
        var time;
        var stalled;

        if (!audio) {
            return;
        }
        time = audio.currentTime;
        if (audio.paused || time !== lastProgressTime) {
            lastProgressTime = time;
            lastProgressAt = now;
        }
        if (!isRadioSource || !wantPlaying) {
            return;
        }
        if (audio.paused) {
            // The listener wants sound but nothing plays and no attempt is pending (for example the stream ended).
            if (reconnectTimer === null) {
                scheduleReconnect(false);
            }
            return;
        }
        stalled = now - lastProgressAt >= STALL_TIMEOUT_MS;
        if (stalled) {
            if (reconnectTimer === null) {
                scheduleReconnect(false);
            }
            return;
        }
        if (reconnectStartedAt && playingSince && now - playingSince >= STABLE_PLAY_MS) {
            cancelReconnect();
        }
    }

    function startPlayback() {
        var result;

        wantPlaying = true;
        lastProgressAt = Date.now();
        prepareVisualizer();

        try {
            result = audio.play();
        } catch (error) {
            setStatus('Unable to start playback');
            updatePlaybackState();
            if (isRadioSource) {
                scheduleReconnect(false);
            }
            return;
        }

        if (result && typeof result.then === 'function') {
            result.then(function () {
                setStatus(isRadioSource ? 'Live' : 'Playing mix');
                updatePlaybackState();
            }, function (error) {
                if (error && error.name === 'AbortError') {
                    // Superseded by another load or pause; the newer request reports its own state.
                    return;
                }
                if (error && error.name === 'NotAllowedError') {
                    wantPlaying = false;
                    setStatus('Press play to start');
                    updatePlaybackState();
                    return;
                }
                if (isRadioSource && wantPlaying) {
                    scheduleReconnect(false);
                    updatePlaybackState();
                    return;
                }
                setStatus('Unable to start playback');
                updatePlaybackState();
            });
        } else {
            setStatus(isRadioSource ? 'Connecting…' : 'Loading mix…');
        }
    }

    function notifySourceChanged(title, isLive) {
        if (window.LRadioPlayer.onSourceChanged) {
            window.LRadioPlayer.onSourceChanged(title, isLive);
        }
    }

    function playUrl(url, title) {
        if (!audio || !url) {
            setStatus('Audio is unavailable');
            return;
        }

        beginSourceChange();
        isRadioSource = false;
        if (returnLiveButton) {
            returnLiveButton.hidden = false;
        }
        audio.removeAttribute('crossorigin');
        audio.pause();
        audio.src = url;
        audio.load();
        setStatus('Loading mix…');
        startPlayback();
        notifySourceChanged(title || 'LUGA RADIO Mix', false);
    }

    function playLive() {
        if (!audio || !streamSelect) {
            setStatus('Radio stream is unavailable');
            return;
        }

        var selected = streamSelect.options[streamSelect.selectedIndex];
        var streamUrl = selected ? selected.getAttribute('data-url') : radioUrl;
        if (!streamUrl) {
            setStatus('Radio stream is unavailable');
            return;
        }

        beginSourceChange();
        isRadioSource = true;
        if (returnLiveButton) {
            returnLiveButton.hidden = true;
        }
        audio.crossOrigin = 'anonymous';
        audio.pause();
        audio.src = streamUrl;
        audio.load();
        setStatus('Connecting…');
        startPlayback();
        notifySourceChanged('LUGA RADIO', true);
    }

    function handleStreamFailure() {
        if (isRadioSource && wantPlaying) {
            scheduleReconnect(false);
        } else {
            setStatus('Stream unavailable');
        }
        updatePlaybackState();
    }

    function handleNetworkBack() {
        var needsReconnect;

        if (!audio || !isRadioSource || !wantPlaying) {
            return;
        }
        needsReconnect = audio.paused || audio.error || audio.readyState < 3 || reconnectStartedAt;
        if (needsReconnect) {
            // The network is back: skip the remaining backoff delay and reconnect right away.
            scheduleReconnect(true);
        }
    }

    window.LRadioPlayer = {
        playUrl: playUrl,
        playLive: playLive,
        setTrackTitle: setTrackTitle,
        isRadioSource: function () {
            return isRadioSource;
        },
        onSourceChanged: null
    };

    if (audio && playButton) {
        var initialVolume = volume ? parseFloat(volume.value) : 0.8;
        audio.volume = isNaN(initialVolume) ? 0.8 : Math.max(0, Math.min(1, initialVolume));

        playButton.addEventListener('click', function () {
            if (audio.paused) {
                cancelReconnect();
                setStatus(isRadioSource ? 'Connecting…' : 'Loading mix…');
                if (isRadioSource) {
                    // Always open a fresh connection: a paused or failed live stream must resume at the live edge.
                    if (!connectRadio()) {
                        updatePlaybackState();
                    }
                } else {
                    startPlayback();
                }
            } else {
                wantPlaying = false;
                cancelReconnect();
                suppressPauseUntil = Date.now() + PAUSE_GUARD_MS;
                audio.pause();
                setStatus('Paused');
            }
        });

        audio.addEventListener('play', function () {
            // Playback resumed from outside the page button (media keys, system controls): keep the reconnect guard active.
            wantPlaying = true;
            updatePlaybackState();
        }, false);
        audio.addEventListener('pause', function () {
            // A pause that is not caused by this player, a dropped stream or an error is a real pause (media keys, system, other code).
            if (Date.now() > suppressPauseUntil && !audio.ended && !audio.error) {
                wantPlaying = false;
                cancelReconnect();
            }
            updatePlaybackState();
        }, false);
        audio.addEventListener('playing', function () {
            if (reconnectTimer !== null) {
                window.clearTimeout(reconnectTimer);
                reconnectTimer = null;
            }
            playingSince = Date.now();
            lastProgressAt = playingSince;
            setStatus(isRadioSource ? 'Live' : 'Playing mix');
            updatePlaybackState();
            startVisualizer();
            if (audioContext && audioContext.state !== 'running') {
                audioContext.resume();
            }
        }, false);
        audio.addEventListener('ended', function () {
            resetVisualizer();
            if (isRadioSource && wantPlaying) {
                // A live stream never ends on its own: the connection was dropped.
                scheduleReconnect(false);
                updatePlaybackState();
            }
        }, false);
        audio.addEventListener('waiting', function () {
            playingSince = 0;
            setStatus(isRadioSource && reconnectStartedAt ? 'Reconnecting…' : 'Buffering…');
        }, false);
        audio.addEventListener('error', handleStreamFailure, false);

        window.setInterval(watchdogTick, WATCHDOG_INTERVAL_MS);
        window.addEventListener('online', handleNetworkBack, false);
        window.addEventListener('offline', function () {
            if (isRadioSource && wantPlaying) {
                setStatus('Offline · waiting for network…');
            }
        }, false);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                watchdogTick();
                handleNetworkBack();
            }
        }, false);
    }

    if (eqToggle && eqPanel) {
        var eqWasOn = loadEq();
        buildEqBands();
        eqToggle.addEventListener('click', toggleEqPanel);
        if (eqPower) {
            eqPower.addEventListener('click', function () {
                setEqEnabled(!eqEnabled);
            });
        }
        if (eqClose) {
            eqClose.addEventListener('click', closeEqPanel);
        }
        if (eqReset) {
            eqReset.addEventListener('click', function () {
                applyEqPreset('flat');
            });
        }
        if (eqPreset) {
            eqPreset.value = 'flat';
            eqPreset.addEventListener('change', function () {
                applyEqPreset(eqPreset.value);
            });
        }
        if (eqBandCountSelect) {
            eqBandCountSelect.value = String(eqBandCount);
            eqBandCountSelect.addEventListener('change', function () {
                setEqBandCount(eqBandCountSelect.value);
            });
        }
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && eqEnabled && !eqPanel.hidden) {
                startEqSpectrum();
            }
        });
        if (eqWasOn) {
            setEqEnabled(true);
        }
    } else if (eqToggle) {
        eqToggle.hidden = true;
    }

    if (streamSelect && audio) {
        streamSelect.addEventListener('change', function () {
            var selected = streamSelect.options[streamSelect.selectedIndex];
            var streamUrl = selected.getAttribute('data-url');
            var wasPlaying = !audio.paused || (isRadioSource && wantPlaying);

            beginSourceChange();
            wantPlaying = false;
            isRadioSource = true;
            if (returnLiveButton) {
                returnLiveButton.hidden = true;
            }
            audio.crossOrigin = 'anonymous';
            audio.pause();
            audio.src = streamUrl;
            radioUrl = streamUrl;
            audio.load();
            setStatus('Ready to play');
            updatePlaybackState();

            if (wasPlaying) {
                setStatus('Connecting…');
                startPlayback();
            }
            notifySourceChanged('LUGA RADIO', true);
        });
    }

    if (volume && audio) {
        volume.addEventListener('input', function () {
            audio.volume = parseFloat(volume.value);
        });
    }

    window.addEventListener('resize', resizeTrackTicker, false);

    if (menuToggle && navigation) {
        menuToggle.addEventListener('click', function () {
            var isOpen = menuToggle.getAttribute('aria-expanded') === 'true';
            menuToggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
            menuToggle.setAttribute('aria-label', isOpen ? 'Open menu' : 'Close menu');
            navigation.className = isOpen ? 'navigation' : 'navigation is-open';
        });
    }

    if (returnLiveButton) {
        returnLiveButton.addEventListener('click', playLive, false);
    }

    updatePlaybackState();
}());
