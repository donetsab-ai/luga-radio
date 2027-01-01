(function () {
    'use strict';

    var config = window.LRadioConfig || {};
    var siteRoot = config.siteRoot || '/';
    var pageNames = config.pageNames || {};
    var googleScriptLoading = false;
    var googleInitialized = false;
    var googleNonce = '';
    var currentPage = document.body.getAttribute('data-page') || 'main';
    var requestNumber = 0;
    var adminSectionRequest = 0;
    var adminNotify = { guest: 0, guestIds: [], chat: 0, tail: [], timer: 0 };
    var residentNotify = { count: 0, timer: 0, keys: {} };
    var feedCache = {};
    var artworkCache = {};
    var pendingArtwork = {};
    var artworkRequestNumber = 0;
    var trackInfoMap = null;
    var trackInfoLoading = false;
    var trackInfoCallbacks = [];
    var scheduleCache = null;
    var todayShowsDate = '';
    var todayShowsTimer = null;
    var top40Cache = null;
    var podcastCache = null;
    var currentMixshow = '';
    var currentMixshowTitle = '';
    var activePodcast = null;
    var trackMarkerRenderer = null;
    var activeChartTrack = null;
    var currentTrack = null;
    var lastLiveTrackName = '';
    var avatarCropImage = null;
    var avatarCropScale = 1;
    var avatarCropBaseScale = 1;
    var avatarCropX = 0;
    var avatarCropY = 0;
    var avatarCropPointer = null;
    var fallbackCountryNames = null;
    var selectedScheduleDay = -1;
    var chatTimer = null;
    var chatRefreshPending = false;
    var geoTimer = null;
    var geoRequestPending = false;
    var liveListenersTimer = null;
    var liveListenersBusy = false;

    var lastChatRenderTarget = null;
    var lastChatRenderSignature = null;
    var liveMetadataRequestNumber = 0;
    var battlePollTimer = null;
    var battleRequest = null;
    var battleRoot = null;
    var battleCsrfToken = '';
    var nominationCsrfToken = '';
    var nominationSearchNumber = 0;
    var nominationArtworkCache = {};
    var adminTrackNominations = [];
    var adminNominationFilters = { query: '', status: '', sort: 'popular' };
    var battleHistoryPage = 1;
    var battleObserver = null;
    var battleRequestNumber = 0;
    var battlePollingActive = false;
    var instagramStoryFile = null;
    var instagramStoryObjectUrl = '';
    var instagramTrackStoryFile = null;
    var instagramTrackStoryObjectUrl = '';
    var socialTrackShareFile = null;
    var socialTrackShareObjectUrl = '';

    function escapeHtml(value) {
        return String(value === null || typeof value === 'undefined' ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function rootUrl(path) {
        return siteRoot + String(path || '').replace(/^\/+/, '');
    }

    function legacyUrl(path) {
        return '/' + String(path || '').replace(/^\/+/, '');
    }

    // Show logos are stored as img/shows/<author>.jpg. The version token is bumped by the
    // server after every logo upload, so browsers never keep serving a cached old logo.
    function showLogoVersion() {
        var cfg = window.LRadioConfig || {};
        return String(cfg.showLogoVersion || '');
    }

    function showLogoUrl(author) {
        var version = showLogoVersion();
        return legacyUrl('img/shows/' + encodeURIComponent(String(author || '')) + '.jpg' +
            (version ? '?v=' + encodeURIComponent(version) : ''));
    }

    function request(method, url, body, headers, callback) {
        console.log('request() called:', method, url);
        var xhr = new XMLHttpRequest();
        xhr.open(method, url, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        if (headers) {
            for (var key in headers) {
                if (Object.prototype.hasOwnProperty.call(headers, key)) {
                    xhr.setRequestHeader(key, headers[key]);
                }
            }
        }
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) {
                return;
            }
            console.log('XHR response:', xhr.status, xhr.responseText.substring(0, 200));
            callback(xhr.status, xhr.responseText, xhr);
        };
        xhr.onerror = function () {
            console.error('XHR error');
            callback(0, '', xhr);
        };
        xhr.send(typeof body === 'undefined' ? null : body);
        return xhr;
    }

    function requestJson(method, url, body, token, callback, extraHeaders) {
        var headers = {};
        if (typeof body !== 'undefined' && body !== null) {
            headers['Content-Type'] = 'application/json; charset=utf-8';
        }
        if (token) {
            headers.Authorization = 'Bearer ' + token;
        }
        if (extraHeaders) {
            for (var name in extraHeaders) {
                if (Object.prototype.hasOwnProperty.call(extraHeaders, name)) {
                    headers[name] = extraHeaders[name];
                }
            }
        }
        return request(method, url, body, headers, function (status, responseText) {
            var data = null;
            try {
                data = JSON.parse(responseText);
            } catch (error) {
                data = null;
            }
            callback(status, data, responseText);
        }, true);
    }

    function deleteAdminUser(username) {
        if (!window.confirm('Delete the account "' + username + '" and its saved playlists? This cannot be undone.')) {
            return;
        }
        adminToolsRequest('POST', '', { action: 'delete_user', username: username }, function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.ok) {
                showToast(getAdminErrorMessage(data, status));
                return;
            }
            showToast('User account deleted.');
            openAdminSection('users');
        });
    }

    function parseRows(text, minimumFields) {
        var lines = String(text || '').replace(/^\uFEFF/, '').split(/\r\n|\n|\r/);
        var rows = [];
        for (var i = 0; i < lines.length; i++) {
            var line = lines[i].trim();
            if (!line || line.charAt(0) === '#') {
                continue;
            }
            var fields = line.split('|');
            if (fields.length < minimumFields) {
                continue;
            }
            rows.push(fields);
        }
        return rows;
    }

    function getText(url, callback, force) {
        var cacheKey = url;
        if (!force && feedCache[cacheKey]) {
            callback(null, feedCache[cacheKey]);
            return;
        }
        request('GET', url + (url.indexOf('?') === -1 ? '?' : '&') + '_=' + new Date().getTime(), null, null, function (status, text) {
            if (status >= 200 && status < 300) {
                feedCache[cacheKey] = text;
                callback(null, text);
            } else {
                callback(new Error(status ? 'Request failed (' + status + ')' : 'Network request failed'));
            }
        });
    }

    function formatDate(timestamp) {
        var value = parseInt(timestamp, 10);
        if (!value) {
            return '';
        }
        var date = new Date(value * 1000);
        if (isNaN(date.getTime())) {
            return '';
        }
        return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function formatTime(seconds) {
        var value = Math.max(0, parseInt(seconds, 10) || 0);
        var hours = Math.floor(value / 3600);
        var minutes = Math.floor((value % 3600) / 60);
        if (hours > 0) {
            return hours + 'h ' + minutes + 'm';
        }
        return minutes + 'm';
    }

    // Local weather in the header (city resolved from the visitor address server-side).
    var weatherStarted = false;
    var weatherTimer = 0;
    var WEATHER_REFRESH_MS = 20 * 60 * 1000;
    // While the plain header picture is shown (no weather access) the address is re-checked
    // every five minutes, so a proxy hiccup or a provider limit never needs a page reload.
    var WEATHER_RETRY_MS = 5 * 60 * 1000;
    var WEATHER_LABELS = {
        clear: 'Sunny', partly: 'Partly cloudy', cloudy: 'Cloudy', fog: 'Fog',
        rain: 'Rain', snow: 'Snow', storm: 'Thunderstorm'
    };

    function initWeather() {
        if (weatherStarted) {
            return;
        }
        var chip = document.getElementById('weather-chip');
        if (!chip) {
            return;
        }
        weatherStarted = true;
        requestJson('GET', rootUrl('weather_api.php'), null, null, function (status, data) {
            weatherStarted = false;
            if (!document.getElementById('weather-chip')) {
                return;
            }
            if (status !== 200 || !data || !data.ok || !data.available) {
                clearWeather();
                scheduleWeatherRetry();
                return;
            }
            renderWeather(chip, data);
            window.clearTimeout(weatherTimer);
            weatherTimer = window.setTimeout(initWeather, WEATHER_REFRESH_MS);
        });
    }

    // Keeps probing after a fallback to the header picture; stays quiet while the tab is hidden.
    function scheduleWeatherRetry() {
        window.clearTimeout(weatherTimer);
        weatherTimer = window.setTimeout(function () {
            weatherTimer = 0;
            if (document.hidden) {
                scheduleWeatherRetry();
                return;
            }
            var header = weatherHeader();
            if (header && header.className.indexOf('wx') !== -1) {
                // Already restored (for example by a page switch) - the refresh timer covers it.
                return;
            }
            initWeather();
        }, WEATHER_RETRY_MS);
    }

    function weatherVisual(visual) {
        if (!visual || visual.childNodes.length) {
            return;
        }
        var parts = ['sun', 'cloud', 'bolt', 'drop', 'drop', 'drop', 'flake', 'flake', 'flake'];
        for (var i = 0; i < parts.length; i++) {
            var element = document.createElement('i');
            element.className = 'wv wv-' + parts[i];
            element.style.animationDelay = (i * 0.18).toFixed(2) + 's';
            visual.appendChild(element);
        }
    }

    function weatherHeader() {
        return document.querySelector('.topbar');
    }

    // Rain is painted on a canvas: position, length, width and speed of every drop are random,
    // so drops never fall into rows or columns the way repeating background tiles do.
    var wxRainFrame = 0;
    var wxRainDrops = [];
    var wxRainLast = 0;
    var wxRainTimer = 0;
    var wxRainSpeed = 1;
    var wxRainReduced = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

    function wxRainStop() {
        if (wxRainFrame) {
            window.cancelAnimationFrame(wxRainFrame);
            wxRainFrame = 0;
        }
        var canvas = document.querySelector('.wx-canvas');
        var ctx = canvas && canvas.getContext ? canvas.getContext('2d') : null;
        if (ctx) {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
        wxRainDrops = [];
    }

    function wxRainDrop(width, height, initial) {
        var tilt = (2.5 + Math.random() * 3.5) * Math.PI / 180;
        var speed = (35 + Math.random() * 60) * wxRainSpeed;
        return {
            x: Math.random() * (width + 60) - 30,
            y: initial ? Math.random() * height : -20 - Math.random() * 70,
            length: 5 + Math.random() * 15,
            width: 0.5 + Math.random() * 1.1,
            alpha: 0.14 + Math.random() * 0.32,
            vx: Math.sin(tilt) * speed,
            vy: Math.cos(tilt) * speed,
            tilt: tilt
        };
    }

    function wxRainStep(ctx, width, height, delta) {
        ctx.clearRect(0, 0, width, height);
        ctx.lineCap = 'round';
        for (var i = 0; i < wxRainDrops.length; i++) {
            var drop = wxRainDrops[i];
            if (delta) {
                drop.x += drop.vx * delta;
                drop.y += drop.vy * delta;
                if (drop.y - drop.length > height || drop.x > width + 40) {
                    drop = wxRainDrop(width, height, false);
                    wxRainDrops[i] = drop;
                }
            }
            ctx.beginPath();
            ctx.strokeStyle = 'rgba(255, 232, 224, ' + drop.alpha.toFixed(3) + ')';
            ctx.lineWidth = drop.width;
            ctx.moveTo(drop.x, drop.y);
            ctx.lineTo(drop.x - Math.sin(drop.tilt) * drop.length, drop.y - Math.cos(drop.tilt) * drop.length);
            ctx.stroke();
        }
    }

    function wxRainFrameStep(now) {
        var header = weatherHeader();
        if (!header) {
            wxRainStop();
            return;
        }
        var canvas = document.querySelector('.wx-canvas');
        var ctx = canvas && canvas.getContext ? canvas.getContext('2d') : null;
        if (!ctx) {
            wxRainFrame = 0;
            return;
        }
        var delta = wxRainLast ? Math.min(0.05, (now - wxRainLast) / 1000) : 0;
        wxRainLast = now;
        wxRainStep(ctx, header.clientWidth, header.clientHeight, delta);
        wxRainFrame = window.requestAnimationFrame(wxRainFrameStep);
    }

    function wxRainStart() {
        var canvas = document.querySelector('.wx-canvas');
        var header = weatherHeader();
        if (!canvas || !header || !canvas.getContext || wxRainFrame) {
            return;
        }
        var ctx = canvas.getContext('2d');
        var width = header.clientWidth;
        var height = header.clientHeight;
        if (!width || !height) {
            return;
        }
        var ratio = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        var storm = header.className.indexOf('w-storm') !== -1;
        wxRainSpeed = storm ? 1.45 : 1;
        var count = Math.round(width / (storm ? 5 : 9));
        count = Math.min(storm ? 190 : 120, Math.max(24, count));
        wxRainDrops = [];
        for (var i = 0; i < count; i++) {
            wxRainDrops.push(wxRainDrop(width, height, true));
        }
        wxRainLast = 0;
        if (wxRainReduced) {
            wxRainStep(ctx, width, height, 0);
            return;
        }
        wxRainFrame = window.requestAnimationFrame(wxRainFrameStep);
    }

    function wxRainResize() {
        window.clearTimeout(wxRainTimer);
        wxRainTimer = window.setTimeout(function () {
            var running = !!wxRainFrame;
            wxRainStop();
            if (running) {
                wxRainStart();
            }
        }, 180);
    }

    window.addEventListener('resize', wxRainResize);

    // Restores the plain header (background picture stays) when no weather is available.
    function clearWeather() {
        wxRainStop();
        var header = weatherHeader();
        if (header) {
            var base = header.getAttribute('data-wx-base');
            if (base !== null) {
                header.className = base;
                header.removeAttribute('data-wx-base');
            }
        }
        var chip = document.getElementById('weather-chip');
        if (chip) {
            chip.hidden = true;
        }
    }

    function renderWeather(chip, data) {
        var visual = document.getElementById('weather-visual');
        weatherVisual(visual);
        var condition = WEATHER_LABELS[data.condition] ? data.condition : 'cloudy';
        var season = ['winter', 'spring', 'summer', 'autumn'].indexOf(data.season) === -1 ? 'summer' : data.season;
        chip.className = 'weather-chip w-' + condition + ' s-' + season + (data.is_day ? ' is-day' : ' is-night');
        var header = weatherHeader();
        if (header) {
            var base = header.getAttribute('data-wx-base');
            if (base === null) {
                base = header.className;
                header.setAttribute('data-wx-base', base);
            }
            header.className = base + ' wx w-' + condition + ' s-' + season + (data.is_day ? ' is-day' : ' is-night');
        }
        var temp = chip.querySelector('[data-weather-temp]');
        var state = chip.querySelector('[data-weather-state]');
        if (temp) {
            temp.textContent = (typeof data.temp === 'number' ? data.temp : '—') + '°C';
        }
        if (state) {
            state.textContent = (WEATHER_LABELS[condition] || '') + (data.city ? ' · ' + data.city : '');
        }
        chip.title = [data.city, data.country, WEATHER_LABELS[condition]].filter(Boolean).join(', ');
        chip.hidden = false;
        if (condition === 'rain' || condition === 'storm') {
            wxRainStart();
        } else {
            wxRainStop();
        }
    }

    function initPage(page) {
        stopBattlePolling();
        clearTimeout(todayShowsTimer);
        todayShowsTimer = null;
        todayShowsDate = '';
        clearInterval(chatTimer);
        chatTimer = null;
        clearInterval(geoTimer);
        geoTimer = null;
        geoRequestPending = false;
        clearInterval(liveListenersTimer);
        liveListenersTimer = null;
        liveListenersBusy = false;
        currentPage = page;
        initWeather();
        if (page === 'top40') {
            top40Cache = null;
        }
        if (page !== 'podcasts' && page !== 'episode' && page !== 'gmix') {
            activePodcast = null;
        }
        currentMixshow = page === 'podcasts' ? (new URLSearchParams(window.location.search).get('show') || '') : '';
        currentMixshowTitle = page === 'podcasts' ? (new URLSearchParams(window.location.search).get('show_title') || '') : '';
        document.body.setAttribute('data-page', page);
        updateNavigation(page);
        loadLiveHistory();

        if (page === 'main') {
            loadHome();
        } else if (page === 'battle') {
            loadBattlePage();
        } else if (page === 'schedule') {
            loadSchedulePage();
        } else if (page === 'podcasts') {
            loadPodcastsPage();
        } else if (page === 'top40') {
            loadTop40Page();
        } else if (page === 'playlists') {
            loadPlaylistsPage(new URLSearchParams(window.location.search).get('id'));
        } else if (page === 'playlist') {
            loadPlaylistPlayerPage();
        } else if (page === 'account') {
            loadAccountPage();
        } else if (page === 'chat') {
            loadChatPage();
        } else if (page === 'listeners') {
            loadListenersPage();
        } else if (page === 'orders') {
            renderOrdersPage();
        } else if (page === 'about') {
            renderAboutPage();
        } else if (page === 'track') {
            initTrackPage();
        } else if (page === 'episode') {
            initEpisodePage();
            initTrackComments();
        } else if (page === 'gmix') {
            initGuestMixPage();
        } else if (page === 'submit') {
            initSubmitPage();
        }
    }

    // Guest DJ mix: reuses the inline podcast player; likes, playlists and downloads are not offered.
    function initGuestMixPage() {
        var button = document.querySelector('.episode-page-actions [data-action="play-podcast"]');
        var player = document.getElementById('podcast-inline-player');
        if (!button || !player) {
            return;
        }
        activePodcast = {
            url: button.getAttribute('data-url'),
            title: button.getAttribute('data-title') || 'LUGA RADIO Mix',
            artist: button.getAttribute('data-artist') || 'LUGA RADIO',
            cover: button.getAttribute('data-cover') || rootUrl('assets/img/lugaradio_white.jpg'),
            track: '',
            waveform: '',
            guest: true
        };
        player.innerHTML = renderPodcastPlayerMarkup(activePodcast);
        wirePodcastWaveform(player);
        player.hidden = false;
        updatePodcastPlayer();
    }

    function initSubmitPage() {
        var form = document.getElementById('guest-submit-form');
        var tokenField = form ? form.querySelector('input[name="token"]') : null;
        if (!form || !tokenField) {
            return;
        }
        requestJson('GET', rootUrl('guest_dj_submit.php'), null, '', function (status, data) {
            if (data && data.token) {
                tokenField.value = data.token;
            }
        });
    }

    function submitGuestMix(form) {
        var status = form.querySelector('.form-status');
        var button = form.querySelector('button[type="submit"]');
        var tokenField = form.querySelector('input[name="token"]');
        Array.prototype.forEach.call(form.querySelectorAll('.field-error'), function (node) {
            node.textContent = '';
        });
        function showErrors(errors) {
            Object.keys(errors || {}).forEach(function (key) {
                var node = form.querySelector('[data-error-for="' + key + '"]');
                if (node) {
                    node.textContent = errors[key];
                }
            });
        }
        status.className = 'form-status';
        if (!tokenField.value) {
            status.textContent = 'Preparing the form, please try again in a moment.';
            initSubmitPage();
            return;
        }
        var image = form.querySelector('input[name="image"]');
        if (image && image.files && image.files[0] && image.files[0].size > 3145728) {
            showErrors({ image: 'Image is larger than 3 MB.' });
            status.textContent = 'Please correct the highlighted fields.';
            status.className = 'form-status is-error';
            return;
        }
        button.disabled = true;
        status.textContent = 'Sending...';
        request('POST', rootUrl('guest_dj_submit.php'), new FormData(form), {}, function (code, text) {
            var data = null;
            try {
                data = JSON.parse(text);
            } catch (error) {
                data = null;
            }
            button.disabled = false;
            if (data && data.ok) {
                form.hidden = true;
                var done = document.getElementById('guest-submit-done');
                if (done) {
                    done.hidden = false;
                    done.querySelector('[data-reference]').textContent = data.reference || '';
                    done.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                return;
            }
            status.className = 'form-status is-error';
            status.textContent = (data && data.message) || 'Submission failed. Please try again later.';
            if (data && data.errors) {
                showErrors(data.errors);
            }
            if (data && data.refresh) {
                tokenField.value = '';
                initSubmitPage();
            }
        });
    }

    function initEpisodePage() {
        var button = document.querySelector('.episode-page-actions [data-action="play-podcast"]');
        var player = document.getElementById('podcast-inline-player');
        if (!button || !player) {
            return;
        }
        var likeButton = document.querySelector('.episode-page-like');
        if (likeButton && getLikedEpisodes()[likeButton.getAttribute('data-track')]) {
            likeButton.classList.add('is-liked');
            likeButton.setAttribute('aria-pressed', 'true');
        }
        activePodcast = {
            url: button.getAttribute('data-url'),
            title: button.getAttribute('data-title') || 'LUGA RADIO Mix',
            artist: button.getAttribute('data-artist') || 'LUGA RADIO',
            cover: button.getAttribute('data-cover') || rootUrl('assets/img/lugaradio_white.jpg'),
            track: button.getAttribute('data-track') || '',
            waveform: button.getAttribute('data-waveform') || '',
            sharePath: episodePath(button.getAttribute('data-track') || '')
        };
        player.innerHTML = renderPodcastPlayerMarkup(activePodcast);
        wirePodcastWaveform(player);
        player.hidden = false;
        updatePodcastPlayer();
    }

    // Track page: shows the same "Now playing" card with waveform and seeking as MixShows.
    function initTrackPage() {
        var button = document.querySelector('[data-track-play]');
        var player = document.getElementById('podcast-inline-player');
        if (!button || !player) {
            return;
        }
        var name = button.getAttribute('data-track') || '';
        var likeButton = document.querySelector('[data-like-kind="track"]');
        if (likeButton && getLikedEpisodes()[likeButton.getAttribute('data-track')]) {
            likeButton.classList.add('is-liked');
            likeButton.setAttribute('aria-pressed', 'true');
        }
        activePodcast = {
            url: button.getAttribute('data-url'),
            title: button.getAttribute('data-title') || 'LUGA RADIO Track',
            artist: button.getAttribute('data-artist') || 'LUGA RADIO',
            cover: button.getAttribute('data-cover') || rootUrl('assets/img/lugaradio_white.jpg'),
            track: name,
            waveform: playlistWaveUrl({ name: name, style: button.getAttribute('data-style') || '' }),
            sharePath: trackPath(name)
        };
        player.innerHTML = renderPodcastPlayerMarkup(activePodcast);
        wirePodcastWaveform(player);
        player.hidden = false;
        updatePodcastPlayer();
        initTrackComments();
        initTrackBattleVote();
    }

    function initTrackBattleVote() {
        var section = document.querySelector('[data-track-battle-vote]');
        var playButton = document.querySelector('[data-track-play]');
        if (!section || !playButton) {
            return;
        }
        var battleId = section.getAttribute('data-battle-id') || '';
        var choice = section.getAttribute('data-choice') || '';
        var trackName = section.getAttribute('data-track-name') || '';
        if (!battleId || (choice !== 'a' && choice !== 'b')) {
            return;
        }
        requestJson('GET', battleApiUrl('battle', 'id=' + encodeURIComponent(battleId)), null, getToken(), function (status, data) {
            if (status !== 200 || !data || !data.ok || !data.battle ||
                    !document.documentElement.contains(section)) {
                return;
            }
            var track = choice === 'a' ? data.battle.track_a : data.battle.track_b;
            var normalize = function (value) {
                return String(value || '').toLowerCase().replace(/\.mp3$/i, '')
                    .replace(/\s+/g, ' ').replace(/\s*-\s*/g, '-').trim();
            };
            if (normalize(trackName) !== normalize((track.artist || '') + ' - ' + (track.title || ''))) {
                return;
            }
            battleCsrfToken = data.csrf_token || '';
            section.hidden = false;
            var voteButton = section.querySelector('[data-action="track-battle-vote"]');
            var statusText = section.querySelector('[data-track-battle-status]');
            if (voteButton) {
                voteButton.disabled = !data.battle.can_vote;
                voteButton.textContent = data.battle.user_voted ?
                    (data.battle.voted_track === choice ? 'You voted for this track' : 'You already voted in this battle') :
                    (data.battle.status === 'active' ? 'Vote for this track in the battle' : 'Voting is closed');
            }
            if (statusText) {
                statusText.textContent = data.battle.title + ' · ' +
                    (data.battle.status === 'active' ? 'LIVE' : 'Voting is closed');
            }
        });
    }

    function voteTrackBattle(button) {
        var section = button.closest ? button.closest('[data-track-battle-vote]') : null;
        if (!section || section.getAttribute('data-pending') === '1' || !battleCsrfToken) {
            return;
        }
        var feedback = section.querySelector('[data-track-battle-feedback]');
        var id = section.getAttribute('data-battle-id');
        var choice = section.getAttribute('data-choice');
        section.setAttribute('data-pending', '1');
        button.disabled = true;
        if (feedback) {
            feedback.textContent = 'Submitting your vote…';
        }
        requestJson('POST', battleApiUrl('vote'), JSON.stringify({
            battle_id: id,
            choice: choice,
            csrf_token: battleCsrfToken
        }), getToken(), function (status, data) {
            section.removeAttribute('data-pending');
            if (status >= 200 && status < 300 && data && data.ok && data.battle) {
                button.textContent = 'You voted for this track';
                button.disabled = true;
                if (feedback) {
                    feedback.textContent = 'Thanks for voting!';
                }
                return;
            }
            button.disabled = false;
            if (feedback) {
                feedback.textContent = status === 409 && data && data.error === 'already_voted' ?
                    'You have already voted in this battle.' : 'Your vote could not be submitted. Please try again.';
            }
        });
    }

    function initTrackComments() {
        var box = document.getElementById('track-comments');
        trackMarkerRenderer = null;
        if (!box) {
            return;
        }
        var track = box.getAttribute('data-track') || '';
        var query = '?t=' + encodeURIComponent(track);
        var urls = [rootUrl('comments_api.php' + query), legacyUrl('comments_api.php' + query)];
        var urlIndex = 0;

        // Dev folder fallback: if the API is missing in the site folder, try the domain root.
        function apiRequest(method, body, callback) {
            requestJson(method, urls[urlIndex], body, getToken(), function (status, data) {
                if ((status === 404 || status === 0) && urlIndex < urls.length - 1) {
                    urlIndex++;
                    apiRequest(method, body, callback);
                    return;
                }
                callback(status, data);
            }, authHeaders());
        }
        var comments = [];
        var message = '';

        function formatTime(seconds) {
            var date = new Date(seconds * 1000);
            var pad = function (n) { return ('0' + n).slice(-2); };
            return pad(date.getDate()) + '.' + pad(date.getMonth() + 1) + '.' + date.getFullYear() + ' ' +
                pad(date.getHours()) + ':' + pad(date.getMinutes());
        }

        function renderShell() {
            var html = '<div class="section-heading"><div><p class="eyebrow">LUGA RADIO COMMUNITY</p><h2>Track comments</h2></div></div>' +
                '<div class="chat-messages" id="track-comment-list"></div><div id="track-comment-notice"></div>';
            if (getToken()) {
                html += '<form id="track-comment-form" class="chat-composer"><div class="chat-smiley-bar" data-chat-media></div>' +
                    '<div class="chat-composer-row"><span class="chat-user">' + escapeHtml(getUserName()) +
                    '</span><div class="chat-editor" contenteditable="true" role="textbox" aria-multiline="false" aria-label="Comment" data-placeholder="Write a comment about this track…"></div>' +
                    '<input name="message" type="hidden"><button class="primary-button" type="submit">Send</button></div></form>';
            } else {
                html += '<div class="chat-signin"><p>Please log in or register to leave a comment.</p>' +
                    '<a class="primary-link" data-page="playlists" href="index.php?page=playlists">Log in or register →</a></div>';
            }
            box.innerHTML = html;
            fillChatMediaBars(box);
        }

        function listenPosition() {
            var audio = document.getElementById('radio-audio');
            if (!audio || !activePodcast || activePodcast.track !== track || !window.LRadioPlayer || window.LRadioPlayer.isRadioSource()) {
                return null;
            }
            if (audio.src !== new URL(activePodcast.url, window.location.href).href || !isFinite(audio.duration) || audio.duration <= 0) {
                return null;
            }
            return { pos: Math.floor(audio.currentTime), dur: Math.floor(audio.duration) };
        }

        // Shows each commenter's avatar on the waveform where they were listening, like SoundCloud.
        function renderMarkers() {
            var waveforms = [];
            var playerWaveform = document.querySelector('#podcast-inline-player .podcast-waveform');
            if (playerWaveform && activePodcast && activePodcast.track === track) {
                waveforms.push(playerWaveform);
            }
            if (!waveforms.length) {
                return;
            }
            for (var w = 0; w < waveforms.length; w++) {
                var old = waveforms[w].querySelectorAll('.track-comment-marker');
                for (var o = 0; o < old.length; o++) {
                    old[o].parentNode.removeChild(old[o]);
                }
            }
            var seen = {};
            for (var i = 0; i < comments.length; i++) {
                var item = comments[i];
                if (!item.dur || seen[item.user]) {
                    continue;
                }
                seen[item.user] = true;
                var ratio = Math.max(0, Math.min(1, item.pos / item.dur));
                var marker = document.createElement('span');
                marker.className = 'track-comment-marker';
                marker.style.left = (ratio * 100) + '%';
                marker.setAttribute('data-ratio', String(ratio));
                marker.setAttribute('title', item.user + ' · ' + formatAudioClock(item.pos));
                marker.innerHTML = renderChatAvatar(item.user);
                for (var waveIndex = 0; waveIndex < waveforms.length; waveIndex++) {
                    var waveformMarker = marker.cloneNode(true);
                    var avatar = waveformMarker.querySelector('.chat-avatar');
                    if (avatar) {
                        avatar.onerror = handleChatAvatarError;
                    }
                    waveforms[waveIndex].appendChild(waveformMarker);
                }
            }
        }
        trackMarkerRenderer = renderMarkers;

        function render() {
            renderMarkers();
            var list = document.getElementById('track-comment-list');
            var notice = document.getElementById('track-comment-notice');
            if (!list) {
                return;
            }
            if (notice) {
                notice.innerHTML = message ? '<div class="notice notice-error">' + escapeHtml(message) + '</div>' : '';
            }
            if (!comments.length) {
                list.innerHTML = '<div class="empty-state"><p>No comments yet. Be the first!</p></div>';
                return;
            }
            var html = '';
            for (var i = 0; i < comments.length; i++) {
                var item = comments[i];
                html += '<article class="chat-message">' + renderChatAvatar(item.user) +
                    '<div class="chat-message-body"><div><strong>' + escapeHtml(item.user) + '</strong><time>' +
                    escapeHtml(formatTime(item.time)) + '</time>' +
                    (item.dur ? '<span class="track-comment-at" title="Listening position">▶ ' + escapeHtml(formatAudioClock(item.pos)) + '</span>' : '') +
                    (item.mine ? '<button class="text-action" type="button" data-comment-delete="' + escapeHtml(item.id) + '">Delete</button>' : '') +
                    '</div><p>' + formatChatMessage(item.text) + '</p></div></article>';
            }
            list.innerHTML = html;
            var avatars = list.querySelectorAll('.chat-avatar');
            for (var a = 0; a < avatars.length; a++) {
                avatars[a].onerror = handleChatAvatarError;
            }
            bindChatSmileyImageFallbacks(list);
        }

        function apply(status, data) {
            if (status === 401) {
                clearLogin();
                updateNavigation(currentPage);
                message = 'Your session expired. Please log in again.';
            } else if (status === 429) {
                message = 'Please wait a few seconds before posting again.';
            } else if (status < 200 || status >= 300 || !data) {
                message = 'Could not save the comment (HTTP ' + status + (data && data.error ? ', ' + data.error : '') + ').';
            } else {
                message = '';
                if (data.comments) {
                    comments = data.comments;
                }
            }
            render();
        }

        function authHeaders() {
            var token = getToken();
            return token ? { 'X-Auth-Token': token } : null;
        }

        function load() {
            apiRequest('GET', null, function (status, data) {
                if (status >= 200 && status < 300 && data && data.comments) {
                    comments = data.comments;
                    message = '';
                } else {
                    message = 'Comments are temporarily unavailable (HTTP ' + status + (data && data.error ? ', ' + data.error : '') + ').';
                }
                render();
            });
        }

        box.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || form.id !== 'track-comment-form') {
                return;
            }
            event.preventDefault();
            syncChatMessageValue(form);
            var text = form.elements.message.value.replace(/^\s+|\s+$/g, '');
            if (!text) {
                return;
            }
            if (text.length > 300) {
                showToast('Comments must be 300 characters or fewer.');
                return;
            }
            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
            }
            var listening = listenPosition();
            var payload = { action: 'add', text: text };
            if (listening) {
                payload.pos = listening.pos;
                payload.dur = listening.dur;
            }
            apiRequest('POST', JSON.stringify(payload), function (status, data) {
                if (button) {
                    button.disabled = false;
                }
                if (status >= 200 && status < 300) {
                    var editor = form.querySelector('.chat-editor');
                    if (editor) {
                        editor.innerHTML = '';
                    }
                    syncChatMessageValue(form);
                }
                apply(status, data);
            });
        });
        box.addEventListener('click', function (event) {
            var target = event.target;
            var id = target && target.getAttribute ? target.getAttribute('data-comment-delete') : null;
            if (!id || !window.confirm('Delete this comment?')) {
                return;
            }
            apiRequest('POST', JSON.stringify({ action: 'delete', id: id }), function (status, data) {
                if (status >= 200 && status < 300) {
                    load();
                } else {
                    apply(status, data);
                }
            });
        });
        renderShell();
        render();
        load();
    }

    function updateNavigation(page) {
        var links = document.querySelectorAll('.navigation-link');
        var title = pageNames[page] || 'Main';
        var currentTitle = document.querySelector('.topbar-current span:last-child');

        if (currentTitle) {
            currentTitle.textContent = title;
        }

        for (var i = 0; i < links.length; i++) {
            var navPage = page === 'playlist' ? 'playlists' : (page === 'episode' ? 'podcasts' : (page === 'track' ? 'top40' : (page === 'submit' || page === 'dj' || page === 'gmix') ? 'schedule' : page));
            var isCurrent = links[i].getAttribute('data-page') === navPage;
            links[i].className = 'navigation-link' +
                (links[i].id === 'account-navigation-link' ? ' account-navigation-link' : '') +
                (isCurrent ? ' is-current' : '');
            if (isCurrent) {
                links[i].setAttribute('aria-current', 'page');
            } else {
                links[i].removeAttribute('aria-current');
            }
        }

        var adminLink = document.querySelector('.navigation-link[data-page="listeners"]');
        var playlistLink = document.querySelector('.navigation-link[data-page="playlists"]');
        var accountLink = document.getElementById('account-navigation-link');
        var accountLabel = document.getElementById('account-navigation-label');
        var accountAvatar = document.getElementById('account-navigation-avatar');
        var accountInitial = document.getElementById('account-navigation-initial');
        var accountPhoto = document.getElementById('account-navigation-photo');
        var token = getToken();
        var level = getUserLevel();
        var username = getUserName();
        var isSignedIn = !!token && !!username;
        var isAdmin = level === 1;
        var isResident = level === 2;

        if (playlistLink) {
            playlistLink.hidden = !isSignedIn;
        }
        if (adminLink) {
            adminLink.style.display = isSignedIn && (isAdmin || isResident) ? '' : 'none';
        }
        renderGlobalAccountMenu(isSignedIn, isAdmin);
        if (isSignedIn && isAdmin) {
            updateAdminNotifications();
        }
        if (accountLink && accountLabel && accountAvatar) {
            if (isSignedIn) {
                accountLabel.textContent = username;
                accountLink.className = 'navigation-link account-navigation-link' +
                    (page === 'account' ? ' is-current' : '');
                accountLink.setAttribute('data-page', 'account');
                accountLink.setAttribute('href', 'index.php?page=account');
                if (accountInitial) {
                    accountInitial.textContent = username.charAt(0).toUpperCase();
                }
                accountAvatar.hidden = false;
                accountLink.setAttribute('aria-label', 'User menu: ' + username);
                if (accountPhoto) {
                    accountPhoto.hidden = true;
                    accountPhoto.onload = function () {
                        if (accountInitial) {
                            accountInitial.textContent = '';
                        }
                        accountPhoto.hidden = false;
                    };
                    accountPhoto.onerror = function () {
                        accountPhoto.hidden = true;
                        if (accountInitial) {
                            accountInitial.textContent = username.charAt(0).toUpperCase();
                        }
                    };
                    var avatarVersion = '';
                    try {
                        avatarVersion = localStorage.getItem('lradio_avatar_version') || '';
                    } catch (error) {
                        avatarVersion = '';
                    }
                    accountPhoto.src = legacyUrl('img/users/' + encodeURIComponent(username) + '.jpg') +
                        (avatarVersion ? '?v=' + encodeURIComponent(avatarVersion) : '');
                }
            } else {
                accountLabel.textContent = 'Sign In';
                accountLink.className = 'navigation-link account-navigation-link is-sign-in' +
                    (page === 'playlists' ? ' is-current' : '');
                accountLink.setAttribute('data-page', 'playlists');
                accountLink.setAttribute('href', 'index.php?page=playlists');
                accountAvatar.hidden = true;
                accountLink.setAttribute('aria-label', 'Sign in');
                if (accountInitial) {
                    accountInitial.textContent = '';
                }
                if (accountPhoto) {
                    accountPhoto.onload = null;
                    accountPhoto.onerror = null;
                    accountPhoto.removeAttribute('src');
                }
            }
        }
        if (isSignedIn && isAdmin) {
            applyAdminNotifyBadges();
            refreshAdminNotifications();
            startAdminNotifications();
        } else if (!(isSignedIn && isResident)) {
            adminNotify.guest = 0;
            adminNotify.chat = 0;
            residentNotify.count = 0;
            setBadge(accountLink, 0);
        }
        if (isSignedIn && isResident) {
            applyResidentNotifyBadges();
            refreshResidentNotifications();
            startResidentNotifications();
        }
    }

    function renderGlobalAccountMenu(isSignedIn, isAdmin) {
        var target = document.getElementById('global-account-menu');
        var panel = document.getElementById('global-admin-panel');
        var routeContent = document.getElementById('route-content');
        var isResident = getUserLevel() === 2;
        if (panel && (!isSignedIn || (!isAdmin && !isResident))) {
            panel.hidden = true;
            panel.removeAttribute('data-admin-section');
            panel.innerHTML = '';
        }
        if (routeContent) {
            routeContent.hidden = !!panel && !panel.hidden;
        }
        if (!target) {
            return;
        }
        if (!isSignedIn) {
            target.innerHTML = '';
            return;
        }

        var html = '<nav class="user-bar" aria-label="User menu"><div class="user-bar-row"><a class="user-pill" data-page="account" href="index.php?page=account">◉ User Data</a>';
        if (isAdmin) {
            html += '<span class="user-bar-sep" aria-hidden="true"></span>' +
                '<button class="user-pill is-admin" type="button" data-action="admin-open" data-admin-section="users">Users</button>' +
                '<button class="user-pill is-admin" type="button" data-action="admin-open" data-admin-section="schedule">Air Schedule</button>' +
                '<button class="user-pill is-admin" type="button" data-action="admin-open" data-admin-section="mix_upload">Upload Mix</button>' +
                '<details class="user-pill-group"><summary class="user-pill is-admin">Messaging ▾</summary><div class="user-pill-menu">' +
                '<button type="button" data-action="admin-open" data-admin-section="chat">Chat</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="comments">Comments</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="mailer">Mailing</button></div></details>' +
                '<button class="user-pill is-admin" type="button" data-action="admin-open" data-admin-section="geo">Geography</button>' +
                '<button class="user-pill is-admin" type="button" data-action="admin-open" data-admin-section="guest_submissions">Guest DJs</button>' +
                '<button class="user-pill is-admin" type="button" data-action="admin-open" data-admin-section="track_battles">Track Battles</button>' +
                '<details class="user-pill-group"><summary class="user-pill is-admin">Audio Base ▾</summary><div class="user-pill-menu">' +
                '<button type="button" data-action="admin-open" data-admin-section="tracks">Track base</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="track_upload">Upload tracks</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="track-scan">Update Base</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="covers">Track covers</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="cover_proposals">Cover proposals</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="cover_finder">Auto-find covers</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="podcast-scan">Update podcast</button></div></details>' +
                '<details class="user-pill-group"><summary class="user-pill is-admin">Status ▾</summary><div class="user-pill-menu">' +
                '<button type="button" data-action="admin-open" data-admin-section="listeners">Listeners</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="live">Live counter</button>' +
                '<button type="button" data-action="admin-open" data-admin-section="ip">IP</button>' +
                '<a href="listeners_sampler.php" target="_blank" rel="noopener noreferrer">Server</a></div></details>';
        } else if (isResident) {
            html += '<span class="user-bar-sep" aria-hidden="true"></span>' +
                '<button class="user-pill is-resident" type="button" data-action="admin-open" data-admin-section="resident">Resident DJ</button>' +
                '<button class="user-pill is-resident" type="button" data-action="admin-open" data-admin-section="mix_upload">Upload Mix</button>' +
                '<button class="user-pill is-resident" type="button" data-action="admin-open" data-admin-section="listeners">Listeners</button>';
        }
        html += '<button class="user-pill is-danger" type="button" data-action="account-delete-toggle" aria-controls="account-delete-card" aria-expanded="false">Delete user</button>';
        html += '</div></nav>';
        target.innerHTML = html;
        updateAccountMenuSelection();
    }

    function updateAccountMenuSelection() {
        var menu = document.getElementById('global-account-menu');
        if (!menu) {
            return;
        }
        var panel = document.getElementById('global-admin-panel');
        var section = panel && !panel.hidden ? panel.getAttribute('data-admin-section') : '';
        var items = menu.querySelectorAll('[data-page="account"], [data-admin-section]');
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            var active = section ? item.getAttribute('data-admin-section') === section : item.getAttribute('data-page') === 'account';
            item.classList.toggle('is-current', active);
            if (active) {
                item.setAttribute('aria-current', section ? 'true' : 'page');
            } else {
                item.removeAttribute('aria-current');
            }
        }
        var groups = menu.querySelectorAll('.user-pill-group');
        for (var j = 0; j < groups.length; j++) {
            groups[j].querySelector('summary').classList.toggle('is-current', !!groups[j].querySelector('.user-pill-menu .is-current'));
        }
    }

    // "Delete user" in the user bar unfolds the removal card; it stays collapsed until asked.
    function toggleAccountDelete(button) {
        var card = document.getElementById('account-delete-card');
        if (!card) {
            return;
        }
        var open = card.hidden;
        card.hidden = !open;
        var buttons = document.querySelectorAll('[data-action="account-delete-toggle"]');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (!open) {
            return;
        }
        if (card.scrollIntoView) {
            try {
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (error) {
                card.scrollIntoView();
            }
        }
        var input = card.querySelector('input[name="current_password"]');
        if (input && input.focus) {
            input.focus();
        }
        if (button) {
            button.blur();
        }
    }

    function updateAdminNotifications() {
        var token = getToken();
        if (!token) {
            return;
        }
        
        requestJson('GET', rootUrl('admin_tools.php?section=cover_proposals_count'), null, token, function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                return;
            }
            
            var menu = document.getElementById('global-account-menu');
            if (!menu) {
                return;
            }
            
            var coverProposalsBtn = menu.querySelector('[data-admin-section="cover_proposals"]');
            if (!coverProposalsBtn) {
                return;
            }
            
            var badge = coverProposalsBtn.querySelector('.admin-notification-badge');
            var count = data.pending_count || 0;
            
            // Find parent group (details element) if this button is inside a submenu
            var parentGroup = coverProposalsBtn.closest('.user-pill-group');
            var groupSummary = parentGroup ? parentGroup.querySelector('summary') : null;
            
            if (count > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'admin-notification-badge';
                    coverProposalsBtn.appendChild(badge);
                }
                badge.textContent = count;
                badge.hidden = false;
                
                // Highlight parent group button if it exists
                if (groupSummary) {
                    groupSummary.classList.add('has-notification');
                }
                // Also highlight the button itself
                coverProposalsBtn.classList.add('has-notification');
            } else {
                if (badge) {
                    badge.hidden = true;
                }
                
                // Remove highlight from parent group
                if (groupSummary) {
                    groupSummary.classList.remove('has-notification');
                }
                // Remove highlight from button
                coverProposalsBtn.classList.remove('has-notification');
            }
        });
    }

    function showAccountData() {
        var panel = document.getElementById('global-admin-panel');
        var routeContent = document.getElementById('route-content');
        if (panel) {
            panel.hidden = true;
            panel.removeAttribute('data-admin-section');
            panel.innerHTML = '';
        }
        if (routeContent) {
            routeContent.hidden = false;
        }
        updateAccountMenuSelection();
    }

    function syncSeoHead(parsed) {
        var head = document.head;
        var old = head.querySelectorAll('[data-seo]');
        var i;
        for (i = old.length - 1; i >= 0; i--) {
            old[i].parentNode.removeChild(old[i]);
        }
        var next = parsed.head.querySelectorAll('[data-seo]');
        for (i = 0; i < next.length; i++) {
            var node;
            if (next[i].tagName.toLowerCase() === 'script') {
                node = document.createElement('script');
                node.type = next[i].type;
                node.setAttribute('data-seo', '1');
                node.text = next[i].textContent;
            } else {
                node = next[i].cloneNode(true);
            }
            head.appendChild(node);
        }
        if (parsed.title) {
            document.title = parsed.title;
        }
    }

    function rfc3986(value) {
        return encodeURIComponent(value).replace(/[!'()*]/g, function (character) {
            return '%' + character.charCodeAt(0).toString(16).toUpperCase();
        });
    }

    function absoluteUrl(path) {
        return (config.baseUrl || window.location.origin) + path;
    }

    function episodePath(title) {
        return rootUrl('index.php?page=episode&mix=' + rfc3986(String(title || '').replace(/\.mp3$/i, '')));
    }

    function trackPath(name) {
        return rootUrl('index.php?page=track&t=' + rfc3986(String(name || '').replace(/\.mp3$/i, '')));
    }

    function shareButtonMarkup(path, title, className, rank) {
        return '<button class="' + className + '" type="button" data-action="share" data-share-url="' +
            escapeHtml(absoluteUrl(path)) + '" data-share-title="' + escapeHtml(title) +
            (rank ? '" data-share-rank="' + escapeHtml(rank) : '') +
            '" aria-label="Share ' + escapeHtml(title) + '" title="Share"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg></button>';
    }

    function copyText(text, callback) {
        function legacyCopy() {
            var area = document.createElement('textarea');
            var copied = false;
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try {
                copied = document.execCommand('copy');
            } catch (error) {
                copied = false;
            }
            document.body.removeChild(area);
            callback(copied);
        }
        if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                callback(true);
            }, legacyCopy);
        } else {
            legacyCopy();
        }
    }

    function shareMessage(title, text, url) {
        if (text && text.indexOf('Listen to ') !== 0) {
            return text;
        }
        var parts = String(title).replace(/\.mp3$/i, '').split(' - ');
        var artist = parts.length > 1 ? parts[0] : '';
        var about;
        if (String(url).indexOf('page=track') !== -1) {
            about = (artist ? 'Dance track by ' + artist : 'Dance track') + ' from the LUGA RADIO playlist — Trance & Progressive from Cyprus.';
        } else {
            about = (artist ? 'DJ mix by ' + artist : 'DJ mix') + ' — full set to stream or download on LUGA RADIO, dance radio from Cyprus.';
        }
        return '\uD83C\uDFA7 ' + title.replace(/\.mp3$/i, '') + '\n' + about + ' \uD83D\uDCFB';
    }

    function shareImageCandidates(title) {
        var artist = String(title).split(' - ')[0].replace(/\.mp3$/i, '');
        return [showLogoUrl(artist), rootUrl('assets/img/mainlogo_m.png')];
    }

    function shareTrackFromName(title) {
        var parts = String(title).replace(/\.mp3$/i, '').split(' - ');
        return { name: title, artist: parts.length > 1 ? parts[0] : '', title: parts.length > 1 ? parts.slice(1).join(' - ') : parts[0] };
    }

    // A mixshow page is shared with the same generated images as tracks; the DJ (meta.artist) replaces the "Artist - " prefix.
    function shareTrackInfo(title, meta) {
        if (meta && meta.artist) {
            return { name: title, artist: meta.artist, title: title };
        }
        return shareTrackFromName(title);
    }

    function isMixshowShareUrl(url) {
        return /[?&]page=podcasts(?:&|$)/.test(url) && /[?&]show=/.test(url);
    }

    function isMediaShareUrl(url) {
        return url.indexOf('page=track') !== -1 || url.indexOf('page=episode') !== -1 || isMixshowShareUrl(url);
    }

    var socialShareContext = { kind: '', artist: '' };

    function fetchShareImage(title, preferredUrl, callback) {
        var list = [];
        if (preferredUrl) {
            list.push(preferredUrl);
        }
        list = list.concat(shareImageCandidates(title));
        function attempt(index) {
            if (index >= list.length || !window.fetch || !window.File) {
                callback(null);
                return;
            }
            window.fetch(list[index]).then(function (response) {
                if (!response.ok) {
                    throw new Error('missing');
                }
                return response.blob();
            }).then(function (blob) {
                var type = blob.type && blob.type.indexOf('image/') === 0 ? blob.type : 'image/jpeg';
                callback(new File([blob], 'luga-radio.' + (type === 'image/png' ? 'png' : 'jpg'), { type: type }));
            }).catch(function () {
                attempt(index + 1);
            });
        }
        attempt(0);
    }

    function shareItem(url, title, text, imageUrl, meta) {
        if (!url) {
            showToast('Nothing to share yet.');
            return;
        }
        // Integration point for future share analytics
        try {
            document.dispatchEvent(new CustomEvent('lradio:share', { detail: { url: url, title: title, kind: meta && meta.kind || '', id: meta && meta.id || '' } }));
        } catch (eventError) {
            // CustomEvent is optional
        }
        text = shareMessage(title, text, url);
        socialShareContext = { kind: isMixshowShareUrl(url) ? 'mixshow' : '', artist: meta && meta.artist ? meta.artist : '' };
        var isTrack = url.indexOf('page=track') !== -1;
        var isEpisode = url.indexOf('page=episode') !== -1 || isMixshowShareUrl(url);
        var coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
        function withArtwork(callback) {
            if (imageUrl) {
                callback(imageUrl);
                return;
            }
            if (!isTrack) {
                callback(null);
                return;
            }
            resolveTrackArtwork(shareTrackFromName(title), function (source) {
                callback(source && source.indexOf('lugaradio_white') === -1 ? source : null);
            });
        }
        if (isTrack || isEpisode) {
            withArtwork(function (artwork) {
                openShareMenu(url, title, text, artwork, meta);
            });
            return;
        }
        if (navigator.share && coarse) {
            withArtwork(function (artwork) {
                fetchShareImage(title, artwork, function (file) {
                    var data = { title: title, text: text, url: url };
                    if (file && navigator.canShare && navigator.canShare({ files: [file] })) {
                        data = { title: title, text: text + '\n' + url, files: [file] };
                    }
                    navigator.share(data).then(null, function (error) {
                        if (error && error.name === 'AbortError') {
                            return;
                        }
                        openShareMenu(url, title, text, artwork);
                    });
                });
            });
            return;
        }
        withArtwork(function (artwork) {
            openShareMenu(url, title, text, artwork);
        });
    }

    function closeShareMenu() {
        var old = document.getElementById('share-menu');
        if (old && old.parentNode) {
            old.parentNode.removeChild(old);
        }
    }

    function openShareMenu(url, title, text, artwork, meta) {
        closeShareMenu();
        meta = meta || {};
        var isMediaShare = isMediaShareUrl(url);
        var u = encodeURIComponent(url);
        var t = encodeURIComponent(title);
        var message = encodeURIComponent((text || title) + ' ' + url);
        var targets = [
            ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(facebookShareUrl(url)) + '&quote=' + encodeURIComponent(text || title)],
            ['X (Twitter)', 'https://twitter.com/intent/tweet?url=' + u + '&text=' + t],
            ['Telegram', 'https://t.me/share/url?url=' + u + '&text=' + t],
            ['WhatsApp', 'https://api.whatsapp.com/send?text=' + message],
            ['VK', 'https://vk.com/share.php?url=' + u + '&title=' + t],
            ['Reddit', 'https://www.reddit.com/submit?url=' + u + '&title=' + t],
            ['Email', 'mailto:?subject=' + t + '&body=' + message]
        ];
        var html = '<div class="share-menu-box" role="dialog" aria-label="Share"><img class="share-menu-cover" src="' + escapeHtml(artwork || shareImageCandidates(title)[0]) +
            '" alt="" onerror="this.onerror=null;this.src=\'' + rootUrl('assets/img/mainlogo_m.png') + '\'"><h3>' + escapeHtml(title) +
            '</h3><p class="share-menu-text">' + escapeHtml(text || '').replace(/\n/g, '<br>') + '</p><div class="share-menu-list">';
        targets.forEach(function (item) {
            if (isMediaShare) {
                html += '<button type="button" class="share-menu-item" data-share-platform="' + escapeHtml(item[0]) +
                    '" data-share-platform-url="' + escapeHtml(item[1]) + '">' + item[0] + '</button>';
            } else {
                html += '<a class="share-menu-item" target="_blank" rel="noopener noreferrer" href="' + escapeHtml(item[1]) + '">' + item[0] + '</a>';
            }
        });
        html += '<button type="button" class="share-menu-item" data-share-copy="1">Copy link</button>' +
            '<button type="button" class="share-menu-item" data-share-instagram="1">Instagram</button>' +
            '</div><button type="button" class="share-menu-close" data-share-close="1">Close</button></div>';
        var wrap = document.createElement('div');
        wrap.id = 'share-menu';
        wrap.className = 'share-menu';
        wrap.innerHTML = html;
        wrap.addEventListener('click', function (event) {
            var el = event.target;
            if (el === wrap || el.getAttribute('data-share-close')) {
                closeShareMenu();
            } else if (el.getAttribute('data-share-copy')) {
                copyText(url, function (copied) {
                    showToast(copied ? 'Link copied to clipboard.' : 'Copy this link: ' + url);
                    closeShareMenu();
                });
            } else if (el.getAttribute('data-share-platform') && isMediaShare) {
                createSocialTrackPreview(
                    el.getAttribute('data-share-platform'),
                    title,
                    url,
                    artwork,
                    el.getAttribute('data-share-platform-url'),
                    meta.rank,
                    meta
                );
            } else if (el.getAttribute('data-share-instagram')) {
                if (isMediaShare) {
                    createInstagramTrackStory(title, url, artwork, meta.rank, meta);
                    return;
                }
                copyText(url, function (copied) {
                    showToast(copied ? 'Link copied. Paste it in Instagram (story, bio or message).' : 'Copy this link: ' + url);
                    window.open('https://www.instagram.com/', '_blank', 'noopener');
                    closeShareMenu();
                });
            } else if (el.className && String(el.className).indexOf('share-menu-item') !== -1) {
                window.setTimeout(closeShareMenu, 100);
            }
        });
        document.body.appendChild(wrap);
    }

    function closeInstagramTrackStoryPreview() {
        var preview = document.getElementById('instagram-track-story-preview');
        if (preview && preview.parentNode) {
            preview.parentNode.removeChild(preview);
        }
        if (instagramTrackStoryObjectUrl) {
            URL.revokeObjectURL(instagramTrackStoryObjectUrl);
            instagramTrackStoryObjectUrl = '';
        }
        instagramTrackStoryFile = null;
    }

    function showInstagramTrackStoryPreview(file, title, url) {
        closeInstagramTrackStoryPreview();
        instagramTrackStoryFile = file;
        instagramTrackStoryObjectUrl = URL.createObjectURL(file);
        var filename = String(title || 'luga-radio-track').toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '') || 'luga-radio-track';
        var isMobileShare = !!(navigator.userAgentData && navigator.userAgentData.mobile) ||
            !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
        var wrap = document.createElement('div');
        wrap.id = 'instagram-track-story-preview';
        wrap.className = 'share-menu instagram-story-preview';
        wrap.innerHTML = '<section class="share-menu-box" role="dialog" aria-modal="true" aria-labelledby="instagram-track-story-title">' +
            '<button type="button" class="share-menu-close" data-track-story-close aria-label="Close">Close</button>' +
            '<h3 id="instagram-track-story-title">Your track Story is ready</h3>' +
            '<p class="share-menu-text">Send this vertical image to Instagram, or download it and add it to your Story. Add the link as a sticker or caption.</p>' +
            '<img class="instagram-story-image" src="' + escapeHtml(instagramTrackStoryObjectUrl) + '" alt="LUGA RADIO track Story preview">' +
            '<div class="instagram-story-actions"><button type="button" class="share-menu-item" data-track-story-instagram>' +
            (isMobileShare ? 'Share image to Instagram' : 'Download image & open Instagram') + '</button>' +
            '<a class="share-menu-item" href="' + escapeHtml(instagramTrackStoryObjectUrl) + '" download="' + escapeHtml(filename) + '-story.png">Download image</a></div>' +
            '<button type="button" class="share-menu-item track-story-copy-link" data-track-story-copy>Copy track link</button></section>';
        wrap.addEventListener('click', function (event) {
            var target = event.target;
            var closeButton = target.closest ? target.closest('[data-track-story-close]') : null;
            var instagramButton = target.closest ? target.closest('[data-track-story-instagram]') : null;
            var copyButton = target.closest ? target.closest('[data-track-story-copy]') : null;
            if (target === wrap || closeButton) {
                closeInstagramTrackStoryPreview();
            } else if (instagramButton) {
                if (!isMobileShare) {
                    window.open('https://www.instagram.com/create/select/', '_blank', 'noopener');
                    var download = document.createElement('a');
                    download.href = instagramTrackStoryObjectUrl;
                    download.download = instagramTrackStoryFile.name;
                    download.click();
                    showToast('Image downloaded. In Instagram, choose Create and select the image.');
                    return;
                }
                var canShareInstagramFile = false;
                try {
                    canShareInstagramFile = !!(navigator.share && navigator.canShare &&
                        navigator.canShare({ files: [instagramTrackStoryFile] }));
                } catch (error) { }
                if (!canShareInstagramFile) {
                    var mobileDownload = document.createElement('a');
                    mobileDownload.href = instagramTrackStoryObjectUrl;
                    mobileDownload.download = instagramTrackStoryFile.name;
                    mobileDownload.click();
                    window.open('https://www.instagram.com/', '_blank', 'noopener');
                    showToast('Image downloaded. Add it to your Instagram Story.');
                    return;
                }
                navigator.share({
                    files: [instagramTrackStoryFile],
                    title: title,
                    text: 'Listen to ' + title + ' on LUGA RADIO: ' + url
                }).then(function () {
                    showToast('Choose Instagram to share the image.');
                }, function (error) {
                    if (!error || error.name !== 'AbortError') {
                        showToast('Could not open the share sheet. Download the image to post it.');
                    }
                });
            } else if (copyButton) {
                copyText(url, function (copied) {
                    showToast(copied ? 'Track link copied.' : 'Copy this track link: ' + url);
                });
            }
        });
        document.body.appendChild(wrap);
    }

    function closeSocialTrackPreview() {
        var preview = document.getElementById('social-track-preview');
        if (preview && preview.parentNode) {
            preview.parentNode.removeChild(preview);
        }
        if (socialTrackShareObjectUrl) {
            URL.revokeObjectURL(socialTrackShareObjectUrl);
            socialTrackShareObjectUrl = '';
        }
        socialTrackShareFile = null;
    }

    function showSocialTrackPreview(file, platform, title, url, shareUrl) {
        closeSocialTrackPreview();
        socialTrackShareFile = file;
        socialTrackShareObjectUrl = URL.createObjectURL(file);
        var filename = String(title || 'luga-radio-track').toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '') || 'luga-radio-track';
        var isMobileShare = !!(navigator.userAgentData && navigator.userAgentData.mobile) ||
            !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
        var showDesktopClipboardAction = !isMobileShare &&
            (platform === 'X (Twitter)' || platform === 'Facebook');
        var wrap = document.createElement('div');
        wrap.id = 'social-track-preview';
        wrap.className = 'share-menu instagram-story-preview social-track-preview';
        var sendLabel = platform === 'X (Twitter)' ?
            (isMobileShare ? 'Share image to X' : 'Open X with caption') : platform;
        var sendHelp = platform === 'X (Twitter)' ?
            (isMobileShare ?
                'Choose X from the device share menu to attach the generated PNG.' :
                'Open X with the message, then use Copy image and press Ctrl+V to attach it.') :
            (platform === 'Facebook' && !isMobileShare ?
                'Copy the caption and image separately. In Facebook, paste the caption first, then paste the image to attach it.' :
                'Open ' + platform + ' with the track link. Use Share image to send the PNG as an attachment to a supported app.');
        wrap.innerHTML = '<section class="share-menu-box" role="dialog" aria-modal="true" aria-labelledby="social-track-preview-title">' +
            '<button type="button" class="share-menu-close" data-social-preview-close aria-label="Close">Close</button>' +
            '<h3 id="social-track-preview-title">' + escapeHtml(platform) + ' image is ready</h3>' +
            '<p class="share-menu-text" data-social-share-status>' + escapeHtml(sendHelp) + '</p>' +
            '<img class="social-track-share-image" src="' + escapeHtml(socialTrackShareObjectUrl) + '" alt="LUGA RADIO ' + escapeHtml(platform) + ' share preview">' +
            '<div class="instagram-story-actions"><button type="button" class="share-menu-item" data-social-track-send>' + escapeHtml(sendLabel) + '</button>' +
            (showDesktopClipboardAction ? '<button type="button" class="share-menu-item" data-social-track-copy-image>Copy image (Ctrl+V)</button>' : '') +
            (platform === 'Facebook' && !isMobileShare ? '<button type="button" class="share-menu-item" data-social-track-copy-caption>Copy caption (Ctrl+V)</button>' : '') +
            '<button type="button" class="share-menu-item" data-social-track-native>Share image…</button>' +
            '<a class="share-menu-item" href="' + escapeHtml(socialTrackShareObjectUrl) + '" download="' + escapeHtml(filename) + '-share.png">Download image</a></div>' +
            '<button type="button" class="share-menu-item track-story-copy-link" data-social-track-copy>Copy track link</button></section>';
        wrap.addEventListener('click', function (event) {
            var target = event.target;
            var closeButton = target.closest ? target.closest('[data-social-preview-close]') : null;
            var sendButton = target.closest ? target.closest('[data-social-track-send]') : null;
            var copyImageButton = target.closest ? target.closest('[data-social-track-copy-image]') : null;
            var copyCaptionButton = target.closest ? target.closest('[data-social-track-copy-caption]') : null;
            var nativeButton = target.closest ? target.closest('[data-social-track-native]') : null;
            var copyButton = target.closest ? target.closest('[data-social-track-copy]') : null;
            if (target === wrap || closeButton) {
                closeSocialTrackPreview();
            } else if (sendButton) {
                sendSocialTrackShare(platform, title, url, shareUrl);
            } else if (copyImageButton) {
                if (!navigator.clipboard || !navigator.clipboard.write || !window.ClipboardItem) {
                    if (status) {
                        status.textContent = 'This browser cannot copy images. Use Download image, then attach the PNG in X.';
                    }
                    showToast('Image copy is unavailable. Use Download image instead.');
                    return;
                }
                navigator.clipboard.write([
                    new ClipboardItem({ 'image/png': socialTrackShareFile })
                ]).then(function () {
                    if (status) {
                        status.textContent = 'Image copied. Open X, then press Ctrl+V in the post composer.';
                    }
                    showToast('Image copied. Paste it into X with Ctrl+V.');
                }, function () {
                    if (status) {
                        status.textContent = 'Image copy was blocked. Use Download image, then attach the PNG in X.';
                    }
                    showToast('Image copy was blocked. Use Download image instead.');
                });
            } else if (copyCaptionButton) {
                copyText(socialTrackCaption(title), function (copied) {
                    if (status) {
                        status.textContent = copied ?
                            'Caption copied. Open Facebook, then press Ctrl+V in the post field.' :
                            'Caption copy was blocked. Select and copy the caption manually.';
                    }
                    showToast(copied ? 'Caption copied. Paste it into the Facebook post.' : 'Caption copy was blocked.');
                });
            } else if (nativeButton) {
                var canShareFile = false;
                try {
                    canShareFile = !!(navigator.share && navigator.canShare &&
                        navigator.canShare({ files: [socialTrackShareFile] }));
                } catch (error) { }
                if (!canShareFile) {
                    var download = document.createElement('a');
                    download.href = socialTrackShareObjectUrl;
                    download.download = socialTrackShareFile.name;
                    download.click();
                    showToast('Image downloaded. Attach it to your post.');
                    return;
                }
                navigator.share({
                    files: [socialTrackShareFile],
                    title: title,
                    text: '🎧 ' + title + '\nLUGA RADIO brings you Trance, Progressive House and dance music, streaming 24/7 from Cyprus.\n' + url
                }).then(function () {
                    showToast('Choose a supported social app to send the image.');
                }, function (error) {
                    if (!error || error.name !== 'AbortError') {
                        showToast('Could not open the share menu. Download the image to attach it manually.');
                    }
                });
            } else if (copyButton) {
                copyText(url, function (copied) {
                    showToast(copied ? 'Track link copied.' : 'Copy this track link: ' + url);
                });
            }
        });
        document.body.appendChild(wrap);
    }

    function socialTrackCaption(title) {
        if (socialShareContext.kind === 'mixshow') {
            return '🎧 LUGA RADIO mixshow: ' + title + (socialShareContext.artist ? ' with ' + socialShareContext.artist : '') +
                '\n\nLUGA RADIO\nTrance & Progressive from Cyprus · Streaming 24/7';
        }
        return '🎧 Now playing: ' + title + '\n\nLUGA RADIO\nTrance & Progressive from Cyprus · Streaming 24/7';
    }

    function socialTrackComposeUrl(platform, title, trackUrl, previewUrl, fallbackUrl) {
        var text = socialTrackCaption(title);
        var encodedPreview = encodeURIComponent(previewUrl);
        var encodedTitle = encodeURIComponent(title);
        var encodedText = encodeURIComponent(text);
        if (platform === 'Facebook') {
            return 'https://www.facebook.com/sharer/sharer.php?u=' + encodedPreview + '&quote=' + encodedText;
        }
        if (platform === 'X (Twitter)') {
            return 'https://twitter.com/intent/tweet?text=' + encodedText + '&url=' + encodedPreview;
        }
        if (platform === 'Telegram') {
            return 'https://t.me/share/url?url=' + encodedPreview + '&text=' + encodedText;
        }
        if (platform === 'WhatsApp') {
            return 'https://api.whatsapp.com/send?text=' + encodeURIComponent(text + ' ' + previewUrl);
        }
        if (platform === 'VK') {
            return 'https://vk.com/share.php?url=' + encodedPreview + '&title=' + encodedTitle;
        }
        if (platform === 'Reddit') {
            return 'https://www.reddit.com/submit?url=' + encodedPreview + '&title=' + encodedTitle;
        }
        if (platform === 'Email') {
            return 'mailto:?subject=' + encodedTitle + '&body=' + encodeURIComponent(text + '\n' + previewUrl + '\nTrack: ' + trackUrl);
        }
        return fallbackUrl;
    }

    function sendSocialTrackShare(platform, title, trackUrl, fallbackUrl) {
        var preview = document.getElementById('social-track-preview');
        var status = preview ? preview.querySelector('[data-social-share-status]') : null;
        var button = preview ? preview.querySelector('[data-social-track-send]') : null;
        var isXShare = platform === 'X (Twitter)';
        var isFacebookShare = platform === 'Facebook';
        var isMobileShare = !!(navigator.userAgentData && navigator.userAgentData.mobile) ||
            !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
        if ((isXShare || isFacebookShare) && isMobileShare) {
            var canShareFile = false;
            try {
                canShareFile = !!(navigator.share && navigator.canShare &&
                    navigator.canShare({ files: [socialTrackShareFile] }));
            } catch (error) { }
            if (canShareFile) {
                navigator.share({
                    files: [socialTrackShareFile],
                    title: title,
                    text: socialTrackCaption(title) + '\n\n' + trackUrl
                }).then(function () {
                    showToast('Choose ' + platform + ' in the device share menu to send the image.');
                }, function (error) {
                    if (!error || error.name !== 'AbortError') {
                        showToast('Could not share the image. Download it and attach it in ' + platform + '.');
                    }
                });
                return;
            }
            if (status) {
                status.textContent = 'This mobile browser cannot send files directly to X. Opening X with the track link instead.';
            }
            showToast('Image sharing is unavailable here. Opening X with the track link.');
        }
        var popup = window.open('about:blank', '_blank');
        if (!popup) {
            if (status) {
                status.textContent = 'Allow pop-ups to open ' + platform + ' with the prepared post.';
            }
            showToast('Allow pop-ups to continue to ' + platform + '.');
            return;
        }
        try {
            popup.document.title = 'Preparing share…';
            popup.document.body.textContent = 'Preparing the image and share link…';
            popup.opener = null;
        } catch (error) { }
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.textContent = 'Uploading the image and preparing your ' + platform + ' post…';
        }

        function openCompose(previewUrl) {
            var destination = socialTrackComposeUrl(platform, title, trackUrl, previewUrl, fallbackUrl);
            function navigateToCompose() {
                try {
                    popup.location.href = destination;
                } catch (error) {
                    window.location.href = destination;
                }
                if (button) {
                    button.disabled = false;
                }
            }
            navigateToCompose();
        }

        function showUploadError(reason) {
            if (popup && !popup.closed) {
                popup.close();
            }
            if (button) {
                button.disabled = false;
            }
            if (status) {
                status.textContent = 'Could not prepare the image (' + reason + '). Check the connection and try again.';
            }
            showToast('The image could not be prepared for ' + platform + '.');
        }

        var reader = new FileReader();
        reader.onerror = function () {
            showUploadError('file_read_failed');
        };
        reader.onload = function () {
            requestJson('POST', rootUrl('social_share.php'), JSON.stringify({
                title: title,
                description: 'LUGA RADIO brings you Trance, Progressive House and dance music, streaming 24/7 from Cyprus. Featuring ' + title + '.',
                track_url: trackUrl,
                image: reader.result
            }), '', function (code, data) {
                if (code >= 200 && code < 300 && data && data.ok && data.url) {
                    if (status) {
                        status.textContent = 'Opening ' + platform + ' with the generated image preview…';
                    }
                    openCompose(data.url);
                    return;
                }
                showUploadError(data && data.error ? data.error : 'upload_failed');
            });
        };
        reader.readAsDataURL(socialTrackShareFile);
    }

    function createSocialTrackPreview(platform, title, url, artwork, shareUrl, rank, meta) {
        closeShareMenu();
        var track = shareTrackInfo(title, meta);
        var isMixshowImage = !!(meta && meta.artist);
        function render(source) {
            loadStoryImage(source || rootUrl('assets/img/lugaradio_white.jpg'), function (image) {
                var canvas = document.createElement('canvas');
                canvas.width = 1200;
                canvas.height = 630;
                var context = canvas.getContext('2d');
                if (!context || !canvas.toBlob) {
                    showToast('This browser cannot create a Facebook image. Try again on another device.');
                    return;
                }
                var background = context.createLinearGradient(0, 0, canvas.width, canvas.height);
                background.addColorStop(0, '#9d1717');
                background.addColorStop(.58, '#531111');
                background.addColorStop(1, '#1b1010');
                context.fillStyle = background;
                context.fillRect(0, 0, canvas.width, canvas.height);
                if (image) {
                    drawStoryCover(context, image, 48, 48, 534);
                }
                context.textAlign = 'left';
                context.fillStyle = '#ffad68';
                context.font = '700 22px Arial, sans-serif';
                context.fillText('LUGA RADIO  ·  CYPRUS', 630, 115);
                context.fillStyle = '#ffffff';
                context.font = '700 20px Arial, sans-serif';
                context.fillText('ON AIR  ·  24/7', 630, 157);
                var chartRank = parseInt(rank, 10);
                if (chartRank >= 1 && chartRank <= 40) {
                    drawTop40RankBadge(context, chartRank, 630, 178, 140, 110);
                }
                var trackInfoOffset = chartRank >= 1 && chartRank <= 40 ? 78 : 0;
                context.fillStyle = '#ffe0c5';
                context.font = '700 28px Arial, sans-serif';
                context.fillText(fitStoryText(context, track.artist || 'LUGA RADIO', 520), 630, 250 + trackInfoOffset);
                context.fillStyle = '#ffffff';
                context.font = '700 42px Arial, sans-serif';
                context.fillText(fitStoryText(context, track.title || title, 520), 630, 320 + trackInfoOffset);
                context.fillStyle = 'rgba(255, 255, 255, .78)';
                context.font = '400 20px Arial, sans-serif';
                context.fillText(isMixshowImage ? 'MIXSHOW  ·  Trance  ·  Progressive' : 'Trance  ·  Progressive  ·  Dance', 630, 375 + trackInfoOffset);
                context.fillStyle = '#ffad68';
                context.font = '700 19px Arial, sans-serif';
                context.fillText(window.location.host.toUpperCase(), 630, 515);
                context.fillStyle = 'rgba(255, 255, 255, .72)';
                context.font = '400 18px Arial, sans-serif';
                context.fillText('Listen live from Cyprus', 630, 550);
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        showToast('Could not create the ' + platform + ' image.');
                        return;
                    }
                    showSocialTrackPreview(
                        new File([blob], 'luga-radio-' + String(platform).toLowerCase().replace(/[^a-z]+/g, '-') + '-share.png', { type: 'image/png' }),
                        platform,
                        title,
                        url,
                        shareUrl
                    );
                }, 'image/png');
            });
        }
        if (artwork || isMixshowImage) {
            render(artwork);
        } else {
            resolveTrackArtwork(shareTrackFromName(title), render);
        }
    }

    function createInstagramTrackStory(title, url, artwork, rank, meta) {
        closeShareMenu();
        var track = shareTrackInfo(title, meta);
        var isMixshowImage = !!(meta && meta.artist);
        function render(source) {
            loadStoryImage(source || rootUrl('assets/img/lugaradio_white.jpg'), function (image) {
                var canvas = document.createElement('canvas');
                canvas.width = 1080;
                canvas.height = 1920;
                var context = canvas.getContext('2d');
                if (!context || !canvas.toBlob) {
                    showToast('This browser cannot create a Story image. Try again on a phone.');
                    return;
                }

                var background = context.createLinearGradient(0, 0, canvas.width, canvas.height);
                background.addColorStop(0, '#351111');
                background.addColorStop(.52, '#8e1111');
                background.addColorStop(1, '#190d12');
                context.fillStyle = background;
                context.fillRect(0, 0, canvas.width, canvas.height);
                if (image) {
                    context.save();
                    context.globalAlpha = .3;
                    context.filter = 'blur(42px)';
                    context.drawImage(image, -100, 0, 1280, 1280);
                    context.restore();
                }
                var shade = context.createLinearGradient(0, 0, 0, canvas.height);
                shade.addColorStop(0, 'rgba(24, 9, 12, .48)');
                shade.addColorStop(.5, 'rgba(24, 9, 12, .14)');
                shade.addColorStop(1, 'rgba(24, 9, 12, .86)');
                context.fillStyle = shade;
                context.fillRect(0, 0, canvas.width, canvas.height);

                context.textAlign = 'center';
                context.fillStyle = '#ffad68';
                context.font = '700 32px Arial, sans-serif';
                context.fillText('LUGA RADIO  ·  CYPRUS', 540, 180);
                context.fillStyle = '#ffffff';
                context.font = '700 26px Arial, sans-serif';
                context.fillText('ON AIR  ·  24/7', 540, 235);
                var chartRank = parseInt(rank, 10);
                if (chartRank >= 1 && chartRank <= 40) {
                    drawTop40RankBadge(context, chartRank, 470, 255, 140, 110);
                }
                context.shadowColor = 'rgba(0, 0, 0, .45)';
                context.shadowBlur = 28;
                drawStoryCover(context, image, 100, 385, 880);
                context.shadowBlur = 0;

                context.fillStyle = '#ffad68';
                context.font = '700 30px Arial, sans-serif';
                context.fillText(fitStoryText(context, track.artist || 'LUGA RADIO', 920), 540, 1370);
                context.fillStyle = '#ffffff';
                context.font = '700 58px Arial, sans-serif';
                context.fillText(fitStoryText(context, track.title || title, 960), 540, 1450);
                context.fillStyle = '#ffe0c5';
                context.font = '400 28px Arial, sans-serif';
                context.fillText('Listen live from Cyprus', 540, 1530);
                context.fillStyle = '#ffffff';
                context.beginPath();
                context.moveTo(343, 1620);
                context.lineTo(737, 1620);
                context.arcTo(780, 1620, 780, 1663, 43);
                context.arcTo(780, 1706, 737, 1706, 43);
                context.lineTo(343, 1706);
                context.arcTo(300, 1706, 300, 1663, 43);
                context.arcTo(300, 1620, 343, 1620, 43);
                context.closePath();
                context.fillStyle = '#a51a1a';
                context.fill();
                context.fillStyle = '#ffffff';
                context.font = '700 30px Arial, sans-serif';
                context.fillText('TUNE IN  ·  ' + window.location.host.toUpperCase(), 540, 1675);
                context.fillStyle = 'rgba(255, 255, 255, .72)';
                context.font = '400 23px Arial, sans-serif';
                context.fillText(isMixshowImage ? 'MIXSHOW  ·  Trance  ·  Progressive' : 'Trance  ·  Progressive  ·  Dance', 540, 1800);

                canvas.toBlob(function (blob) {
                    if (!blob) {
                        showToast('Could not create the Instagram Story image.');
                        return;
                    }
                    showInstagramTrackStoryPreview(
                        new File([blob], 'luga-radio-track-story.png', { type: 'image/png' }),
                        title,
                        url
                    );
                }, 'image/png');
            });
        }
        if (artwork || isMixshowImage) {
            render(artwork);
        } else {
            resolveTrackArtwork(track, render);
        }
    }

    function loadPage(url, page, pushState) {
        var thisRequest = ++requestNumber;
        request('GET', url, null, null, function (status, responseText) {
            if (thisRequest !== requestNumber) {
                return;
            }
            // Track/episode pages that could not be matched still come back as a full 404 page
            // ("This track could not be found") - render it instead of failing silently.
            var parsed = new DOMParser().parseFromString(responseText || '', 'text/html');
            var nextMain = parsed.querySelector('.main-content');
            var currentMain = document.querySelector('.main-content');
            if ((status < 200 || status >= 300) && !nextMain) {
                showRouteError('This section could not be loaded. Please try again.');
                return;
            }
            if (!nextMain || !currentMain) {
                showRouteError('The page response was incomplete.');
                return;
            }
            currentMain.innerHTML = nextMain.innerHTML;
            syncSeoHead(parsed);
            if (pushState) {
                window.history.pushState({
                    page: page,
                    returnUrl: window.location.pathname + window.location.search + window.location.hash
                }, '', url);
            }
            var bodyPage = parsed.body.getAttribute('data-page') || page;
            initPage(bodyPage);
            closeMobileMenu();
            window.scrollTo(0, 0);
        });
    }

    function findInternalPageLink(target) {
        var element = target;
        while (element && element !== document) {
            if (element.tagName && element.tagName.toLowerCase() === 'a') {
                var page = element.getAttribute('data-page');
                var href = element.getAttribute('href');
                if (page && href) {
                    return { page: page, href: href };
                }
            }
            element = element.parentNode;
        }
        return null;
    }

    function showRouteError(message) {
        var content = document.getElementById('route-content');
        if (!content) {
            // The main page renders its content directly in .main-content (no #route-content).
            content = document.querySelector('.main-content');
        }
        if (content) {
            content.innerHTML = '<div class="notice notice-error">' + escapeHtml(message) + '</div>';
        }
    }

    function closeMobileMenu() {
        var toggle = document.querySelector('.menu-toggle');
        var nav = document.getElementById('site-navigation');
        if (toggle && nav) {
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Open menu');
            nav.className = 'navigation';
        }
    }

    function loadHome() {
        refreshTodayShows();
        loadHomeBattle();
        configureHomeChat();
        refreshChat();
        chatTimer = setInterval(function () {
            if (currentPage === 'main') {
                refreshChat();
            }
        }, 15000);
        loadGeo();
        geoRefreshTimer();
        startLiveListeners();
    }

    // Admin-only live listener counter in the hero (mode is set in the admin panel).
    function startLiveListeners() {
        var chip = document.getElementById('live-listeners');
        if (!chip) {
            return;
        }
        refreshLiveListeners();
        clearInterval(liveListenersTimer);
        liveListenersTimer = setInterval(function () {
            if (currentPage === 'main' && !document.hidden) {
                refreshLiveListeners();
            }
        }, 15000);
    }

    function refreshLiveListeners() {
        var chip = document.getElementById('live-listeners');
        if (!chip || liveListenersBusy) {
            return;
        }
        liveListenersBusy = true;
        requestJson('GET', rootUrl('listeners_live.php'), null, getToken(), function (status, data) {
            liveListenersBusy = false;
            var chipNow = document.getElementById('live-listeners');
            if (!chipNow) {
                return;
            }
            var value = chipNow.querySelector('[data-live-listeners-value]');
            var deltaCell = chipNow.querySelector('[data-live-listeners-delta]');
            if (!value || !deltaCell) {
                return;
            }
            if (status !== 200 || !data || !data.ok) {
                chipNow.hidden = true;
                return;
            }
            if (data.mode === 'off') {
                chipNow.hidden = true;
                clearInterval(liveListenersTimer);
                liveListenersTimer = null;
                return;
            }
            if (!data.allowed) {
                chipNow.hidden = true;
                // Guests stop polling while the counter is admin-only; they refresh with the next page load.
                if (!data.is_admin) {
                    clearInterval(liveListenersTimer);
                    liveListenersTimer = null;
                }
                return;
            }
            var total = typeof data.current === 'number' ? data.current : null;
            value.textContent = total === null ? '—' : String(total);
            deltaCell.textContent = '';
            deltaCell.className = 'live-listeners-delta';
            if (typeof data.delta === 'number') {
                if (data.delta === 0) {
                    deltaCell.textContent = '±0';
                    deltaCell.className = 'live-listeners-delta is-flat';
                } else if (data.delta > 0) {
                    deltaCell.textContent = '▲' + data.delta;
                    deltaCell.className = 'live-listeners-delta is-up';
                } else {
                    deltaCell.textContent = '▼' + Math.abs(data.delta);
                    deltaCell.className = 'live-listeners-delta is-down';
                }
            }
            chipNow.hidden = false;
        });
    }

    function geoRefreshTimer() {
        clearInterval(geoTimer);
        geoTimer = setInterval(function () {
            if (currentPage === 'main') {
                loadGeo();
            }
        }, 60000);
    }

    // Two regional indicator symbols make a country flag, so no image assets are needed.
    function countryFlag(code) {
        var cc = String(code || '').toUpperCase();
        if (!/^[A-Z]{2}$/.test(cc)) {
            return '\u2022';
        }
        var out = '';
        for (var i = 0; i < 2; i++) {
            var point = 0x1F1E6 + cc.charCodeAt(i) - 65;
            out += String.fromCharCode(0xD800 + ((point - 0x10000) >> 10), 0xDC00 + ((point - 0x10000) & 0x3FF));
        }
        return out;
    }

    // Real flag image (no emoji dependencies); the country code is printed next to it.
    function flagImage(code) {
        var cc = String(code || '').toLowerCase();
        if (!/^[a-z]{2}$/.test(cc)) {
            return '';
        }
        return '<img class="geo-flag-img" src="https://flagcdn.com/h20/' + cc + '.png" alt=""' +
            ' width="27" height="20" loading="lazy" onerror="this.onerror=null;this.style.visibility=\'hidden\'">';
    }

    function loadGeo() {
        var card = document.getElementById('geo-card');
        if (!card || geoRequestPending || document.hidden) {
            return;
        }
        geoRequestPending = true;
        requestJson('GET', rootUrl('geo_api.php'), null, null, function (status, data) {
            geoRequestPending = false;
            if (currentPage !== 'main' || !document.getElementById('geo-card')) {
                return;
            }
            if (status !== 200 || !data || !data.ok || !data.available) {
                card.hidden = true;
                return;
            }
            renderGeo(card, data);
        });
    }

    function renderGeo(card, data) {
        var rows = data.countries || [];
        var currentTotal = parseInt(data.current_total, 10) || 0;
        var samples = parseInt(data.samples_24h, 10) || 0;
        if (!rows.length || (!currentTotal && !samples)) {
            card.hidden = true;
            return;
        }
        // Only flags: no per-country numbers keep the card compact.
        var limit = 24;
        var html = '';
        for (var i = 0; i < rows.length && i < limit; i++) {
            html += '<span class="geo-item" title="' + escapeHtml(rows[i].country || rows[i].cc) + '">' +
                flagImage(rows[i].cc) + escapeHtml(String(rows[i].cc || '').toUpperCase()) + '</span>';
        }
        if (rows.length > limit) {
            html += '<span class="geo-more">+' + (rows.length - limit) + '</span>';
        }
        var countries = parseInt(data.countries_24h, 10) || rows.length;
        var counter = card.querySelector('[data-geo-countries]');
        if (counter) {
            counter.textContent = String(countries);
        }
        var list = document.getElementById('geo-list');
        if (list) {
            list.innerHTML = html;
        }
        var note = card.querySelector('[data-geo-note]');
        if (note) {
            var stamp = data.updated ? new Date(data.updated * 1000) : null;
            note.textContent = 'Listeners in the last 24 hours' +
                (stamp ? ' · updated ' + ('0' + stamp.getHours()).slice(-2) + ':' +
                    ('0' + stamp.getMinutes()).slice(-2) : '');
        }
        card.hidden = false;
    }

    function battleApiUrl(action, query) {
        return rootUrl('track_battles_api.php?action=' + encodeURIComponent(action) + (query ? '&' + query : ''));
    }

    function battleTrackName(track) {
        return (track && track.artist ? track.artist + ' — ' : '') + (track && track.title ? track.title : 'Track');
    }

    function battleSharePath(id) {
        return rootUrl('index.php?page=battle&id=' + encodeURIComponent(id));
    }

    function battleShareUrl(id) {
        return window.location.origin + battleSharePath(id);
    }

    function facebookShareUrl(url) {
        if (!/[?&]page=battle(?:&|$)/.test(url)) {
            return url;
        }
        var date = new Date();
        var cacheVersion = String(date.getFullYear()) +
            ('0' + (date.getMonth() + 1)).slice(-2) +
            ('0' + date.getDate()).slice(-2);
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'fbshare=' + cacheVersion + '-2';
    }

    function loadStoryImage(source, callback) {
        var image = new Image();
        image.crossOrigin = 'anonymous';
        image.onload = function () { callback(image); };
        image.onerror = function () {
            if (source !== rootUrl('assets/img/lugaradio_white.jpg')) {
                loadStoryImage(rootUrl('assets/img/lugaradio_white.jpg'), callback);
                return;
            }
            callback(null);
        };
        image.src = source;
    }

    function fitStoryText(context, text, maxWidth) {
        var value = String(text || '');
        while (value.length > 3 && context.measureText(value).width > maxWidth) {
            value = value.substring(0, value.length - 2) + '\u2026';
        }
        return value;
    }

    // Draws "when the mixshow airs" (Cyprus time): a small label and up to two schedule lines; extra slots become "+N more".
    // Uses the text alignment already set on the context.
    function drawMixshowSchedule(context, schedule, x, labelY, firstLineY, lineGap, labelSize, lineSize, maxWidth) {
        if (!schedule || !schedule.length) {
            return false;
        }
        context.fillStyle = '#ffad68';
        context.font = '700 ' + labelSize + 'px Arial, sans-serif';
        context.fillText('ON AIR  ·  CYPRUS TIME', x, labelY);
        var lines = schedule.slice(0, 2);
        if (schedule.length > 2) {
            lines[1] = schedule[1] + '  (+' + (schedule.length - 2) + ' more)';
        }
        context.fillStyle = '#ffffff';
        context.font = '700 ' + lineSize + 'px Arial, sans-serif';
        for (var lineIndex = 0; lineIndex < lines.length; lineIndex++) {
            context.fillText(fitStoryText(context, lines[lineIndex], maxWidth), x, firstLineY + lineIndex * lineGap);
        }
        return true;
    }

    function drawStoryCover(context, image, x, y, size) {
        context.save();
        context.beginPath();
        context.rect(x, y, size, size);
        context.clip();
        context.fillStyle = '#351111';
        context.fillRect(x, y, size, size);
        if (image) {
            var scale = Math.max(size / image.width, size / image.height);
            var width = image.width * scale;
            var height = image.height * scale;
            context.drawImage(image, x + (size - width) / 2, y + (size - height) / 2, width, height);
        }
        context.restore();
    }

    function drawTop40RankBadge(context, rank, x, y, width, height) {
        var place = parseInt(rank, 10);
        if (!isFinite(place) || place < 1 || place > 40) {
            return;
        }
        var radius = 14;
        context.save();
        context.beginPath();
        context.moveTo(x + radius, y);
        context.lineTo(x + width - radius, y);
        context.arcTo(x + width, y, x + width, y + radius, radius);
        context.lineTo(x + width, y + height - radius);
        context.arcTo(x + width, y + height, x + width - radius, y + height, radius);
        context.lineTo(x + radius, y + height);
        context.arcTo(x, y + height, x, y + height - radius, radius);
        context.lineTo(x, y + radius);
        context.arcTo(x, y, x + radius, y, radius);
        context.closePath();
        context.fillStyle = 'rgba(25, 13, 16, .94)';
        context.fill();
        context.lineWidth = 3;
        context.strokeStyle = '#f97519';
        context.stroke();

        var medalX = x + width / 2;
        var medalY = y + 22;
        context.beginPath();
        context.arc(medalX, medalY, 14, 0, Math.PI * 2);
        context.fillStyle = '#f97519';
        context.fill();
        context.lineWidth = 2;
        context.strokeStyle = '#ffd27a';
        context.stroke();
        context.textAlign = 'center';
        context.textBaseline = 'middle';
        context.fillStyle = '#fff';
        context.font = '700 17px Arial, sans-serif';
        context.fillText('★', medalX, medalY + 1);

        context.textAlign = 'center';
        context.textBaseline = 'alphabetic';
        context.fillStyle = '#ffad68';
        context.font = '700 14px Arial, sans-serif';
        context.fillText('TOP 40', medalX, y + 53);
        context.fillStyle = '#fff';
        var rankText = '#' + place;
        var rankFontSize = 42;
        var maxRankWidth = width - 16;
        context.font = '900 ' + rankFontSize + 'px Arial, sans-serif';
        while (rankFontSize > 12 && context.measureText(rankText).width > maxRankWidth) {
            rankFontSize--;
            context.font = '900 ' + rankFontSize + 'px Arial, sans-serif';
        }
        context.fillText(rankText, medalX, y + 101, maxRankWidth);
        context.restore();
    }

    function showInstagramStoryPreview(file, battle, battleUrl, csrfToken) {
        if (instagramStoryObjectUrl) {
            URL.revokeObjectURL(instagramStoryObjectUrl);
        }
        instagramStoryFile = file;
        instagramStoryObjectUrl = URL.createObjectURL(file);
        closeShareMenu();
        var wrap = document.createElement('div');
        wrap.id = 'instagram-story-preview';
        wrap.className = 'share-menu instagram-story-preview';
        wrap.innerHTML = '<section class="share-menu-box" role="dialog" aria-modal="true" aria-labelledby="instagram-story-title">' +
            '<button type="button" class="share-menu-close" data-story-close aria-label="Close">Close</button>' +
            '<h3 id="instagram-story-title">Instagram Story image is ready</h3>' +
            '<p class="share-menu-text">Share the image, choose Instagram, then select Story. Copy the battle link below and add it with Instagram’s Link sticker. You will confirm the post in Instagram.</p>' +
            '<p class="share-menu-text" data-story-upload-status role="status" aria-live="polite">Uploading the image to create a public link…</p>' +
            '<img class="instagram-story-image" src="' + escapeHtml(instagramStoryObjectUrl) + '" alt="Track Battle story preview">' +
            '<div class="instagram-story-actions"><button type="button" class="share-menu-item" data-story-share>Share image…</button>' +
            '<a class="share-menu-item" href="' + escapeHtml(instagramStoryObjectUrl) + '" download="luga-radio-track-battle-story.png">Download image</a></div>' +
            '<div class="instagram-story-public-link" data-story-public-link hidden><a data-story-image-url target="_blank" rel="noopener noreferrer"></a>' +
            '<button type="button" class="share-menu-item" data-story-copy-image>Copy public image link</button></div>' +
            '<button type="button" class="share-menu-close" data-story-copy="' + escapeHtml(battleUrl) + '">Copy battle link</button>' +
            '<div class="instagram-story-music"><h4>Find music in Instagram</h4>' +
            '<p class="share-menu-text">In the Music sticker, search for either track below. Instagram adds music inside its app; this site cannot attach it automatically.</p>' +
            '<div class="instagram-story-music-tracks">' +
            '<button type="button" class="share-menu-item" data-story-copy-track="' +
            escapeHtml((battle.track_a.artist || '') + ' - ' + (battle.track_a.title || '')) + '">Copy: ' +
            escapeHtml((battle.track_a.artist || '') + ' - ' + (battle.track_a.title || '')) + '</button>' +
            '<button type="button" class="share-menu-item" data-story-copy-track="' +
            escapeHtml((battle.track_b.artist || '') + ' - ' + (battle.track_b.title || '')) + '">Copy: ' +
            escapeHtml((battle.track_b.artist || '') + ' - ' + (battle.track_b.title || '')) + '</button>' +
            '</div></div></section>';
        wrap.addEventListener('click', function (event) {
            var target = event.target;
            var closeButton = target.closest ? target.closest('[data-story-close]') : null;
            var shareButton = target.closest ? target.closest('[data-story-share]') : null;
            var copyButton = target.closest ? target.closest('[data-story-copy]') : null;
            var copyImageButton = target.closest ? target.closest('[data-story-copy-image]') : null;
            var copyTrackButton = target.closest ? target.closest('[data-story-copy-track]') : null;
            if (target === wrap || closeButton) {
                closeInstagramStoryPreview();
            } else if (shareButton) {
                shareInstagramStory(battle, battleUrl);
            } else if (copyButton) {
                copyText(battleUrl, function (copied) {
                    showToast(copied ? 'Battle link copied. Add it to your Story with an Instagram link sticker.' :
                        'Copy this link and add it to your Story: ' + battleUrl);
                });
            } else if (copyImageButton) {
                var imageLink = wrap.querySelector('[data-story-image-url]');
                var publicImageUrl = imageLink ? imageLink.href : '';
                if (publicImageUrl) {
                    copyText(publicImageUrl, function (copied) {
                        showToast(copied ? 'Public Story image link copied.' : 'Copy this image link: ' + publicImageUrl);
                    });
                }
            } else if (copyTrackButton) {
                var trackSearch = copyTrackButton.getAttribute('data-story-copy-track') || '';
                copyText(trackSearch, function (copied) {
                    showToast(copied ? 'Track name copied. Search for it in Instagram Music.' :
                        'Search for this track in Instagram Music: ' + trackSearch);
                });
            }
        });
        document.body.appendChild(wrap);
        uploadInstagramStoryImage(file, battle, csrfToken, wrap);
    }

    function uploadInstagramStoryImage(file, battle, csrfToken, preview) {
        var status = preview.querySelector('[data-story-upload-status]');
        var reader = new FileReader();
        reader.onerror = function () {
            status.textContent = 'Could not read the image for upload. It is still available to share or download on this device.';
        };
        reader.onload = function () {
            requestJson('POST', battleApiUrl('story_upload'), JSON.stringify({
                battle_id: battle.battle_id,
                image: reader.result,
                csrf_token: csrfToken
            }), getToken(), function (httpStatus, data) {
                if (httpStatus !== 200 || !data || !data.ok || !data.story_url) {
                    status.textContent = 'Could not create a public image link. The image is still available to share or download on this device.';
                    return;
                }
                var expiresAt = new Date(data.expires_at * 1000);
                status.textContent = 'Public image link created. Expires ' + expiresAt.toLocaleDateString() + '.';
                var linkGroup = preview.querySelector('[data-story-public-link]');
                var link = preview.querySelector('[data-story-image-url]');
                if (linkGroup && link) {
                    link.href = data.story_url;
                    link.textContent = 'Open public Story image';
                    linkGroup.hidden = false;
                }
            });
        };
        reader.readAsDataURL(file);
    }

    function closeInstagramStoryPreview() {
        var preview = document.getElementById('instagram-story-preview');
        if (preview && preview.parentNode) {
            preview.parentNode.removeChild(preview);
        }
        if (instagramStoryObjectUrl) {
            URL.revokeObjectURL(instagramStoryObjectUrl);
            instagramStoryObjectUrl = '';
        }
        instagramStoryFile = null;
    }

    function shareInstagramStory(battle, battleUrl) {
        if (!instagramStoryFile || !navigator.share || !navigator.canShare ||
                !navigator.canShare({ files: [instagramStoryFile] })) {
            showToast('Image sharing is not supported here. Download the image and add it to an Instagram Story.');
            return;
        }
        navigator.share({
            files: [instagramStoryFile],
            title: battle.title || 'LUGA RADIO Track Battle',
            text: 'Vote in the LUGA RADIO Track Battle: ' + battleUrl
        }).then(function () {
            showToast('Choose Instagram, then select Story and publish in the Instagram app.');
        }, function (error) {
            if (!error || error.name !== 'AbortError') {
                showToast('Could not open the share sheet. Download the image and add it to an Instagram Story.');
            }
        });
    }

    function createInstagramBattleStory(button) {
        var battleId = button.getAttribute('data-battle-id') || '';
        if (!battleId) {
            showToast('This battle is unavailable for sharing.');
            return;
        }
        button.disabled = true;
        requestJson('GET', battleApiUrl('battle', 'id=' + encodeURIComponent(battleId)), null, getToken(), function (status, data) {
            button.disabled = false;
            if (status !== 200 || !data || !data.ok || !data.battle) {
                showToast('The battle story image could not be prepared.');
                return;
            }
            battleCsrfToken = data.csrf_token || battleCsrfToken;
            var battle = data.battle;
            var tracks = [battle.track_a, battle.track_b];
            var sources = [];
            var loaded = 0;
            tracks.forEach(function (track, index) {
                resolveTrackArtwork({
                    name: (track.artist || '') + ' - ' + (track.title || ''),
                    artist: track.artist || '',
                    title: track.title || ''
                }, function (source) {
                    sources[index] = source;
                    loaded++;
                    if (loaded === tracks.length) {
                        renderInstagramBattleStory(battle, sources, battleCsrfToken);
                    }
                });
            });
        });
    }

    function renderInstagramBattleStory(battle, sources, csrfToken) {
        var canvas = document.createElement('canvas');
        canvas.width = 1080;
        canvas.height = 1920;
        var context = canvas.getContext('2d');
        if (!context || !canvas.toBlob) {
            showToast('This browser cannot create a Story image. Open the battle on a phone to share it.');
            return;
        }
        var images = [];
        var remaining = sources.length;
        sources.forEach(function (source, index) {
            loadStoryImage(source, function (image) {
                images[index] = image;
                remaining--;
                if (!remaining) {
                    paintInstagramBattleStory(canvas, context, images, battle, csrfToken);
                }
            });
        });
    }

    function paintInstagramBattleStory(canvas, context, images, battle, csrfToken) {
        var gradient = context.createLinearGradient(0, 0, canvas.width, canvas.height);
        gradient.addColorStop(0, '#351111');
        gradient.addColorStop(.52, '#8e1111');
        gradient.addColorStop(1, '#190d12');
        context.fillStyle = gradient;
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.textAlign = 'center';
        context.fillStyle = '#ffad68';
        context.font = '700 38px Arial, sans-serif';
        context.fillText('LUGA RADIO  ·  TRACK BATTLE', 540, 190);
        context.fillStyle = '#ffffff';
        context.font = '700 64px Arial, sans-serif';
        context.fillText('WHICH TRACK WINS?', 540, 290);
        var coverSize = 380;
        drawStoryCover(context, images[0], 350, 390, coverSize);
        var trackA = battle.track_a || {};
        var trackB = battle.track_b || {};
        context.fillStyle = '#ffffff';
        context.font = '700 44px Arial, sans-serif';
        context.fillText(fitStoryText(context, trackA.title || 'Track A', 950), 540, 830);
        context.font = '400 34px Arial, sans-serif';
        context.fillStyle = '#ffe0c5';
        context.fillText(fitStoryText(context, trackA.artist || '', 950), 540, 875);
        context.fillStyle = '#ffad68';
        context.font = '900 48px Arial, sans-serif';
        context.fillText('VS', 540, 965);
        drawStoryCover(context, images[1], 350, 1010, coverSize);
        context.fillStyle = '#ffffff';
        context.font = '700 44px Arial, sans-serif';
        context.fillText(fitStoryText(context, trackB.title || 'Track B', 950), 540, 1435);
        context.font = '400 34px Arial, sans-serif';
        context.fillStyle = '#ffe0c5';
        context.fillText(fitStoryText(context, trackB.artist || '', 950), 540, 1480);
        context.fillStyle = '#ffffff';
        context.font = '700 38px Arial, sans-serif';
        context.fillText('VOTE NOW', 540, 1710);
        context.font = '400 27px Arial, sans-serif';
        context.fillStyle = '#ffe0c5';
        context.fillText('Add the battle link with Instagram’s Link sticker', 540, 1765);
        canvas.toBlob(function (blob) {
            if (!blob) {
                showToast('Could not create the Instagram Story image.');
                return;
            }
            var file = new File([blob], 'luga-radio-track-battle-story.png', { type: 'image/png' });
            showInstagramStoryPreview(file, battle, battleShareUrl(battle.battle_id), csrfToken);
        }, 'image/png');
    }

    function battleCardMarkup(battle, compact) {
        var id = escapeHtml(battle.battle_id);
        var isCompact = !!compact;
        var shareUrl = escapeHtml(battleShareUrl(battle.battle_id));
        var shareText = 'Two tracks. One winner. Which one gets your vote? Join today\'s Track Battle on LUGA RADIO!';
        var html = '<div class="battle-heading"><div><p class="eyebrow">TRACK BATTLE</p><h2>' +
            escapeHtml(battle.title || 'Track Battle of the Day') + '</h2></div><span class="battle-status-group"><time data-battle-countdown></time><span class="battle-status" data-battle-status></span></span></div>' +
            '<div class="battle-contestants">' +
            renderBattleTrack(battle, 'a', isCompact) +
            '<span class="battle-versus" aria-hidden="true">VS</span>' +
            renderBattleTrack(battle, 'b', isCompact) +
            '</div>' +
            '<div class="battle-results' + (battle.has_votes ? '' : ' is-empty') + '" data-battle-results>' +
            '<div class="battle-percent-row"><span data-battle-percent="a">50%</span><span data-battle-percent="b">50%</span></div>' +
            '<div class="battle-progress" role="img" aria-label="Vote results"><span class="battle-progress-a" data-battle-bar="a"></span><span class="battle-progress-b" data-battle-bar="b"></span></div></div>' +
            '<p class="battle-feedback" data-battle-feedback role="status" aria-live="polite"></p>';
        if (!isCompact) {
            html += '<div class="battle-full-meta"><span>' + escapeHtml(battle.date || '') + '</span></div>' +
                '<div class="battle-share-row"><button class="battle-share-icon" type="button" data-action="copy-battle-link" data-url="' +
                shareUrl + '" aria-label="Copy battle link" title="Copy battle link"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M15 9V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h3"/></svg></button>' +
                '<button class="battle-share-icon" type="button" data-action="share" data-share-url="' +
                shareUrl + '" data-share-title="' + escapeHtml(battle.title || 'Track Battle') +
                '" data-share-text="' + escapeHtml(shareText) + '" data-share-image="' +
                escapeHtml(battle.track_a.cover || '') + '" aria-label="Share battle" title="Share battle"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg></button>' +
                '<a class="battle-share-icon" href="https://t.me/share/url?url=' + encodeURIComponent(battleShareUrl(battle.battle_id)) +
                '&text=' + encodeURIComponent(shareText) + '" target="_blank" rel="noopener noreferrer" aria-label="Share on Telegram" title="Telegram"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-7.2 18-3.7-7.1L3 10.2 21 3Z"/><path d="m10.1 13.9 5-5"/></svg></a>' +
                '<a class="battle-share-icon" href="https://wa.me/?text=' + encodeURIComponent(shareText + ' ' + battleShareUrl(battle.battle_id)) +
                '" target="_blank" rel="noopener noreferrer" aria-label="Share on WhatsApp" title="WhatsApp"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 11.7a8.2 8.2 0 0 1-12.1 7.2L3 20l1.2-4.9a8.2 8.2 0 1 1 16-3.4Z"/><path d="M8.2 7.8c.3-.6.7-.5 1-.5h.4c.2 0 .4.1.5.4l.8 1.8c.1.2.1.4 0 .6l-.6.8c-.2.2-.2.4 0 .6.4.7 1.2 1.5 2 1.9.3.2.5.2.7-.1l.8-.9c.2-.2.4-.2.6-.1l1.8.8c.3.1.4.3.4.5 0 .3-.2 1.2-.7 1.6-.5.5-1.2.7-2 .5-1-.2-2.2-.8-3.5-1.9-1.7-1.5-2.7-3.3-3-4.3-.3-.8 0-1.4.3-1.7Z"/></svg></a>' +
                '<a class="battle-share-icon" href="https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(facebookShareUrl(battleShareUrl(battle.battle_id))) +
                '&quote=' + encodeURIComponent(shareText) + '" target="_blank" rel="noopener noreferrer" aria-label="Share on Facebook" title="Facebook"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 21v-8h2.7l.4-3h-3.1V8.1c0-.9.3-1.5 1.6-1.5h1.7V3.9c-.3 0-1.3-.1-2.5-.1-2.5 0-4.2 1.5-4.2 4.3V10H7.3v3h2.8v8h3.4Z"/></svg></a>' +
                '<button class="battle-share-icon" type="button" data-action="instagram-battle-story" data-battle-id="' +
                id + '" aria-label="Create Instagram Story image" title="Create Instagram Story"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="18" cy="6" r="1" fill="currentColor" stroke="none"/></svg></button></div>';
        }
        return '<article class="battle-card" data-battle-id="' + id + '" data-battle-compact="' + (isCompact ? '1' : '0') +
            '"' + (isCompact ? ' data-battle-href="' + escapeHtml(battleSharePath(battle.battle_id)) +
                '" tabindex="0" role="link" aria-label="View Track Battle: ' +
                escapeHtml(battle.title || 'Track Battle of the Day') + '"' : '') + '>' + html + '</article>';
    }

    function renderBattleTrack(battle, choice, compact) {
        var track = choice === 'a' ? battle.track_a : battle.track_b;
        var label = choice === 'a' ? 'Track A' : 'Track B';
        var image = track.cover || rootUrl('assets/img/lugaradio_white.jpg');
        var catalogName = track.artist && track.title ? track.artist + ' - ' + track.title : track.title;
        var trackHref = trackPath(catalogName) + '&battle=' + encodeURIComponent(battle.battle_id) +
            '&choice=' + encodeURIComponent(choice);
        return '<div class="battle-track" data-battle-track="' + choice + '">' +
            '<a class="battle-track-link" data-page="track" href="' + escapeHtml(trackHref) + '" aria-label="Listen to ' +
            escapeHtml(battleTrackName(track)) + '">' +
            '<img class="battle-cover" src="' + escapeHtml(image) + '" alt="' + escapeHtml(battleTrackName(track)) +
            ' cover" loading="lazy" onerror="this.onerror=null;this.src=\'' + escapeHtml(rootUrl('assets/img/lugaradio_white.jpg')) + '\'">' +
            '<span class="battle-track-copy"><span class="battle-track-label">' + label + '</span><strong title="' +
            escapeHtml(battleTrackName(track)) + '">' + escapeHtml(track.title || 'Unknown track') + '</strong>' +
            '<span title="' + escapeHtml(track.artist || '') + '">' + escapeHtml(track.artist || 'Unknown artist') +
            '</span><small class="battle-leading" data-battle-leading="' + choice + '"></small></span></a>' +
            '<div class="battle-track-actions">' +
            '<button class="battle-vote" type="button" data-action="battle-vote" data-choice="' + choice +
            '" aria-label="Vote for ' + escapeHtml(battleTrackName(track)) + '">Vote</button>' +
            '<button class="battle-action-btn" type="button" data-action="propose-cover" data-track="' + escapeHtml(catalogName) + 
            '" aria-label="Propose cover for ' + escapeHtml(battleTrackName(track)) + '" title="Propose cover">🖼</button>' +
            '</div></div>';
    }

    function loadBattleArtwork(root, battle) {
        ['a', 'b'].forEach(function (choice) {
            var track = choice === 'a' ? battle.track_a : battle.track_b;
            var image = root.querySelector('[data-battle-track="' + choice + '"] .battle-cover, [data-battle-track="' + choice + '"] .battle-history-cover');
            var fallback = track.cover || 'assets/img/lugaradio_white.jpg';
            var fallbackSource = rootUrl(fallback);
            if (!image || fallback.replace(/^\/+/, '') !== 'assets/img/lugaradio_white.jpg') {
                return;
            }
            resolveTrackArtwork({
                name: (track.artist || '') + ' - ' + (track.title || ''),
                artist: track.artist || '',
                title: track.title || ''
            }, function (source) {
                var currentSource = image.getAttribute('src');
                if (document.documentElement.contains(image) &&
                        (currentSource === fallback || currentSource === fallbackSource)) {
                    setArtworkSource(image, source);
                }
            });
        });
    }

    function paintBattleResults(root, battle)
    {
        if (!root || !battle) {
            return;
        }
        root._battleData = battle;
        root.setAttribute('data-battle-id', battle.battle_id);
        var a = root.querySelector('[data-battle-percent="a"]');
        var b = root.querySelector('[data-battle-percent="b"]');
        var barA = root.querySelector('[data-battle-bar="a"]');
        var barB = root.querySelector('[data-battle-bar="b"]');
        var status = root.querySelector('[data-battle-status]');
        var feedback = root.querySelector('[data-battle-feedback]');
        var displayPercentA = battle.has_votes ? battle.track_a_percent : 50;
        var displayPercentB = battle.has_votes ? battle.track_b_percent : 50;
        if (a) {
            a.textContent = displayPercentA + '%';
        }
        if (b) {
            b.textContent = displayPercentB + '%';
        }
        if (barA) {
            barA.style.width = displayPercentA + '%';
        }
        if (barB) {
            barB.style.width = displayPercentB + '%';
        }
        var results = root.querySelector('[data-battle-results]');
        if (results) {
            results.classList.toggle('is-empty', !battle.has_votes);
        }
        if (status) {
            status.textContent = battle.status === 'active' ? 'LIVE' : (battle.status === 'completed' ? 'COMPLETED' : 'UPCOMING');
            status.className = 'battle-status' + (battle.status === 'active' ? ' is-live' : '');
        }
        ['a', 'b'].forEach(function (choice) {
            var track = root.querySelector('[data-battle-track="' + choice + '"]');
            var leader = root.querySelector('[data-battle-leading="' + choice + '"]');
            if (track) {
                track.classList.toggle('is-leading', battle.has_votes && battle.leader === choice);
                track.classList.toggle('is-selected', battle.user_voted && battle.voted_track === choice);
            }
            if (leader) {
                leader.textContent = battle.status === 'completed' && battle.has_votes && battle.leader === choice ?
                    'Winner' : (battle.has_votes && battle.leader === choice ? 'Leading' : '');
            }
            var button = root.querySelector('[data-battle-track="' + choice + '"] [data-action="battle-vote"]');
            if (button) {
                button.disabled = !battle.can_vote || !!root.getAttribute('data-battle-pending');
                button.textContent = battle.user_voted && battle.voted_track === choice ? 'Voted' : 'Vote';
                button.setAttribute('aria-pressed', battle.user_voted && battle.voted_track === choice ? 'true' : 'false');
            }
        });
        if (feedback && battle.user_voted && feedback.textContent === '') {
            feedback.textContent = 'Thanks for voting!';
        }
        var countdown = root.querySelector('[data-battle-countdown]');
        if (countdown) {
            var countdownTarget = battle.status === 'active' ? battle.ends_at :
                (battle.status === 'scheduled' ? battle.starts_at : 0);
            if (countdownTarget) {
                var remaining = Math.max(0, countdownTarget * 1000 - new Date().getTime());
                var hours = Math.floor(remaining / 3600000);
                var minutes = Math.floor((remaining % 3600000) / 60000);
                countdown.textContent = (battle.status === 'active' ? 'Ends in ' : 'Starts in ') +
                    (hours ? hours + 'h ' : '') + minutes + 'm';
            } else {
                countdown.textContent = '';
            }
        }
    }

    function stopBattlePolling() {
        clearInterval(battlePollTimer);
        battlePollTimer = null;
        if (battleRequest) {
            battleRequest.abort();
            battleRequest = null;
        }
        if (battleObserver) {
            battleObserver.disconnect();
            battleObserver = null;
        }
        battleRequestNumber++;
        battlePollingActive = false;
        battleRoot = null;
        battleCsrfToken = '';
    }

    function pollBattleResults()
    {
        if (!battleRoot || battleRequest || document.hidden) {
            return;
        }
        if (!document.documentElement.contains(battleRoot)) {
            stopBattlePolling();
            return;
        }
        var root = battleRoot;
        var battleId = root.getAttribute('data-current-battle-id') || '';
        var compact = root.id === 'home-track-battle';
        var generation = battleRequestNumber;
        var url = compact ? battleApiUrl('current') :
            battleApiUrl(battleId ? 'battle' : 'current', battleId ? 'id=' + encodeURIComponent(battleId) : '');
        var xhr = requestJson('GET', url, null, getToken(), function (status, data) {
            if (generation !== battleRequestNumber || root !== battleRoot) {
                return;
            }
            battleRequest = null;
            if (status !== 200 || !data || !data.ok) {
                if (status === 404 && data && data.error === 'battle_not_found') {
                    if (compact) {
                        root.hidden = true;
                    } else {
                        var unavailable = root.querySelector('[data-battle-feedback]');
                        if (unavailable) {
                            unavailable.textContent = 'This battle is no longer available.';
                        }
                    }
                    stopBattlePolling();
                }
                return;
            }
            battleCsrfToken = data.csrf_token || battleCsrfToken;
            if (!data.battle) {
                if (compact) {
                    root.hidden = true;
                    stopBattlePolling();
                } else {
                    loadBattleHistory(root, battleHistoryPage);
                }
                return;
            }
            if (compact && root.getAttribute('data-current-battle-id') !== data.battle.battle_id) {
                root.setAttribute('data-current-battle-id', data.battle.battle_id);
                root.innerHTML = battleCardMarkup(data.battle, true);
                root.hidden = false;
                loadBattleArtwork(root, data.battle);
            }
            paintBattleResults(root.querySelector('.battle-card'), data.battle);
            if (data.battle.status === 'completed') {
                clearInterval(battlePollTimer);
                battlePollTimer = null;
                battlePollingActive = false;
            }
        });
        battleRequest = xhr;
    }

    function startBattlePolling(root, battle)
    {
        var csrfToken = battleCsrfToken;
        stopBattlePolling();
        battleCsrfToken = csrfToken;
        if (!battle || (battle.status !== 'active' && battle.status !== 'scheduled')) {
            return;
        }
        battleRoot = root;
        battlePollingActive = true;
        root.setAttribute('data-current-battle-id', battle.battle_id);
        battlePollTimer = window.setInterval(pollBattleResults, 30000);
        if (window.MutationObserver) {
            battleObserver = new MutationObserver(function () {
                if (battleRoot && !document.documentElement.contains(battleRoot)) {
                    stopBattlePolling();
                }
            });
            battleObserver.observe(document.body, { childList: true, subtree: true });
        }
    }

    function loadHomeBattle()
    {
        var root = document.getElementById('home-track-battle');
        if (!root) {
            return;
        }
        requestJson('GET', battleApiUrl('current'), null, getToken(), function (status, data) {
            if (currentPage !== 'main' || !document.documentElement.contains(root)) {
                return;
            }
            if (status === 503 && data && !data.ok) {
                root.innerHTML = '<div class="battle-unavailable" role="status">Track Battle is temporarily unavailable.</div>';
                root.hidden = false;
                return;
            }
            if (status !== 200 || !data || !data.ok || !data.battle) {
                root.hidden = true;
                return;
            }
            battleCsrfToken = data.csrf_token || '';
            root.innerHTML = battleCardMarkup(data.battle, true);
            root.hidden = false;
            paintBattleResults(root.querySelector('.battle-card'), data.battle);
            loadBattleArtwork(root, data.battle);
            startBattlePolling(root, data.battle);
        });
    }

    function loadBattlePage()
    {
        var root = document.getElementById('route-content');
        if (!root) {
            return;
        }
        var params = new URLSearchParams(window.location.search);
        var id = params.get('id') || '';
        var action = id ? 'battle' : 'current';
        var query = id ? 'id=' + encodeURIComponent(id) : '';
        root.innerHTML = '<section class="content-card battle-page" aria-live="polite"><div class="loading-state"><span class="loading-spinner"></span><span>Loading Track Battle…</span></div></section>';
        requestJson('GET', battleApiUrl(action, query), null, getToken(), function (status, data) {
            if (currentPage !== 'battle' || !document.documentElement.contains(root)) {
                return;
            }
            battleCsrfToken = data && data.csrf_token ? data.csrf_token : '';
            if (status !== 200 || !data || !data.ok) {
                root.innerHTML = '<section class="content-card battle-page"><div class="notice notice-error">This Track Battle could not be loaded.</div></section>';
                return;
            }
            if (!data.battle) {
                root.innerHTML = '<section class="content-card battle-page"><div class="empty-state"><p>There is no active Track Battle right now.</p></div>' +
                    battleNominationMarkup() + battleHistoryMarkup() + '</section>';
                loadBattleHistory(root, 1);
                return;
            }
            root.innerHTML = '<section class="content-card battle-page">' + battleCardMarkup(data.battle, false) +
                '<section class="battle-yesterday" data-battle-yesterday hidden></section>' +
                battleNominationMarkup() + battleHistoryMarkup() + '</section>';
            var card = root.querySelector('.battle-card');
            paintBattleResults(card, data.battle);
            loadBattleArtwork(card, data.battle);
            renderYesterdayWinner(root, data.yesterday);
            loadBattleHistory(root, 1);
            startBattlePolling(root, data.battle);
        });
    }

    function battleHistoryMarkup()
    {
        return '<section class="battle-history-section"><div class="section-heading"><div><p class="eyebrow">THE ARCHIVE</p><h2>Previous Battles</h2></div></div>' +
            '<div class="battle-history-list" data-battle-history></div><div class="battle-history-pagination" data-battle-pagination></div></section>';
    }

    function battleNominationMarkup()
    {
        return '<section class="content-card battle-nomination" id="battle-nomination">' +
            '<div class="section-heading"><div><p class="eyebrow">NOMINATE A TRACK</p><h2>What track should compete in the next battle?</h2></div></div>' +
            '<form data-nomination-form autocomplete="off">' +
            '<div class="battle-nomination-search-heading"><label for="battle-nomination-search">Search any part of a track or artist</label>' +
            '<button type="button" class="battle-nomination-browse" data-action="nomination-discover">Browse tracks</button></div>' +
            '<div class="battle-nomination-search-wrap"><input id="battle-nomination-search" name="query" type="search" minlength="1" maxlength="120" placeholder="Type a word, artist, or track title" aria-autocomplete="list" aria-controls="battle-nomination-results" aria-expanded="false">' +
            '<div class="battle-nomination-results" id="battle-nomination-results" role="listbox" hidden></div>' +
            '<p class="battle-nomination-search-status" data-nomination-search-status role="status" aria-live="polite"></p></div>' +
            '<div class="battle-nomination-selected" data-nomination-selected hidden></div>' +
            '<button class="primary-button" type="submit" data-action="nomination-submit" data-nomination-submit disabled>Nominate This Track</button>' +
            '<p class="form-status" data-nomination-status role="status" aria-live="polite"></p></form></section>' +
            '<section class="podcast-inline-player content-card battle-nomination-player" id="podcast-inline-player" hidden></section>';
    }

    function nominationHighlight(value, query)
    {
        var terms = String(query || '').trim().split(/\s+/).filter(function (term) { return term.length > 1; });
        if (!terms.length) {
            return escapeHtml(value);
        }
        var pattern = terms.map(function (term) {
            return term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }).join('|');
        var pieces = String(value || '').split(new RegExp('(' + pattern + ')', 'ig'));
        var html = '';
        for (var i = 0; i < pieces.length; i++) {
            html += i % 2 ? '<mark>' + escapeHtml(pieces[i]) + '</mark>' : escapeHtml(pieces[i]);
        }
        return html;
    }

    function searchNominationTracks(input, excludeCurrentSuggestions)
    {
        var query = input.value.replace(/\s+/g, ' ').trim();
        var form = input.form;
        hideNominationPreview(form);
        var list = form.querySelector('#battle-nomination-results');
        var status = form.querySelector('[data-nomination-search-status]');
        var sequence = ++nominationSearchNumber;
        var excludedIds = [];
        if (excludeCurrentSuggestions && form._nominationResults) {
            form._nominationBrowsedIds = form._nominationBrowsedIds || [];
            excludedIds = form._nominationBrowsedIds.slice(0);
            for (var existingId in form._nominationResults) {
                if (Object.prototype.hasOwnProperty.call(form._nominationResults, existingId) &&
                        excludedIds.indexOf(existingId) === -1) {
                    excludedIds.push(existingId);
                }
            }
        } else if (!query) {
            form._nominationBrowsedIds = [];
        }
        if (form._nominationRequest) {
            form._nominationRequest.abort();
            form._nominationRequest = null;
        }
        form._nominationResults = {};
        form._nominationSelected = null;
        form.querySelector('[data-nomination-selected]').hidden = true;
        form.querySelector('[data-nomination-submit]').disabled = true;
        list.innerHTML = '';
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        status.textContent = query ? 'Searching the full track catalogue…' : 'Finding tracks to explore…';
        var url = rootUrl('track_nominations_api.php?action=search&q=' + encodeURIComponent(query));
        if (excludedIds.length) {
            url += '&exclude=' + encodeURIComponent(excludedIds.join(','));
        }
        form._nominationRequest = requestJson('GET', url, null, '', function (code, data) {
            if (sequence !== nominationSearchNumber || !document.documentElement.contains(form)) {
                return;
            }
            form._nominationRequest = null;
            if (code < 200 || code >= 300 || !data || !data.ok) {
                status.textContent = data && data.error === 'rate_limited' ?
                    'Please wait a little before searching again.' :
                    'Track search is temporarily unavailable.';
                return;
            }
            nominationCsrfToken = data.csrf_token || nominationCsrfToken;
            var results = (data.results || []).slice(0, 4);
            if (!results.length) {
                status.textContent = 'No matching tracks found.';
                return;
            }
            status.textContent = '';
            for (var i = 0; i < results.length; i++) {
                var track = results[i];
                track.source = track.preview_name || '';
                form._nominationResults[track.id] = track;
                if (!query && form._nominationBrowsedIds.indexOf(track.id) === -1) {
                    form._nominationBrowsedIds.push(track.id);
                }
                var row = document.createElement('div');
                row.className = 'battle-nomination-result-row';
                row.setAttribute('role', 'presentation');
                var selectButton = document.createElement('button');
                selectButton.type = 'button';
                selectButton.className = 'battle-nomination-result';
                selectButton.setAttribute('role', 'option');
                selectButton.setAttribute('data-action', 'nomination-select');
                selectButton.setAttribute('data-track-id', track.id);
                selectButton.innerHTML = '<img data-nomination-cover src="' + escapeHtml(track.cover || rootUrl('assets/img/lugaradio_white.jpg')) +
                    '" alt="" loading="lazy" referrerpolicy="no-referrer"><span><strong>' + nominationHighlight(track.title, query) +
                    '</strong><small>' + nominationHighlight(track.artist, query) +
                    (track.genre ? ' · ' + escapeHtml(track.genre) : '') + '</small></span>';
                row.appendChild(selectButton);
                var previewButton = document.createElement('button');
                previewButton.type = 'button';
                previewButton.className = 'battle-nomination-preview';
                previewButton.setAttribute('data-action', 'play-podcast');
                previewButton.setAttribute('data-nomination-preview', 'true');
                previewButton.setAttribute('data-url', track.preview_url || '');
                previewButton.setAttribute('data-title', track.artist + ' - ' + track.title);
                previewButton.setAttribute('data-artist', track.artist);
                previewButton.setAttribute('data-track', track.source || (track.artist + ' - ' + track.title + '.mp3'));
                previewButton.setAttribute('data-cover', track.cover || rootUrl('assets/img/lugaradio_white.jpg'));
                previewButton.setAttribute('data-waveform', track.waveform || '');
                previewButton.setAttribute('aria-label', 'Preview ' + track.title + ' by ' + track.artist);
                previewButton.title = 'Preview track';
                previewButton.textContent = '▶';
                row.appendChild(previewButton);
                list.appendChild(row);
                if (i < 4) {
                    findNominationArtwork(track, row, form);
                }
            }
            if (!query) {
                status.textContent = 'A few tracks to explore — type any word to search the full catalogue.';
                form.querySelector('[data-action="nomination-discover"]').textContent = 'More tracks';
            } else {
                form.querySelector('[data-action="nomination-discover"]').textContent = 'Browse tracks';
            }
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        });
    }

    function hideNominationPreview(form)
    {
        if (!form || !form._nominationPreviewUrl) {
            return;
        }
        var audio = document.getElementById('radio-audio');
        var previewUrl = new URL(form._nominationPreviewUrl, window.location.href).href;
        if (audio && activePodcast && activePodcast.url &&
                new URL(activePodcast.url, window.location.href).href === previewUrl &&
                audio.currentSrc === previewUrl) {
            audio.pause();
        }
        var player = document.getElementById('podcast-inline-player');
        if (player) {
            player.hidden = true;
        }
        form._nominationPreviewUrl = '';
    }

    function findNominationArtwork(track, row, form)
    {
        if (Object.prototype.hasOwnProperty.call(nominationArtworkCache, track.id)) {
            applyNominationArtwork(track, row, form, nominationArtworkCache[track.id]);
            return;
        }
        findItunesArtwork(track, function (artwork) {
            if (!/^https:\/\/[^/]+\.mzstatic\.com\//i.test(artwork || '')) {
                artwork = '';
            }
            nominationArtworkCache[track.id] = artwork || '';
            applyNominationArtwork(track, row, form, nominationArtworkCache[track.id]);
        });
    }

    function nominationTextMatch(left, right)
    {
        function normalize(value)
        {
            value = String(value || '').toLowerCase();
            if (value.normalize) {
                value = value.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            }
            return value.replace(/[^a-z0-9]+/g, ' ').replace(/\s+/g, ' ').trim();
        }
        var first = normalize(left);
        var second = normalize(right);
        if (!first || !second) {
            return 0;
        }
        if (first === second) {
            return 4;
        }
        if (first.indexOf(second) !== -1 || second.indexOf(first) !== -1) {
            return 3;
        }
        var expectedWords = second.split(' ');
        var actualWords = first.split(' ');
        var matches = 0;
        for (var i = 0; i < expectedWords.length; i++) {
            if (expectedWords[i].length < 2) {
                continue;
            }
            for (var j = 0; j < actualWords.length; j++) {
                if (actualWords[j].indexOf(expectedWords[i]) === 0 ||
                        expectedWords[i].indexOf(actualWords[j]) === 0) {
                    matches++;
                    break;
                }
            }
        }
        return expectedWords.length ? matches / expectedWords.length * 2 : 0;
    }

    function applyNominationArtwork(track, row, form, artwork)
    {
        if (!artwork || !/^https:\/\/[^/]+\.mzstatic\.com\//i.test(artwork)) {
            return;
        }
        track.cover = artwork;
        if (form._nominationResults && form._nominationResults[track.id]) {
            form._nominationResults[track.id].cover = artwork;
        }
        if (!document.documentElement.contains(row)) {
            var currentOption = form.querySelector('[data-action="nomination-select"][data-track-id="' + track.id + '"]');
            row = currentOption ? currentOption.parentNode : row;
        }
        var cover = row.querySelector('[data-nomination-cover]');
        if (cover) {
            cover.src = artwork;
        }
        var previewButton = row.querySelector('.battle-nomination-preview');
        if (previewButton) {
            previewButton.setAttribute('data-cover', artwork);
        }
        if (activePodcast && activePodcast.track === track.source) {
            activePodcast.cover = artwork;
            var playerCover = document.querySelector('#podcast-inline-player .podcast-player-cover');
            if (playerCover) {
                playerCover.src = artwork;
            }
        }
        if (form._nominationSelected && form._nominationSelected.id === track.id) {
            var selectedCover = form.querySelector('[data-nomination-selected] img');
            if (selectedCover) {
                selectedCover.src = artwork;
            }
            var selectedPreview = form.querySelector('[data-nomination-selected] .battle-nomination-preview');
            if (selectedPreview) {
                selectedPreview.setAttribute('data-cover', artwork);
            }
        }
    }

    function selectNominationTrack(button)
    {
        var form = button.closest('[data-nomination-form]');
        var track = form && form._nominationResults ? form._nominationResults[button.getAttribute('data-track-id')] : null;
        if (!form || !track) {
            return;
        }
        form._nominationSelected = track;
        form.querySelector('#battle-nomination-results').hidden = true;
        form.querySelector('#battle-nomination-search').setAttribute('aria-expanded', 'false');
        var selected = form.querySelector('[data-nomination-selected]');
        selected.innerHTML = '<img src="' + escapeHtml(track.cover || rootUrl('assets/img/lugaradio_white.jpg')) +
            '" alt=""><span><strong>' + escapeHtml(track.title) + '</strong><small>' +
            escapeHtml(track.artist) + '</small></span><div class="battle-nomination-selected-actions"><button type="button" class="battle-nomination-preview" data-action="play-podcast" data-url="' +
            escapeHtml(track.preview_url || '') + '" data-title="' + escapeHtml(track.artist + ' - ' + track.title) +
            '" data-artist="' + escapeHtml(track.artist) + '" data-track="' +
            escapeHtml(track.source || (track.artist + ' - ' + track.title + '.mp3')) + '" data-nomination-preview="true" data-cover="' +
            escapeHtml(track.cover || rootUrl('assets/img/lugaradio_white.jpg')) + '" data-waveform="' +
            escapeHtml(track.waveform || '') + '" aria-label="Preview ' + escapeHtml(track.title) +
            ' by ' + escapeHtml(track.artist) + '" title="Preview track">▶</button>' +
            '<button type="button" class="battle-nomination-change" data-action="nomination-change" aria-label="Choose another track" title="Choose another track">' +
            '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path><path d="M8.5 11h5"></path></svg></button></div>';
        selected.hidden = false;
        form.querySelector('[data-nomination-submit]').disabled = !nominationCsrfToken;
        form.querySelector('[data-nomination-status]').textContent = nominationCsrfToken ? '' :
            'Please search for the track again before submitting.';
        if (nominationCsrfToken) {
            form.querySelector('[data-nomination-submit]').focus();
        }
    }

    function submitTrackNomination(form)
    {
        var track = form._nominationSelected;
        var button = form.querySelector('[data-nomination-submit]');
        var status = form.querySelector('[data-nomination-status]');
        if (form._nominationSubmitting) {
            return;
        }
        if (!track) {
            status.textContent = 'Select a track before submitting your nomination.';
            return;
        }
        if (!nominationCsrfToken) {
            status.textContent = 'Search for the track again to refresh the security token, then try again.';
            return;
        }
        if (button.disabled) {
            return;
        }
        form._nominationSubmitting = true;
        button.disabled = true;
        status.textContent = 'Submitting…';
        requestJson('POST', rootUrl('track_nominations_api.php?action=nominate'), JSON.stringify({
            track_id: track.id,
            csrf_token: nominationCsrfToken
        }), '', function (code, data) {
            if (code === 200 && data && data.ok) {
                status.textContent = 'Thanks! Your track has been nominated.';
                form._nominationSelected = null;
                form.querySelector('[data-nomination-selected]').hidden = true;
                form.querySelector('#battle-nomination-search').value = '';
                form.querySelector('#battle-nomination-search').focus();
                form._nominationSubmitting = false;
                return;
            }
            form._nominationSubmitting = false;
            button.disabled = false;
            if (code === 409 || (data && data.error === 'duplicate_nomination')) {
                status.textContent = 'You have already nominated this track recently. Please try again in 7 days.';
            } else if (code === 429 || (data && data.error === 'rate_limited')) {
                status.textContent = 'You have reached the nomination limit. Please try again later.';
            } else if (data && data.error === 'track_not_found') {
                status.textContent = 'This track is no longer in the catalogue. Please search again.';
            } else if (code === 403 || (data && data.error === 'csrf_invalid')) {
                nominationCsrfToken = '';
                status.textContent = 'The security check expired. Search for the track again, select it, and retry.';
            } else if (code === 503 || (data && (data.error === 'storage_unavailable' ||
                    data.error === 'storage_corrupt' || data.error === 'catalog_unavailable'))) {
                status.textContent = 'Track nominations are temporarily unavailable. Please try again later.';
            } else if (code === 0) {
                status.textContent = 'Could not reach the server. Check your connection and try again.';
            } else {
                status.textContent = 'The nomination could not be submitted (' + (code || 'no response') +
                    '). Please try again.';
            }
        });
    }

    function renderYesterdayWinner(root, battle)
    {
        var target = root.querySelector('[data-battle-yesterday]');
        if (!target || !battle) {
            return;
        }
        var winner = battle.leader === 'draw' ? 'Draw' :
            (battle.leader === 'a' ? battleTrackName(battle.track_a) : battleTrackName(battle.track_b));
        target.innerHTML = '<p class="eyebrow">YESTERDAY\'S WINNER</p><h3>' + escapeHtml(winner) +
            '</h3><span>' + escapeHtml(battle.date || '') + '</span>';
        target.hidden = false;
    }

    function loadBattleHistory(root, page)
    {
        var list = root.querySelector('[data-battle-history]');
        if (!list) {
            return;
        }
        battleHistoryPage = page;
        requestJson('GET', battleApiUrl('history', 'page=' + page), null, getToken(), function (status, data) {
            if (status !== 200 || !data || !data.ok || !document.documentElement.contains(list)) {
                return;
            }
            var history = data.history || {};
            var items = history.items || [];
            var html = '';
            for (var i = 0; i < items.length; i++) {
                var battle = items[i];
                var winner = battle.leader === 'draw' ? 'Draw' :
                    (battle.leader === 'a' ? battleTrackName(battle.track_a) : battleTrackName(battle.track_b));
                html += '<article class="battle-history-item" data-battle-id="' + escapeHtml(battle.battle_id) + '"><span class="battle-history-date">' + escapeHtml(battle.date) +
                    '</span><div class="battle-history-tracks"><div class="battle-history-track" data-battle-track="a"><img class="battle-history-cover" src="' +
                    escapeHtml(battle.track_a.cover || rootUrl('assets/img/lugaradio_white.jpg')) + '" alt="" loading="lazy"><strong>' +
                    escapeHtml(battleTrackName(battle.track_a)) + '</strong></div><div class="battle-history-track" data-battle-track="b"><img class="battle-history-cover" src="' +
                    escapeHtml(battle.track_b.cover || rootUrl('assets/img/lugaradio_white.jpg')) + '" alt="" loading="lazy"><strong>' +
                    escapeHtml(battleTrackName(battle.track_b)) + '</strong></div></div><span>Winner: ' + escapeHtml(winner) +
                    ' · ' + battle.track_a_percent + '% / ' + battle.track_b_percent + '%</span><a data-page="battle" href="' +
                    escapeHtml(battleSharePath(battle.battle_id)) + '">View battle</a><button type="button" data-action="share" data-share-url="' +
                    escapeHtml(battleShareUrl(battle.battle_id)) + '" data-share-title="' +
                    escapeHtml(battleTrackName(battle.track_a) + ' vs ' + battleTrackName(battle.track_b)) +
                    '" data-share-text="Two tracks. One winner. Which one gets your vote? Join today\'s Track Battle on LUGA RADIO!" data-share-image="' +
                    escapeHtml(battle.track_a.cover || '') + '">Share</button></article>';
            }
            list.innerHTML = html || '<p class="empty-state">No completed battles yet.</p>';
            for (var artworkIndex = 0; artworkIndex < items.length; artworkIndex++) {
                var historyItem = list.querySelector('.battle-history-item[data-battle-id="' + items[artworkIndex].battle_id + '"]');
                if (historyItem) {
                    loadBattleArtwork(historyItem, items[artworkIndex]);
                }
            }
            var pagination = root.querySelector('[data-battle-pagination]');
            if (pagination) {
                pagination.innerHTML = (page > 1 ? '<button type="button" data-action="battle-history-page" data-page-number="' + (page - 1) + '">← Newer</button>' : '') +
                    (history.has_more ? '<button type="button" data-action="battle-history-page" data-page-number="' + (page + 1) + '">Older →</button>' : '');
            }
        });
    }

    function voteBattle(button)
    {
        var root = button.closest ? button.closest('.battle-card') : null;
        if (!root || root.getAttribute('data-battle-pending') === '1' || !battleCsrfToken) {
            return;
        }
        var id = root.getAttribute('data-battle-id');
        var choice = button.getAttribute('data-choice');
        if (!id || (choice !== 'a' && choice !== 'b')) {
            return;
        }
        root.setAttribute('data-battle-pending', '1');
        var buttons = root.querySelectorAll('[data-action="battle-vote"]');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].disabled = true;
        }
        var feedback = root.querySelector('[data-battle-feedback]');
        if (feedback) {
            feedback.textContent = 'Submitting your vote…';
        }
        requestJson('POST', battleApiUrl('vote'), JSON.stringify({
            battle_id: id,
            choice: choice,
            csrf_token: battleCsrfToken
        }), getToken(), function (status, data) {
            root.removeAttribute('data-battle-pending');
            if (status >= 200 && status < 300 && data && data.ok && data.battle) {
                paintBattleResults(root, data.battle);
                if (feedback) {
                    feedback.textContent = 'Thanks for voting!';
                }
                return;
            }
            paintBattleResults(root, root._battleData);
            if (feedback) {
                feedback.textContent = status === 409 && data && data.error === 'already_voted' ?
                    'You have already voted in this battle.' : 'Your vote could not be submitted. Please try again.';
            }
        });
    }

    function configureHomeChat() {
        var form = document.getElementById('chat-form');
        var signIn = document.getElementById('home-chat-signin');
        var user = document.getElementById('home-chat-user');
        if (!form || !signIn) {
            return;
        }
        var username = getUserName();
        var isSignedIn = !!getToken() && !!username;
        form.hidden = !isSignedIn;
        signIn.hidden = isSignedIn;
        if (user) {
            user.textContent = username;
        }
        fillChatMediaBars(form);
    }

    function loadLiveHistory() {
        var thisRequest = ++liveMetadataRequestNumber;
        getText(legacyUrl('mp3/main/base_sh1.php?val=900'), function (error, markup) {
            if (thisRequest !== liveMetadataRequestNumber) {
                return;
            }
            if (error) {
                var historyList = document.getElementById('track-history-list');
                if (historyList) {
                    historyList.removeAttribute('data-history-signature');
                    historyList.innerHTML = '<div class="notice">Live track history is temporarily unavailable.</div>';
                    setLiveStatus('Live metadata is temporarily unavailable.');
                }
                return;
            }
            var parsed = new DOMParser().parseFromString(markup, 'text/html');
            var liveRow = parsed.querySelector('.header_air_main2');
            var liveName = liveRow ? readTrackName(liveRow) : '';
            var rows = parsed.querySelectorAll('.header_air1, .header_air2, .header_air3, .header_air1_setka, .header_air2_setka');
            var tracks = [];
            var seen = {};

            for (var i = 0; i < rows.length; i++) {
                var name = readTrackName(rows[i]);
                var time = readText(rows[i], '.header_efir_time');
                var parsedTrack = parseTrackName(name);
                var key = (name + '|' + time).toLowerCase();
                if (!name) {
                    continue;
                }
                if (!seen[key]) {
                    tracks.push({
                        artist: parsedTrack.artist,
                        title: parsedTrack.title,
                        name: parsedTrack.name,
                        catalogName: parsedTrack.catalogName,
                        style: readTrackStyle(rows[i]),
                        time: time
                    });
                    seen[key] = true;
                }
            }

            currentTrack = liveName ? parseTrackName(liveName) : null;
            if (currentTrack) {
                currentTrack.style = readTrackStyle(liveRow);
            }

            if (currentTrack) {
                if (!window.LRadioPlayer || window.LRadioPlayer.isRadioSource()) {
                    var liveTrackName = String(currentTrack.catalogName || currentTrack.name).toLowerCase();
                    var trackChanged = liveTrackName !== lastLiveTrackName;
                    if (trackChanged) {
                        if (window.LRadioPlayer && window.LRadioPlayer.setTrackTitle) {
                            window.LRadioPlayer.setTrackTitle((currentTrack.artist || 'Live from Cyprus · Dance Radio Station') +
                                ' — ' + (currentTrack.title || currentTrack.name || 'LUGA RADIO'));
                        }
                        lastLiveTrackName = liveTrackName;
                    }
                    var liveTitle = document.getElementById('live-track-title');
                    var renderedTrackKey = liveTitle ? liveTitle.getAttribute('data-track-key') : '';
                    if (currentPage === 'main' && liveTitle &&
                            renderedTrackKey !== liveTrackName) {
                        updateNowPlaying(currentTrack);
                        setLiveStatus('Live metadata updated just now.');
                    }
                }
            } else {
                lastLiveTrackName = '';
                if (window.LRadioPlayer && window.LRadioPlayer.isRadioSource() &&
                        window.LRadioPlayer.setTrackTitle) {
                    window.LRadioPlayer.setTrackTitle('');
                }
                setLiveStatus('Live radio is on air.');
            }

            var historyList = document.getElementById('track-history-list');
            if (historyList) {
                renderHistory(tracks.slice(0, 5), historyList);
            }
        }, true);
    }

    function readText(parent, selector) {
        var element = parent.querySelector(selector);
        return element ? element.textContent.replace(/\s+/g, ' ').trim() : '';
    }

    function readTrackName(row) {
        var artist = readText(row, '.header_efir_track');
        var title = readText(row, '.header_efir_name_m');
        if (!title) {
            return artist;
        }
        return artist ? artist + ' - ' + title : title;
    }

    // The legacy stream block resolves the genre (folder) of every row and prints it
    // as <div class="trance">trance</div> inside .header_img_house.
    function readTrackStyle(row) {
        var holder = row.querySelector('.header_img_house');
        if (!holder) {
            return '';
        }
        var children = holder.querySelectorAll('div');
        for (var i = 0; i < children.length; i++) {
            var cls = String(children[i].className || '').trim().toLowerCase();
            if (cls === 'trance' || cls === 'house' || cls === 'chill' || cls === 're') {
                return cls;
            }
        }
        return '';
    }

    function parseTrackName(value) {
        var catalogName = String(value || '').trim();
        var name = catalogName.replace(/\.mp3$/i, '');
        var split = name.indexOf(' - ');
        return {
            name: name,
            catalogName: catalogName,
            artist: split > -1 ? name.slice(0, split).trim() : '',
            title: split > -1 ? name.slice(split + 3).trim() : name
        };
    }

    function updateNowPlaying(track) {
        var title = document.getElementById('live-track-title');
        var artist = document.getElementById('live-track-artist');
        var trackTitle = track.title || track.name || 'LUGA RADIO';
        var trackArtist = track.artist || 'Live from Cyprus · Dance Radio Station';
        var trackKey = String(track.catalogName || track.name || trackTitle).toLowerCase();
        var category = document.getElementById('live-track-category');
        var newBadge = document.getElementById('live-track-new');
        if (title) {
            title.setAttribute('data-track-key', trackKey);
            title.textContent = trackTitle;
        }
        if (artist) {
            artist.textContent = trackArtist;
        }
        if (window.LRadioPlayer && window.LRadioPlayer.setTrackTitle) {
            window.LRadioPlayer.setTrackTitle(trackArtist + ' — ' + trackTitle);
        }
        if (category) {
            category.hidden = true;
            category.textContent = '';
            category.className = 'style-badge';
        }
        if (newBadge) {
            newBadge.hidden = true;
        }
        getTrackInfo(track.catalogName || track.name || trackTitle, function (info) {
            var streamGenre = track.style ? String(track.style).trim().toLowerCase() : '';
            var streamStyle = streamGenre ? styleLabelForGenre(streamGenre) : '';
            var categoryLabel = info ? info.category : (streamGenre ? categoryLabelForGenre(streamGenre) : '');
            var styleText = streamStyle || (info ? info.style : '') || categoryLabel;
            track.category = categoryLabel;
            track.style = streamStyle || (info ? info.style : '');
            track.added = info ? info.added : 0;
            if (!document.documentElement.contains(category) || !title || title.getAttribute('data-track-key') !== trackKey) {
                return;
            }
            if (categoryLabel || styleText) {
                category.className = 'style-badge style-' + String(styleText || categoryLabel).toLowerCase().replace(/[^a-z0-9]/g, '');
                category.textContent = String(styleText || categoryLabel).toUpperCase();
                category.hidden = false;
            }
            if (newBadge && document.documentElement.contains(newBadge)) {
                newBadge.hidden = !isNewTop40Track(track.added, Math.floor(Date.now() / 1000));
            }
        });
        loadTrackArtwork(track);
    }

    function styleLabelForGenre(genre) {
        var key = String(genre || '').trim().toLowerCase();
        if (!key) {
            return '';
        }
        if (key === 'house') {
            return 'House';
        }
        if (key === 'trance') {
            return 'Trance';
        }
        if (key === 're') {
            return 'RE';
        }
        if (key === 'chill') {
            return 'Chill';
        }
        return key.charAt(0).toUpperCase() + key.slice(1);
    }

    function categoryLabelForGenre(genre) {
        var key = String(genre || '').trim().toLowerCase();
        if (key === 'house') {
            return 'HOUSE';
        }
        if (key === 'trance') {
            return 'TRANCE';
        }
        if (key === 're') {
            return 'RE';
        }
        if (key === 'chill') {
            return 'CHILL';
        }
        return key ? key.toUpperCase() : '';
    }

    // Loads the catalogue once and returns track metadata (category, style, added timestamp)
    // for a stream track name, so the main page can show style and NEW badges like Top 40.
    function getTrackInfo(trackName, callback) {
        if (trackInfoMap) {
            callback(trackInfoForName(trackName));
            return;
        }
        trackInfoCallbacks.push({ name: trackName, callback: callback });
        if (trackInfoLoading) {
            return;
        }
        trackInfoLoading = true;
        var pending = 2;
        var failed = false;
        var baseText = '';
        var mixText = '';
        function complete(error, text, isMix) {
            if (!error) {
                if (isMix) {
                    mixText = text;
                } else {
                    baseText = text;
                }
            } else {
                failed = true;
            }
            pending--;
            if (pending) {
                return;
            }
            var tracks = {};
            if (!failed) {
                var mixRows = parseRows(mixText, 1);
                for (var mixIndex = 0; mixIndex < mixRows.length; mixIndex++) {
                    var mixName = mixRows[mixIndex][0].trim().toLowerCase();
                    if (!mixName) {
                        continue;
                    }
                    var mixInfo = {
                        category: 'MIXSHOW',
                        style: 'Mixshow',
                        added: parseInt(mixRows[mixIndex][2], 10) || 0
                    };
                    tracks[mixName] = mixInfo;
                    tracks[mixName.replace(/\.mp3$/i, '')] = mixInfo;
                }
                var baseRows = parseRows(baseText, 4);
                for (var baseIndex = 0; baseIndex < baseRows.length; baseIndex++) {
                    var baseName = baseRows[baseIndex][0].trim().toLowerCase();
                    if (!baseName) {
                        continue;
                    }
                    var genre = baseRows[baseIndex][3].trim().toLowerCase();
                    var label = categoryLabelForGenre(genre);
                    var info = {
                        category: label,
                        style: styleLabelForGenre(genre),
                        added: parseInt(baseRows[baseIndex][2], 10) || 0
                    };
                    if (!tracks[baseName] && !tracks[baseName.replace(/\.mp3$/i, '')]) {
                        tracks[baseName] = info;
                        tracks[baseName.replace(/\.mp3$/i, '')] = info;
                    }
                }
            }
            trackInfoMap = failed ? null : tracks;
            trackInfoLoading = false;
            var callbacks = trackInfoCallbacks;
            trackInfoCallbacks = [];
            for (var callbackIndex = 0; callbackIndex < callbacks.length; callbackIndex++) {
                var request = callbacks[callbackIndex];
                request.callback(trackInfoForName(request.name));
            }
        }
        getText(legacyUrl('data/base.txt'), function (error, text) {
            complete(error, text || '', false);
        });
        getText(legacyUrl('data/main.txt'), function (error, text) {
            complete(error, text || '', true);
        });
    }

    function trackInfoForName(trackName) {
        if (!trackInfoMap) {
            return null;
        }
        var key = String(trackName || '').trim().toLowerCase();
        var withoutExtension = key.replace(/\.mp3$/i, '');
        return trackInfoMap[key] || trackInfoMap[withoutExtension] || null;
    }

    function getTrackCategory(trackName, callback) {
        getTrackInfo(trackName, function (info) {
            callback(info ? info.category : '');
        });
    }

    function categoryForTrackName(trackName) {
        var info = trackInfoForName(trackName);
        return info ? info.category : '';
    }

    function normalizeShowTitle(value) {
        return String(value || '')
            .replace(/\([^)]*\)|\[[^\]]*\]/g, ' ')
            .replace(/\s+#?\d{2,5}\s*$/, ' ')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase();
    }

    function findShowArtwork(track, callback) {
        fetchSchedule(function (error, shows) {
            if (error) {
                callback(null);
                return;
            }

            var title = normalizeShowTitle(track.title);
            if (!title) {
                callback(null);
                return;
            }

            var matched = null;
            for (var i = 0; i < shows.length; i++) {
                if (normalizeShowTitle(shows[i].title) === title) {
                    matched = shows[i];
                    break;
                }
            }
            if (!matched) {
                for (var j = 0; j < shows.length; j++) {
                    var showTitle = normalizeShowTitle(shows[j].title);
                    if (showTitle && (title.indexOf(showTitle) !== -1 || showTitle.indexOf(title) !== -1)) {
                        matched = shows[j];
                        break;
                    }
                }
            }

            callback(matched ? showLogoUrl(matched.author) : null);
        });
    }

    function findItunesArtwork(track, callback) {
        var term = [track.artist, track.title].filter(function (part) {
            return !!part;
        }).join(' - ');
        if (!term) {
            callback(null);
            return;
        }

        request('GET', 'https://itunes.apple.com/search?term=' + encodeURIComponent(term) + '&media=music&limit=1', null, { Accept: 'application/json' }, function (status, text) {
            if (status < 200 || status >= 300) {
                callback(null);
                return;
            }
            var response;
            try {
                response = JSON.parse(text);
            } catch (error) {
                callback(null);
                return;
            }
            var result = response && response.results && response.results.length ? response.results[0] : null;
            var imageUrl = result && result.artworkUrl100 ? result.artworkUrl100.replace(/\/[0-9]+x[0-9]+bb\./, '/600x600bb.') : null;
            callback(imageUrl);
        });
    }

    function loadTrackArtwork(track) {
        var image = document.getElementById('live-artwork');
        if (!image || !track) {
            return;
        }
        var trackKey = String(track.catalogName || track.name || track.title).toLowerCase();
        if (image.getAttribute('data-track-key') === trackKey) {
            return;
        }

        image.setAttribute('data-track-key', trackKey);
        var currentRequest = ++artworkRequestNumber;
        resolveTrackArtwork(track, function (source) {
            if (currentRequest === artworkRequestNumber && document.documentElement.contains(image)) {
                setArtworkSource(image, source);
            }
        });
    }

    function resolveTrackArtwork(track, callback) {
        var trackKey = String(track.catalogName || track.name || track.title).toLowerCase();
        if (Object.prototype.hasOwnProperty.call(artworkCache, trackKey)) {
            callback(artworkCache[trackKey]);
            return;
        }
        if (pendingArtwork[trackKey]) {
            pendingArtwork[trackKey].push(callback);
            return;
        }
        pendingArtwork[trackKey] = [callback];
        function finish(source) {
            artworkCache[trackKey] = source || rootUrl('assets/img/lugaradio_white.jpg');
            var callbacks = pendingArtwork[trackKey] || [];
            delete pendingArtwork[trackKey];
            for (var callbackIndex = 0; callbackIndex < callbacks.length; callbackIndex++) {
                callbacks[callbackIndex](artworkCache[trackKey]);
            }
        }
        loadLocalCovers(function (localCovers) {
            var localCover = localCovers[localCoverKey(track)];
            if (localCover) {
                finish(legacyUrl(localCover));
                return;
            }
            findShowArtwork(track, function (showUrl) {
                if (showUrl) {
                    finish(showUrl);
                    return;
                }
                findItunesArtwork(track, function (itunesUrl) {
                    finish(itunesUrl);
                });
            });
        });
    }

    var localCoversCache = null;
    var localCoversWaiting = null;

    function localCoverKey(track) {
        var name = track.catalogName || track.name || (track.artist ? track.artist + ' - ' + track.title : track.title) || '';
        return String(name).replace(/\.mp3$/i, '').replace(/\s+/g, ' ').trim().toLowerCase();
    }

    function loadLocalCovers(callback) {
        if (localCoversCache) {
            callback(localCoversCache);
            return;
        }
        if (localCoversWaiting) {
            localCoversWaiting.push(callback);
            return;
        }
        localCoversWaiting = [callback];
        request('GET', rootUrl('track_covers.php'), null, null, function (status, text) {
            var data = null;
            try { data = JSON.parse(text); } catch (error) { data = null; }
            localCoversCache = status >= 200 && status < 300 && data && data.covers ? data.covers : {};
            var waiting = localCoversWaiting;
            localCoversWaiting = null;
            for (var i = 0; i < waiting.length; i++) {
                waiting[i](localCoversCache);
            }
        });
    }

    function resetLocalCovers() {
        localCoversCache = null;
        artworkCache = {};
    }

    function setArtworkSource(image, source) {
        image.onerror = function () {
            image.onerror = null;
            image.src = rootUrl('assets/img/lugaradio_white.jpg');
        };
        image.src = source || rootUrl('assets/img/lugaradio_white.jpg');
    }

    function setLiveStatus(message) {
        var element = document.getElementById('live-update-status');
        if (element && element.textContent !== message) {
            element.textContent = message;
        }
    }

    function renderHistory(tracks, target) {
        var trackKeys = tracks.map(function (track) {
            return String(track.catalogName || track.name) + '|' + String(track.time || '');
        });
        var historySignature = trackKeys.join('\n');
        if (target.getAttribute('data-history-signature') === historySignature) {
            return;
        }
        target.setAttribute('data-history-signature', historySignature);
        if (!tracks.length) {
            target.innerHTML = '<div class="empty-state"><span class="empty-state-line"></span><p>No recent tracks were returned by the stream server.</p></div>';
            return;
        }
        var openMenu = target.querySelector('.track-actions-toggle[aria-expanded="true"]');
        var openMenuIndex = openMenu ? trackKeys.indexOf(openMenu.closest('.track-row').getAttribute('data-history-track')) : -1;
        var focusedAction = openMenu && openMenu.parentNode.contains(document.activeElement) ?
            document.activeElement.getAttribute('data-action') : null;
        var html = '';
        for (var i = 0; i < tracks.length; i++) {
            var track = tracks[i];
            var menuId = 'history-actions-' + i;
            html += '<article class="track-row is-link-row" data-history-track="' + escapeHtml(trackKeys[i]) + '">' +
                '<a class="track-page-link" data-page="track" href="' + escapeHtml(trackPath(track.catalogName || track.name)) + '" aria-label="Open track page"><div class="track-artwork-thumb"><img data-history-artwork="' + escapeHtml(track.catalogName || track.name) + '" src="' + escapeHtml(rootUrl('assets/img/lugaradio_white.jpg')) + '" alt="" loading="lazy"></div></a>' +
                '<div class="track-meta"><span class="track-time">' + escapeHtml(track.time) + '</span>' +
                '<strong><a class="track-page-link" data-page="track" href="' + escapeHtml(trackPath(track.catalogName || track.name)) + '">' + escapeHtml(track.title || track.name) + '</a></strong>' +
                '<span class="track-artist">' + escapeHtml(track.artist || 'LUGA RADIO playlist') + '</span>' +
                '<span class="track-mixshow-badge" hidden>MIXSHOW</span>' +
                '<div class="track-row-labels" hidden></div></div>' +
                '<div class="track-row-actions track-list-actions">' + trackActionsToggleMarkup(menuId, track.name) +
                '<div class="track-action-list" id="' + menuId + '" role="group" aria-label="Track actions">' +
                '<button type="button" class="icon-action" data-action="like-track" data-track="' + escapeHtml(track.catalogName || track.name) + '" aria-label="Like track" title="Like">♡</button>' +
                '<button type="button" class="icon-action dislike-button" data-action="dislike-track" data-track="' + escapeHtml(track.catalogName || track.name) + '" aria-label="Dislike track" title="Dislike">' + dislikeIconMarkup() + '</button>' +
                '<button type="button" class="icon-action" data-action="add-track" data-track="' + escapeHtml(track.catalogName || track.name) + '" aria-label="Add track to playlist" title="Add to playlist">＋</button>' +
                '<button type="button" class="icon-action" data-action="propose-cover" data-track="' + escapeHtml(track.catalogName || track.name) + '" aria-label="Propose cover" title="Propose cover">🖼</button>' +
                shareButtonMarkup(trackPath(track.catalogName || track.name), track.name, 'icon-action') +
                '</div></div></article>';
        }
        target.innerHTML = html;
        if (openMenuIndex !== -1) {
            var menu = document.getElementById('history-actions-' + openMenuIndex);
            menu.previousElementSibling.setAttribute('aria-expanded', 'true');
            if (focusedAction) {
                var focusTarget = menu.querySelector('[data-action="' + focusedAction + '"]') || menu.previousElementSibling;
                focusTarget.focus({ preventScroll: true });
            }
        }
        var historyRows = target.querySelectorAll('.track-row');
        var historyNow = Math.floor(Date.now() / 1000);
        for (var rowIndex = 0; rowIndex < historyRows.length; rowIndex++) {
            (function (row) {
                var trackIndex = trackKeys.indexOf(row.getAttribute('data-history-track'));
                var historyTrack = trackIndex > -1 ? tracks[trackIndex] : null;
                if (!historyTrack) {
                    return;
                }
                getTrackInfo(historyTrack.catalogName || historyTrack.name, function (info) {
                    if (!document.documentElement.contains(row)) {
                        return;
                    }
                    var streamGenre = historyTrack.style ? String(historyTrack.style).trim().toLowerCase() : '';
                    var streamStyle = streamGenre ? styleLabelForGenre(streamGenre) : '';
                    var categoryLabel = info ? info.category : (streamGenre ? categoryLabelForGenre(streamGenre) : '');
                    var styleText = streamStyle || (info ? info.style : '');
                    var addedAt = info ? info.added : 0;
                    var badge = row.querySelector('.track-mixshow-badge');
                    if (categoryLabel === 'MIXSHOW') {
                        if (badge) {
                            badge.hidden = false;
                        }
                        var episodeUrl = episodePath(historyTrack.catalogName || historyTrack.name);
                        var links = row.querySelectorAll('.track-page-link');
                        for (var linkIndex = 0; linkIndex < links.length; linkIndex++) {
                            links[linkIndex].setAttribute('data-page', 'episode');
                            links[linkIndex].setAttribute('href', episodeUrl);
                            links[linkIndex].setAttribute('aria-label', 'Open mix page');
                        }
                        var shareButton = row.querySelector('[data-action="share"]');
                        if (shareButton) {
                            shareButton.setAttribute('data-share-url', absoluteUrl(episodeUrl));
                        }
                    }
                    var labels = row.querySelector('.track-row-labels');
                    if (labels) {
                        var labelsHtml = '';
                        if (categoryLabel !== 'MIXSHOW' && styleText) {
                            labelsHtml += trackStyleBadge(styleText);
                        }
                        if (isNewTop40Track(addedAt, historyNow)) {
                            labelsHtml += '<span class="chart-new-badge track-new-badge" title="Recently added to the catalogue">NEW</span>';
                        }
                        labels.innerHTML = labelsHtml;
                        labels.hidden = !labelsHtml;
                    }
                });
            }(historyRows[rowIndex]));
        }
        var artworkImages = target.querySelectorAll('[data-history-artwork]');
        for (var imageIndex = 0; imageIndex < artworkImages.length; imageIndex++) {
            (function (image, historyTrack) {
                resolveTrackArtwork(historyTrack, function (source) {
                    if (document.documentElement.contains(image)) {
                        setArtworkSource(image, source);
                    }
                });
            }(artworkImages[imageIndex], tracks[imageIndex]));
        }
    }

    function cyprusNow() {
        var now = new Date();
        try {
            var text = now.toLocaleString('en-US', { timeZone: 'Asia/Nicosia' });
            var converted = new Date(text);
            if (!isNaN(converted.getTime())) {
                return converted;
            }
        } catch (error) {
            /* Fall back to the browser's local clock. */
        }
        return now;
    }
    // --- Schedule time zones -------------------------------------------------
    // Show times are stored in Europe/Nicosia. Listeners can view them in their own
    // zone instead; the choice is remembered per browser.
    var SCHEDULE_ZONE_KEY = 'lradio_schedule_zone';
    var CYPRUS_ZONE = 'Asia/Nicosia';
    var WEEKDAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    function pad2(value) {
        return (value < 10 ? '0' : '') + value;
    }

    function browserZone() {
        try {
            return String(new Intl.DateTimeFormat().resolvedOptions().timeZone || '');
        } catch (error) {
            return '';
        }
    }

    function scheduleZone() {
        var saved = '';
        try {
            saved = localStorage.getItem(SCHEDULE_ZONE_KEY) || '';
        } catch (error) {
            saved = '';
        }
        if (saved === 'local' || saved === 'cyprus') {
            return saved;
        }
        var own = browserZone();
        return (own && own !== CYPRUS_ZONE) ? 'local' : 'cyprus';
    }

    // Calendar parts of an instant inside a time zone: {year, month, day, hours, minutes, weekday}
    function zoneParts(epoch, timeZone) {
        if (!window.Intl || !Intl.DateTimeFormat) {
            return null;
        }
        try {
            var parts = new Intl.DateTimeFormat('en-GB', {
                timeZone: timeZone, year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23', weekday: 'short'
            }).formatToParts(new Date(epoch));
            var map = {};
            for (var i = 0; i < parts.length; i++) {
                map[parts[i].type] = parts[i].value;
            }
            var weekday = WEEKDAY_NAMES.indexOf(String(map.weekday || '').slice(0, 3));
            return {
                year: parseInt(map.year, 10) || 1970,
                month: parseInt(map.month, 10) || 1,
                day: parseInt(map.day, 10) || 1,
                hours: parseInt(map.hour, 10) || 0,
                minutes: parseInt(map.minute, 10) || 0,
                weekday: weekday < 0 ? 0 : weekday
            };
        } catch (error) {
            return null;
        }
    }

    // Offset of a zone at an instant, in milliseconds (local wall clock minus UTC).
    function zoneOffsetMs(epoch, timeZone) {
        var parts = zoneParts(epoch, timeZone);
        if (!parts) {
            return 0;
        }
        var asUtc = Date.UTC(parts.year, parts.month - 1, parts.day, parts.hours, parts.minutes, 0);
        return asUtc - (epoch - (epoch % 60000));
    }

    // Cyprus weekday (1 = Monday … 7 = Sunday) + minutes → instant on the current Cyprus
    // week, optionally shifted by whole weeks (keeps the wall-clock time across DST).
    function cyprusOccurrence(day, minutes, weekOffset) {
        var now = zoneParts(Date.now(), CYPRUS_ZONE);
        if (!now) {
            return Date.now();
        }
        var todayNumber = now.weekday === 0 ? 7 : now.weekday;
        var delta = ((day - todayNumber) + 7) % 7 + ((weekOffset || 0) * 7);
        var base = Date.UTC(now.year, now.month - 1, now.day + delta, Math.floor(minutes / 60), minutes % 60, 0);
        var offset = zoneOffsetMs(base - 7200000, CYPRUS_ZONE);
        var epoch = base - offset;
        var refined = zoneOffsetMs(epoch, CYPRUS_ZONE);
        if (refined !== offset) {
            epoch = base - refined;
        }
        return epoch;
    }

    // Rendered time of a show in the selected zone.
    function scheduleDisplay(show) {
        var plain = { day: show.day, time: show.time, converted: false };
        if (scheduleZone() === 'cyprus') {
            return plain;
        }
        var target = browserZone();
        if (!target || target === CYPRUS_ZONE) {
            return plain;
        }
        var parts = zoneParts(cyprusOccurrence(show.day, timeToMinutes(show.time), 0), target);
        if (!parts) {
            return plain;
        }
        return {
            day: parts.weekday === 0 ? 7 : parts.weekday,
            time: pad2(parts.hours) + ':' + pad2(parts.minutes),
            converted: true
        };
    }

    function scheduleZoneLabel() {
        if (scheduleZone() === 'cyprus') {
            return 'Cyprus time';
        }
        var own = browserZone();
        return own && own !== CYPRUS_ZONE ? own : 'Cyprus time';
    }

    function setScheduleZone(zone) {
        try {
            localStorage.setItem(SCHEDULE_ZONE_KEY, zone === 'local' ? 'local' : 'cyprus');
        } catch (error) {
            /* Private mode — the choice just does not persist. */
        }
        selectedScheduleDay = -1;
        loadSchedulePage();
    }



    function scheduleWeekIndex(date) {
        var yearStart = new Date(date.getFullYear(), 0, 1);
        var calendarDay = Date.UTC(date.getFullYear(), date.getMonth(), date.getDate());
        var dayOfYear = (calendarDay - Date.UTC(date.getFullYear(), 0, 1)) / 86400000;
        var week = Math.floor((dayOfYear + yearStart.getDay()) / 7);
        if (yearStart.getDay() === 0) {
            week++;
        }
        return week === 0 ? 0 : (week - 1) % 4;
    }

    function scheduleDayNumber(date) {
        return date.getDay() === 0 ? 7 : date.getDay();
    }

    function fetchSchedule(callback, force) {
        if (scheduleCache && !force) {
            callback(null, scheduleCache);
            return;
        }
        getText(legacyUrl('data/air_base.txt'), function (error, text) {
            if (error) {
                callback(error);
                return;
            }
            var sourceRows = parseRows(text, 9);
            var shows = [];
            for (var i = 0; i < sourceRows.length; i++) {
                var fields = sourceRows[i];
                var weeks = fields.slice(4, 8);
                if (weeks.length < 4 || (weeks[0] !== '1' && weeks[1] !== '1' && weeks[2] !== '1' && weeks[3] !== '1')) {
                    continue;
                }
                shows.push({
                    day: parseInt(fields[0], 10),
                    time: fields[1].trim(),
                    title: fields[2].trim(),
                    author: fields[3].trim(),
                    weeks: weeks,
                    description: fields[8].replace(/<br\s*\/?>/gi, '\n').trim()
                });
            }
            scheduleCache = shows;
            callback(null, shows);
        });
    }

    function refreshTodayShows() {
        if (currentPage !== 'main') {
            return;
        }
        clearTimeout(todayShowsTimer);
        // Check at minute boundaries so the Cyprus date rolls over at midnight even after a clock change.
        todayShowsTimer = setTimeout(refreshTodayShows, 60000 - (Date.now() % 60000));

        var cyprusDate = cyprusNow().toDateString();
        if (cyprusDate !== todayShowsDate) {
            todayShowsDate = cyprusDate;
            loadTodayShows();
        }
    }

    function loadTodayShows() {
        var target = document.getElementById('today-show-list');
        if (!target) {
            return;
        }
        fetchSchedule(function (error, shows) {
            if (currentPage !== 'main') {
                return;
            }
            if (error) {
                target.innerHTML = '<div class="notice">The show schedule is temporarily unavailable.</div>';
                return;
            }
            var now = cyprusNow();
            todayShowsDate = now.toDateString();
            var day = scheduleDayNumber(now);
            var week = scheduleWeekIndex(now);
            var todays = shows.filter(function (show) {
                return show.day === day && show.weeks[week] === '1';
            });
            target.innerHTML = renderShowRows(todays, now);
            fillShowLikes(target);
        });
    }

    function renderShowRows(shows, now) {
        if (!shows.length) {
            return '<div class="empty-state"><span class="empty-state-line"></span><p>No scheduled mix shows for this day.</p></div>';
        }
        var minutesNow = now.getHours() * 60 + now.getMinutes();
        var today = scheduleDayNumber(now);
        var currentWeek = scheduleWeekIndex(now);
        var html = '';
        for (var i = 0; i < shows.length; i++) {
            var show = shows[i];
            var showMinutes = timeToMinutes(show.time);
            var nextMinutes = showMinutes + 60;
            for (var nextIndex = 0; nextIndex < shows.length; nextIndex++) {
                var candidateMinutes = timeToMinutes(shows[nextIndex].time);
                if (shows[nextIndex].day === show.day && candidateMinutes > showMinutes && candidateMinutes < nextMinutes) {
                    nextMinutes = candidateMinutes;
                }
            }
            var onAir = show.day === today && show.weeks[currentWeek] === '1' &&
                minutesNow >= showMinutes && minutesNow < nextMinutes;
            var imageUrl = showLogoUrl(show.author);
            var display = scheduleDisplay(show);
            html += '<article class="show-row' + (onAir ? ' is-on-air' : '') + '">' +
                '<a class="show-row-link" data-page="podcasts" href="' + showEpisodeUrl(show) + '">' +
                '<img class="show-avatar" src="' + imageUrl + '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' + rootUrl('img/shows/noshow2.jpg') + '\'">' +
                '<div class="show-time" title="' + escapeHtml(show.time + ' Cyprus time') + '">' + escapeHtml(display.time) + '</div>' +
                '<div class="show-meta"><strong>' + escapeHtml(show.title) + '</strong><span>' + escapeHtml(show.author) + '</span></div>' +
                '<span class="show-likes" data-show-author="' + escapeHtml(show.author) + '" data-show-title="' + escapeHtml(show.title) + '" title="Likes" hidden>' +
                '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z"/></svg>' +
                '<span class="show-likes-count">0</span></span>' +
                (onAir ? '<span class="on-air-badge">ON AIR</span>' : '') +
                '<span class="show-arrow" aria-hidden="true">↗</span>' +
                '</a>' +
                '<button class="show-ics" type="button" data-action="show-ics"' +
                ' data-show-day="' + show.day + '" data-show-time="' + escapeHtml(show.time) + '"' +
                ' data-show-title="' + escapeHtml(show.title) + '" data-show-author="' + escapeHtml(show.author) + '"' +
                ' data-show-weeks="' + escapeHtml(show.weeks.join('')) + '"' +
                ' title="Add to calendar (.ics)" aria-label="Add ' + escapeHtml(show.title) + ' to your calendar">📅</button>' +
                '</article>';
        }
        return html;
    }

    function showEpisodeMatcher(author, showTitle) {
        var searchName = String(author || '').toLowerCase();
        var titleName = String(showTitle || '').trim().toLowerCase();
        var titles = {};
        var titleCount = 0;
        var schedule = scheduleCache || [];
        for (var i = 0; i < schedule.length; i++) {
            var key = schedule[i].title.toLowerCase();
            if (schedule[i].author.toLowerCase() === searchName && !titles[key]) {
                titles[key] = true;
                titleCount++;
            }
        }
        var longerAuthors = [];
        for (var j = 0; j < schedule.length; j++) {
            var other = schedule[j].author.toLowerCase();
            if (other.length > searchName.length && other.indexOf(searchName) !== -1 && longerAuthors.indexOf(other) === -1) {
                longerAuthors.push(other);
            }
        }
        return function (episode) {
            var episodeName = episode.title.toLowerCase();
            if (searchName === 'dj grom cy') {
                return episodeName.indexOf(titleName || 'retro electro') !== -1;
            }
            if (episodeName.indexOf(searchName) !== 0) {
                return false;
            }
            // Episodes of a more specific author (e.g. "DJ Grom CY") do not belong to "DJ Grom".
            for (var k = 0; k < longerAuthors.length; k++) {
                if (episodeName.indexOf(longerAuthors[k]) !== -1) {
                    return false;
                }
            }
            // When one author hosts several shows, the episode must also name the show.
            return !titleName || titleCount < 2 || episodeName.indexOf(titleName) !== -1;
        };
    }

    // Fills the heart counters on show cards with the total likes of the show's episodes.
    function fillShowLikes(container) {
        var badges = container ? container.querySelectorAll('.show-likes[data-show-author]') : [];
        if (!badges.length) {
            return;
        }
        loadPodcasts()(function (error, episodes) {
            if (error || !episodes) {
                return;
            }
            var all = episodes.all || episodes;
            for (var i = 0; i < badges.length; i++) {
                var matches = showEpisodeMatcher(badges[i].getAttribute('data-show-author'), badges[i].getAttribute('data-show-title'));
                var total = all.filter(matches).reduce(function (sum, episode) {
                    return sum + episode.likes;
                }, 0);
                badges[i].querySelector('.show-likes-count').textContent = total;
                badges[i].hidden = false;
            }
        });
    }

    function timeToMinutes(value) {
        var parts = String(value).split(':');
        return (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
    }

    // --- Calendar export (.ics) ----------------------------------------------
    function icsStamp(epoch) {
        var date = new Date(epoch);
        return date.getUTCFullYear() + pad2(date.getUTCMonth() + 1) + pad2(date.getUTCDate()) +
            'T' + pad2(date.getUTCHours()) + pad2(date.getUTCMinutes()) + '00Z';
    }

    function icsText(value) {
        return String(value).replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,')
            .replace(/\r?\n/g, '\\n');
    }

    function icsHash(value) {
        var hash = 5381;
        for (var i = 0; i < value.length; i++) {
            hash = ((hash << 5) + hash + value.charCodeAt(i)) & 0x7fffffff;
        }
        return hash.toString(16);
    }

    function showEpisodeUrl(show) {
        return rootUrl('index.php?page=podcasts&show=' + encodeURIComponent(show.author) +
            '&show_title=' + encodeURIComponent(show.title));
    }

    // One VEVENT per active week of the four-week rotation, so the pattern stays correct.
    function buildCalendar(shows) {
        var stamp = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
        var phase = scheduleWeekIndex(cyprusNow());
        var lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//LUGA RADIO//Schedule//EN',
            'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:LUGA RADIO schedule'];
        var events = 0;
        for (var i = 0; i < shows.length; i++) {
            var show = shows[i];
            var minutes = timeToMinutes(show.time);
            var activeWeeks = [];
            for (var week = 0; week < 4; week++) {
                if (show.weeks.charAt(week) === '1') {
                    activeWeeks.push(week);
                }
            }
            var every = activeWeeks.length === 4 ? 1 : 4;
            var url = 'https://www.lradio.in' + showEpisodeUrl(show);
            for (var a = 0; a < activeWeeks.length && (every === 1 || a === 0); a++) {
                var shift = ((activeWeeks[a] - phase) + 4) % 4;
                var start = cyprusOccurrence(show.day, minutes, shift);
                lines.push('BEGIN:VEVENT');
                lines.push('UID:' + icsHash(show.author + '|' + show.title + '|' + show.day + '|' + show.time +
                    '|w' + activeWeeks[a]) + '@lradio.in');
                lines.push('DTSTAMP:' + stamp);
                lines.push('DTSTART:' + icsStamp(start));
                lines.push('DTEND:' + icsStamp(start + 3600000));
                lines.push('SUMMARY:' + icsText(show.title + ' — ' + show.author));
                lines.push('DESCRIPTION:' + icsText('Live mix show on LUGA RADIO. Listen: ' + url));
                lines.push('URL:' + url);
                lines.push('LOCATION:LUGA RADIO — online');
                lines.push('CATEGORIES:RADIO');
                lines.push('TRANSP:TRANSPARENT');
                lines.push('RRULE:FREQ=WEEKLY;INTERVAL=' + every + ';COUNT=' + (every === 1 ? 52 : 26));
                lines.push('END:VEVENT');
                events++;
                if (every === 1) {
                    break;
                }
            }
        }
        if (!events) {
            return '';
        }
        lines.push('END:VCALENDAR');
        return lines.join('\r\n') + '\r\n';
    }

    function saveCalendar(text, filename) {
        if (!text) {
            showToast('There are no upcoming shows to add.');
            return;
        }
        var blob = new Blob([text], { type: 'text/calendar;charset=utf-8' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        window.setTimeout(function () {
            if (link.parentNode) {
                link.parentNode.removeChild(link);
            }
            URL.revokeObjectURL(link.href);
        }, 0);
        showToast('Calendar file saved.');
    }

    function showFromRow(row) {
        return {
            day: parseInt(row.getAttribute('data-show-day'), 10) || 1,
            time: row.getAttribute('data-show-time') || '00:00',
            title: row.getAttribute('data-show-title') || '',
            author: row.getAttribute('data-show-author') || '',
            weeks: row.getAttribute('data-show-weeks') || '1111'
        };
    }

    function slug(value) {
        return String(value).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    function downloadShowEvent(button) {
        var show = showFromRow(button);
        var name = slug(show.author) + '-' + slug(show.title).slice(0, 40);
        if (name === '-' || !slug(show.author) || !slug(show.title)) {
            name = name.replace(/^-+|-+$/g, '') || 'show';
        }
        saveCalendar(buildCalendar([show]), 'luga-radio-' + name + '.ics');
    }

    function downloadDayEvents(button) {
        var list = document.querySelectorAll('.schedule-list [data-action="show-ics"]');
        var shows = [];
        for (var i = 0; i < list.length; i++) {
            shows.push(showFromRow(list[i]));
        }
        if (!shows.length && button) {
            showToast('There are no shows on this day.');
            return;
        }
        saveCalendar(buildCalendar(shows), 'luga-radio-schedule.ics');
    }

    function loadSchedulePage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        fetchSchedule(function (error, shows) {
            if (currentPage !== 'schedule') {
                return;
            }
            if (error) {
                target.innerHTML = '<div class="notice notice-error">Could not load the radio schedule.</div>';
                return;
            }
            renderSchedulePage(target, shows);
        });
    }

    function renderSchedulePage(target, shows) {
        var labels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        var now = cyprusNow();
        var zone = scheduleZone();
        var canUseLocal = !!browserZone() && browserZone() !== CYPRUS_ZONE;
        var activeDay = selectedScheduleDay < 0 ? scheduleDayNumber(now) : selectedScheduleDay;
        var decorated = [];
        for (var s = 0; s < shows.length; s++) {
            if (shows[s].weeks[scheduleWeekIndex(now)] !== '1') {
                continue;
            }
            var display = scheduleDisplay(shows[s]);
            decorated.push({
                show: shows[s],
                day: shows[s].day,
                time: shows[s].time,
                dispDay: display.day,
                dispTime: display.time,
                display: display,
                minutes: timeToMinutes(display.time)
            });
        }
        var activeDayCyprus = scheduleDayNumber(now);
        if (selectedScheduleDay < 0) {
            activeDay = activeDayCyprus;
            for (var d = 0; d < decorated.length; d++) {
                if (decorated[d].show.day === activeDayCyprus) {
                    activeDay = decorated[d].dispDay;
                    break;
                }
            }
        }
        var dayShows = decorated.filter(function (entry) {
            return entry.dispDay === activeDay;
        }).sort(function (a, b) {
            return a.minutes - b.minutes;
        }).map(function (entry) {
            return entry.show;
        });
        var tabs = '<div class="day-tabs" role="tablist" aria-label="Schedule days">';
        for (var i = 0; i < labels.length; i++) {
            var dayValue = i + 1;
            tabs += '<button class="day-tab' + (dayValue === activeDay ? ' is-active' : '') + '" data-action="schedule-day" data-day="' + dayValue + '" type="button" role="tab" aria-selected="' + (dayValue === activeDay ? 'true' : 'false') + '">' + labels[i].slice(0, 3) + '</button>';
        }
        tabs += '</div>';
        var zoneSwitch = '<div class="schedule-zone-switch" role="group" aria-label="Schedule time zone">' +
            (canUseLocal ? '<button class="schedule-zone-button' + (zone === 'local' ? ' is-active' : '') +
                '" type="button" data-action="schedule-zone" data-zone="local" aria-pressed="' + (zone === 'local' ? 'true' : 'false') + '">My time</button>' : '') +
            '<button class="schedule-zone-button' + (zone === 'cyprus' ? ' is-active' : '') +
            '" type="button" data-action="schedule-zone" data-zone="cyprus" aria-pressed="' + (zone === 'cyprus' ? 'true' : 'false') + '">Cyprus</button></div>';
        target.innerHTML = '<section class="content-card schedule-card">' +
            '<div class="schedule-toolbar"><div><p class="eyebrow">' +
            (zone === 'local' ? 'YOUR TIME ZONE' : 'CYPRUS TIME') + ' · WEEKLY ROTATION</p><h2>' +
            escapeHtml(labels[activeDay - 1]) + '\'s line-up</h2></div>' +
            '<div class="schedule-zone-bar">' + zoneSwitch + '<span class="quality-badge">WEEK ' + (scheduleWeekIndex(now) + 1) + '</span></div></div>' +
            tabs +
            '<p class="schedule-zone-note">Times are shown in <strong>' + escapeHtml(scheduleZoneLabel()) +
            '</strong>. Cyprus local time is in every tooltip. ' +
            '<button class="text-action schedule-day-ics" type="button" data-action="schedule-ics-day">Add this day to calendar</button></p>' +
            '<div class="show-list schedule-list">' + renderShowRows(dayShows, now) + '</div></section>' +
            '<a class="content-card gdj-invite" data-page="submit" href="index.php?page=submit">' +
            '<span class="gdj-invite-text"><span class="eyebrow">GUEST DJ</span><strong>Get your mix heard on LUGA RADIO</strong>' +
            '<small>Are you a DJ? Send us your mix for a chance to join our programme.</small></span>' +
            '<span class="gdj-invite-cta">Submit Your Mix →</span></a>';
        fillShowLikes(target);
    }

    // Mixes are listed from the newest to the oldest: by activation date, then by file name
    // (the episode number is part of the name, so "Show 128" comes before "Show 123").
    function compareEpisodesNewestFirst(a, b) {
        var dateA = parseInt(a && a.date, 10) || 0;
        var dateB = parseInt(b && b.date, 10) || 0;
        if (dateA !== dateB) {
            return dateB - dateA;
        }
        var nameA = String((a && a.name) || '');
        var nameB = String((b && b.name) || '');
        if (nameA.toLowerCase() === nameB.toLowerCase()) {
            return 0;
        }
        return nameA.toLowerCase() < nameB.toLowerCase() ? 1 : -1;
    }

    function loadPodcasts() {
        if (podcastCache) {
            return callbackWithData(podcastCache);
        }
        return function (callback) {
            getText(legacyUrl('data/main.txt'), function (error, text) {
                if (error) {
                    callback(error);
                    return;
                }
                var rows = parseRows(text, 3);
                var episodes = [];
                var allEpisodes = [];
                for (var i = 0; i < rows.length; i++) {
                    var fields = rows[i];
                    var name = fields[0].trim();
                    if (!/\.mp3$/i.test(name)) {
                        continue;
                    }
                    var isRemoved = (fields[4] || '').trim() === 'removed';
                    var episodeRecord = {
                        name: name,
                        title: name.replace(/\.mp3$/i, ''),
                        likes: parseInt(fields[1], 10) || 0,
                        date: parseInt(fields[2], 10) || 0,
                        removed: isRemoved,
                        url: 'https://lradio.in/mp3_lradio/main/podcast/' + encodeURIComponent(name)
                    };
                    allEpisodes.push(episodeRecord);
                    if (!isRemoved) {
                        episodes.push(episodeRecord);
                    }
                }
                // Newest mixes first (bigger episode number first when the dates are equal).
                episodes.sort(compareEpisodesNewestFirst);
                allEpisodes.sort(compareEpisodesNewestFirst);
                // Removed episodes stay in the catalogue so their likes still count towards a show total.
                episodes.all = allEpisodes;
                podcastCache = episodes;
                callback(null, episodes);
            });
        };
    }

    function callbackWithData(data) {
        return function (callback) { callback(null, data); };
    }

    function loadPodcastsPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        if (currentMixshow) {
            loadMixshowPage(target, currentMixshow, currentMixshowTitle);
            return;
        }
        loadPodcasts()(function (error, episodes) {
            if (currentPage !== 'podcasts') {
                return;
            }
            if (error) {
                target.innerHTML = '<div class="notice notice-error">Could not load podcast episodes.</div>';
                return;
            }
            renderPodcasts(target, episodes);
        });
    }

    function renderPodcasts(target, episodes) {
        var html = '<div class="feed-toolbar"><label class="search-field"><span aria-hidden="true">⌕</span><input id="podcast-search" type="search" placeholder="Search mixes and DJs" autocomplete="off"></label><span class="feed-count">' + episodes.length + ' episodes</span></div>';
        if (!episodes.length) {
            html += '<div class="content-card empty-state"><p>No podcast episodes were found.</p></div>';
        } else {
            html += '<section class="podcast-inline-player content-card" id="podcast-inline-player" hidden></section>' +
                renderEpisodeCards(episodes, '');
        }
        target.innerHTML = html;
        applyPodcastCovers(target);
    }

    // Cover of one mix: a cover uploaded for this episode wins, otherwise the mixshow logo.
    function podcastCoverKey(name) {
        return String(name || '').replace(/\.mp3$/i, '').trim().replace(/\s+/g, ' ').trim().toLowerCase();
    }

    function podcastCoverUrl(episodeName, author, covers) {
        var key = podcastCoverKey(episodeName);
        if (key && covers && covers[key]) {
            return covers[key];
        }
        return showLogoUrl(author);
    }

    // Episode cards and rows are built with the mixshow logo; once the covers manifest is
    // loaded, the mixes that have their own cover are updated in place.
    function applyPodcastCovers(root) {
        if (!root) {
            return;
        }
        loadLocalCovers(function (covers) {
            if (!covers) {
                return;
            }
            var buttons = root.querySelectorAll('[data-action="play-podcast"][data-track]');
            for (var i = 0; i < buttons.length; i++) {
                var key = podcastCoverKey(buttons[i].getAttribute('data-track') || '');
                if (!key || !covers[key]) {
                    continue;
                }
                buttons[i].setAttribute('data-cover', covers[key]);
                var image = buttons[i].querySelector('img');
                if (image) {
                    image.src = covers[key];
                }
            }
        });
    }

    function getPodcastWaveformUrl(title) {
        var fileName = String(title || '').replace(/\.(mp3|png)$/i, '');
        if (!fileName) {
            return '';
        }
        return legacyUrl('mp3_lradio/main/podcast/Waves/' + encodeURIComponent(fileName + '.png'));
    }

    function getLikedEpisodes() {
        try {
            return JSON.parse(window.localStorage.getItem('lradio_liked_mixes') || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function likeEpisode(button) {
        var track = button.getAttribute('data-track');
        var liked = getLikedEpisodes();
        var noun = button.getAttribute('data-like-kind') === 'track' ? 'track' : 'mix';
        if (!track || liked[track]) {
            showToast('You have already liked this ' + noun + '.');
            return;
        }
        button.disabled = true;
        request('GET', legacyUrl('track_like.php?track=' + encodeURIComponent(track) + '&delta=1'), null, null, function (status, text) {
            var result;
            try { result = JSON.parse(text); } catch (error) { result = null; }
            if (!(status >= 200 && status < 300 && result && result.ok)) {
                button.disabled = false;
                showToast('This ' + noun + ' could not be liked right now.');
                return;
            }
            liked[track] = 1;
            try { window.localStorage.setItem('lradio_liked_mixes', JSON.stringify(liked)); } catch (error) { }
            button.classList.add('is-liked');
            button.setAttribute('aria-pressed', 'true');
            var count = button.querySelector('.like-count');
            if (count) {
                count.textContent = (parseInt(count.textContent, 10) || 0) + 1;
            }
            var total = document.getElementById('mixshow-total-likes');
            if (total) {
                total.textContent = (parseInt(total.textContent, 10) || 0) + 1;
            }
            if (podcastCache) {
                var all = podcastCache.all || podcastCache;
                for (var i = 0; i < all.length; i++) {
                    if (all[i].name === track) {
                        all[i].likes++;
                    }
                }
            }
            top40Cache = null;
            showToast('Thanks for supporting this ' + noun + '.');
        });
    }

    function renderEpisodeCards(episodes, showName) {
        var likedEpisodes = getLikedEpisodes();
        var html = '<div class="episode-grid">';
        for (var i = 0; i < episodes.length; i++) {
            var episode = episodes[i];
            var artist = showName || episode.title.split(' - ')[0] || 'LUGA RADIO';
            var cover = podcastCoverUrl(episode.name, artist, localCoversCache);
            var waveform = getPodcastWaveformUrl(episode.title);
            var menuId = 'podcast-actions-' + i;
            var podcastData = ' data-url="' + escapeHtml(episode.url) + '" data-title="' + escapeHtml(episode.title) +
                '" data-artist="' + escapeHtml(artist) + '" data-cover="' + escapeHtml(cover) +
                '" data-track="' + escapeHtml(episode.name) + '" data-waveform="' + escapeHtml(waveform) + '"';
            html += '<article class="episode-card" data-search="' + escapeHtml((episode.title + ' ' + artist).toLowerCase()) + '">' +
                '<button class="episode-cover" type="button" data-action="play-podcast"' + podcastData + ' aria-label="Listen to ' + escapeHtml(episode.title) + '" title="Listen now"><img src="' + cover + '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' + rootUrl('img/shows/noshow2.jpg') + '\'"><span class="cover-play" aria-hidden="true"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-3a8 8 0 0 1 16 0v3"/><rect x="3" y="13" width="4" height="7" rx="2"/><rect x="17" y="13" width="4" height="7" rx="2"/></svg></span></button>' +
                '<div class="episode-info"><h3><a class="episode-title-link" data-page="episode" href="' + escapeHtml(episodePath(episode.title)) + '">' + escapeHtml(episode.title) + '</a></h3><div class="episode-actions">' +
                trackActionsToggleMarkup(menuId, episode.name) +
                '<div class="track-action-list" id="' + menuId + '" role="group" aria-label="Mix actions">' +
                shareButtonMarkup(episodePath(episode.title), episode.title, 'icon-action') +
                '<button class="icon-action" type="button" data-action="add-track" data-track="' +
                escapeHtml(episode.name) + '" data-playlist-name="MixShows" aria-label="Add to MixShows" title="Add to MixShows">＋</button>' +
                '<button class="icon-action like-button' + (likedEpisodes[episode.name] ? ' is-liked' : '') +
                '" type="button" data-action="like-episode" data-track="' + escapeHtml(episode.name) +
                '" aria-pressed="' + (likedEpisodes[episode.name] ? 'true' : 'false') + '" aria-label="Like this mix" title="Like this mix">♥ <span class="like-count">' +
                episode.likes + '</span></button><a class="icon-action" href="' +
                escapeHtml(episode.url) + '" download="' + escapeHtml(episode.name) +
                '" aria-label="Download ' + escapeHtml(episode.title) + '" title="Download mix"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg></a></div></div>' +
                '</div></article>';
        }
        return html + '</div>';
    }

    function renderMixshowEpisodeRows(episodes, showName) {
        var likedEpisodes = getLikedEpisodes();
        var html = '<div class="mixshow-episode-list">';
        for (var i = 0; i < episodes.length; i++) {
            var episode = episodes[i];
            var artist = showName || episode.title.split(' - ')[0] || 'LUGA RADIO';
            var cover = podcastCoverUrl(episode.name, artist, localCoversCache);
            var waveform = getPodcastWaveformUrl(episode.title);
            var menuId = 'mixshow-podcast-actions-' + i;
            var podcastData = ' data-url="' + escapeHtml(episode.url) + '" data-title="' + escapeHtml(episode.title) +
                '" data-artist="' + escapeHtml(artist) + '" data-cover="' + escapeHtml(cover) +
                '" data-track="' + escapeHtml(episode.name) + '" data-waveform="' + escapeHtml(waveform) + '"';
            html += '<article class="mixshow-episode-row"><div class="chart-row-main">' +
                '<button class="icon-action chart-play-button" type="button" data-action="play-podcast"' + podcastData +
                ' aria-label="Play ' + escapeHtml(episode.title) + '" title="Play">▶</button>' +
                '<div class="chart-track"><strong><a class="episode-title-link" data-page="episode" href="' + escapeHtml(episodePath(episode.title)) + '">' + escapeHtml(episode.title) + '                </a></strong></div>' +
                '<div class="mixshow-episode-actions">' + trackActionsToggleMarkup(menuId, episode.name) +
                '<div class="track-action-list" id="' + menuId + '" role="group" aria-label="Mix actions">' + 
                shareButtonMarkup(episodePath(episode.title), episode.title, 'icon-action') + 
                '<button class="icon-action" type="button" data-action="add-track" data-track="' +
                escapeHtml(episode.name) + '" data-playlist-name="MixShows" aria-label="Add to MixShows">＋</button>' +
                '<button class="icon-action like-button' + (likedEpisodes[episode.name] ? ' is-liked' : '') +
                '" type="button" data-action="like-episode" data-track="' + escapeHtml(episode.name) +
                '" aria-pressed="' + (likedEpisodes[episode.name] ? 'true' : 'false') + '" aria-label="Like this mix">♥ <span class="like-count">' +
                episode.likes + '</span></button><a class="icon-action" href="' +
                escapeHtml(episode.url) + '" download="' + escapeHtml(episode.name) +
                '" aria-label="Download ' + escapeHtml(episode.title) + '" title="Download mix"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg></a></div></div></div></article>';
        }
        return html + '</div>';
    }

    function loadMixshowPage(target, showName, showTitle) {
        target.innerHTML = '<section class="content-card"><div class="loading-state"><span class="loading-spinner"></span><span>Loading mixshow episodes…</span></div></section>';
        fetchSchedule(function (scheduleError, shows) {
            if (currentPage !== 'podcasts' || currentMixshow !== showName || currentMixshowTitle !== showTitle) {
                return;
            }
            if (scheduleError) {
                target.innerHTML = '<div class="notice notice-error">Could not load mixshow information.</div>';
                return;
            }
            loadPodcasts()(function (podcastError, episodes) {
                if (currentPage !== 'podcasts' || currentMixshow !== showName || currentMixshowTitle !== showTitle) {
                    return;
                }
                if (podcastError) {
                    target.innerHTML = '<div class="notice notice-error">Could not load mixshow episodes.</div>';
                    return;
                }
                var matchingShows = shows.filter(function (show) {
                    return show.author.toLowerCase() === showName.toLowerCase();
                });
                if (showTitle) {
                    var exactMatches = matchingShows.filter(function (show) {
                        return show.title.toLowerCase() === showTitle.toLowerCase();
                    });
                    if (exactMatches.length) {
                        matchingShows = exactMatches;
                    }
                }
                if (!matchingShows.length) {
                    target.innerHTML = '<div class="notice notice-error">This mixshow could not be found.</div>';
                    return;
                }
                var mixshow = matchingShows[0];
                var currentTitle = document.querySelector('.topbar-current span:last-child');
                if (currentTitle) {
                    currentTitle.textContent = mixshow.title;
                }
                var matchesShow = showEpisodeMatcher(showName, mixshow.title);
                var showEpisodes = (episodes.all || episodes).filter(matchesShow);
                // Mixes without a file stay in the archive: they are not listed but their likes still count.
                var matchingEpisodes = showEpisodes.filter(function (episode) { return !episode.removed; });
                // Available episodes: newest mix first, the oldest one at the bottom.
                matchingEpisodes.sort(compareEpisodesNewestFirst);
                var totalLikes = showEpisodes.reduce(function (sum, episode) {
                    return sum + episode.likes;
                }, 0);
                var cover = showLogoUrl(showName);
                var description = mixshow.description ?
                    '<p class="mixshow-description">' + escapeHtml(mixshow.description).replace(/\n/g, '<br>') + '</p>' : '';
                var showSchedule = matchingShows.filter(function (show) {
                    return show.author.toLowerCase() === mixshow.author.toLowerCase() &&
                        show.title.toLowerCase() === mixshow.title.toLowerCase();
                });
                var scheduleLabels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                var frequencyLabels = {
                    1: 'once in a month',
                    2: 'every 2nd week',
                    3: '3 times a month',
                    4: 'every week'
                };
                var scheduleHtml = '<section class="mixshow-schedule"><h3>Broadcast schedule</h3>';
                var shareScheduleLines = [];
                if (showSchedule.length) {
                    scheduleHtml += '<ul>';
                    for (var scheduleIndex = 0; scheduleIndex < showSchedule.length; scheduleIndex++) {
                        var scheduledShow = showSchedule[scheduleIndex];
                        var activeWeeks = [];
                        for (var weekIndex = 0; weekIndex < scheduledShow.weeks.length; weekIndex++) {
                            if (scheduledShow.weeks[weekIndex] === '1') {
                                activeWeeks.push(String(weekIndex + 1));
                            }
                        }
                        var frequency = frequencyLabels[activeWeeks.length] || '';
                        shareScheduleLines.push((scheduleLabels[scheduledShow.day - 1] || '') + ' · ' + scheduledShow.time +
                            (frequency ? ' · ' + frequency : ''));
                        scheduleHtml += '<li>' + escapeHtml(scheduleLabels[scheduledShow.day - 1] || '') +
                            ' · ' + escapeHtml(scheduledShow.time) +
                            (frequency ? ' · ' + escapeHtml(frequency) : '') +
                            '</li>';
                    }
                    scheduleHtml += '</ul>';
                } else {
                    scheduleHtml += '<p>Schedule information is currently unavailable.</p>';
                }
                scheduleHtml += '</section>';
                var html = '<a class="section-link mixshow-back" data-page="schedule" href="' + rootUrl('index.php?page=schedule') + '">← All mixshows</a>' +
                    '<section class="content-card mixshow-detail"><img class="mixshow-detail-cover" src="' + cover + '" alt="" onerror="this.onerror=null;this.src=\'' + rootUrl('img/shows/noshow2.jpg') + '\'">' +
                    '<div class="mixshow-detail-copy"><p class="eyebrow">LUGA RADIO MIXSHOW</p><h2>' + escapeHtml(mixshow.title) + '</h2><p class="mixshow-author">' + escapeHtml(mixshow.author) + '</p><div class="mixshow-actions"><p class="mixshow-likes" title="Likes"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z"/></svg><strong id="mixshow-total-likes">' + totalLikes + '</strong></p>' +
                    '<button class="icon-action share-button mixshow-share-button" type="button" data-action="share" data-share-url="' +
                    escapeHtml(absoluteUrl(rootUrl('index.php?page=podcasts&show=' + encodeURIComponent(mixshow.author) + '&show_title=' + encodeURIComponent(mixshow.title)))) +
                    '" data-share-title="' + escapeHtml(mixshow.title) +
                    '" data-share-artist="' + escapeHtml(mixshow.author) + '" data-share-kind="mixshow" data-share-schedule="' +
                    escapeHtml(shareScheduleLines.join('|')) +
                    '" data-share-text="' + escapeHtml('LUGA RADIO mixshow: ' + mixshow.title + ' with ' + mixshow.author + ' — dance radio from Cyprus.') +
                    '" data-share-image="' + escapeHtml(cover) +
                    '" aria-label="Share ' + escapeHtml(mixshow.title) + '" title="Share"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg></button></div>' + description + scheduleHtml + '</div></section>' +
                    '<section class="podcast-inline-player content-card" id="podcast-inline-player" hidden></section>' +
                    '<section class="mixshow-episodes"><div class="section-heading"><div><p class="eyebrow">ON-DEMAND ARCHIVE</p><h2>Available episodes</h2></div><span class="feed-count">' + matchingEpisodes.length + ' episodes</span></div>';
                if (matchingEpisodes.length) {
                    html += renderMixshowEpisodeRows(matchingEpisodes, showName);
                } else {
                    html += '<div class="content-card empty-state"><p>No episodes are currently available for this mixshow.</p></div>';
                }
                target.innerHTML = html + '</section>';
                applyPodcastCovers(target);
            });
        });
    }

    function loadTop40() {
        if (top40Cache) {
            return callbackWithData(top40Cache);
        }
        return function (callback) {
            getText(rootUrl('index.php?page=top40&format=feed'), function (error, text) {
                if (error) {
                    callback(error);
                    return;
                }
                var rows = parseRows(text, 4);
                var tracks = [];
                for (var i = 0; i < rows.length; i++) {
                    tracks.push({
                        name: rows[i][1].trim(),
                        likes: parseInt(rows[i][0], 10) || 0,
                        date: parseInt(rows[i][2], 10) || 0,
                        style: rows[i][3].trim()
                    });
                }
                top40Cache = tracks;
                callback(null, top40Cache);
            }, true);
        };
    }

    function loadTop40Page() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        loadTop40()(function (error, tracks) {
            if (currentPage !== 'top40') {
                return;
            }
            if (error) {
                target.innerHTML = '<div class="notice notice-error">Could not load the Top 40 chart.</div>';
                return;
            }
            renderTop40(target, tracks);
        });
    }

    function isNewTop40Track(addedAt, now) {
        if (addedAt <= 0 || addedAt > now) {
            return false;
        }
        var expires = new Date(addedAt * 1000);
        var dayAdded = expires.getUTCDate();
        expires.setUTCMonth(expires.getUTCMonth() + 4, 1);
        var lastDay = new Date(Date.UTC(expires.getUTCFullYear(), expires.getUTCMonth() + 1, 0)).getUTCDate();
        expires.setUTCDate(Math.min(dayAdded, lastDay));
        return now * 1000 <= expires.getTime();
    }

    function renderTop40(target, tracks) {
        var showAddedDate = !!getToken() && !!getUserName() && getUserLevel() === 1;
        var now = Math.floor(Date.now() / 1000);
        var html = '<div class="chart-list">';
        for (var i = 0; i < tracks.length; i++) {
            var track = tracks[i];
            var isNew = isNewTop40Track(track.date, now);
            var rank = i + 1;
            var tier = rank <= 10 ? 'chart-tier-one' : (rank <= 26 ? 'chart-tier-two' : 'chart-tier-three');
            var audioUrl = legacyUrl('mp3_lradio/main/base/' +
                encodeURIComponent(track.style || 'trance') + '/' + encodeURIComponent(track.name));
            if (rank <= 3) {
                tier += ' chart-podium';
            } else if (rank <= 10) {
                tier += ' chart-top-ten';
            }
            html += '<article class="chart-row ' + tier + '" data-chart-row data-chart-url="' + escapeHtml(audioUrl) + '">' +
                '<div class="chart-row-main is-link-row">' +
                '<span class="chart-rank">' + ('0' + rank).slice(-2) + '</span>' +
                '<a class="track-page-link" data-page="track" href="' + escapeHtml(trackPath(track.name)) + '" aria-label="Open track page"><div class="track-artwork-thumb chart-artwork-thumb"><img data-top40-artwork="' +
                escapeHtml(track.name) + '" src="' + escapeHtml(rootUrl('assets/img/lugaradio_white.jpg')) +
                '" alt="" loading="lazy"></div></a>' +
                '<div class="chart-track"><strong><a class="track-page-link" data-page="track" href="' + escapeHtml(trackPath(track.name)) + '">' + escapeHtml(track.name.replace(/\.mp3$/i, '')) +
                '</a></strong><div class="chart-track-labels">' +
                (isNew ? '<span class="chart-new-badge" title="Recently added to the catalogue">NEW</span>' : '') +
                trackStyleBadge(track.style || 'Dance') +
                (showAddedDate ? '<span class="chart-added-date">Added ' + escapeHtml(formatDate(track.date)) + '</span>' : '') + '</div></div>' +
                '<div class="chart-actions track-list-actions">' + trackActionsToggleMarkup('chart-actions-' + rank, track.name) +
                '<div class="track-action-list" id="chart-actions-' + rank + '" role="group" aria-label="Track actions">' +
                '<button class="icon-action chart-play-button" type="button" data-action="play-chart-audio" data-url="' +
                escapeHtml(audioUrl) + '" data-title="' + escapeHtml(track.name) +
                '" aria-label="Play ' + escapeHtml(track.name) + '" title="Play">▶</button>' +
                '<button class="icon-action" type="button" data-action="like-track" data-track="' +
                escapeHtml(track.name) + '" aria-label="Like ' + escapeHtml(track.name) + '" title="Like">♥</button>' +
                '<button class="icon-action dislike-button" type="button" data-action="dislike-track" data-track="' +
                escapeHtml(track.name) + '" aria-label="Dislike ' + escapeHtml(track.name) + '" title="Dislike">' + dislikeIconMarkup() + '</button>' +
                '<button class="icon-action" type="button" data-action="add-track" data-track="' +
                escapeHtml(track.name) + '" aria-label="Add to playlist" title="Add to playlist">＋</button>' +
                '<button class="icon-action" type="button" data-action="propose-cover" data-track="' + escapeHtml(track.name) + '" aria-label="Propose cover" title="Propose cover">🖼</button>' +
                shareButtonMarkup(trackPath(track.name), track.name.replace(/\.mp3$/i, ''), 'icon-action', rank) +
                '</div></div></div>' +
                renderChartPlayerMarkup(track.name, track.style) +
                '</article>';
        }
        html += '</div>';
        target.innerHTML = html;
        var waveImages = target.querySelectorAll('.chart-wave-image');
        for (var waveIndex = 0; waveIndex < waveImages.length; waveIndex++) {
            (function (image) {
                var box = image.parentNode;
                image.onload = function () {
                    box.classList.add('has-image');
                };
                image.onerror = function () {
                    box.classList.remove('has-image');
                    if (image.parentNode) {
                        image.parentNode.removeChild(image);
                    }
                };
                if (image.complete && image.naturalWidth > 0) {
                    box.classList.add('has-image');
                }
            }(waveImages[waveIndex]));
        }
        var artworkImages = target.querySelectorAll('[data-top40-artwork]');
        for (var imageIndex = 0; imageIndex < artworkImages.length; imageIndex++) {
            (function (image) {
                var artworkTrack = parseTrackName(image.getAttribute('data-top40-artwork'));
                resolveTrackArtwork(artworkTrack, function (source) {
                    if (document.documentElement.contains(image)) {
                        setArtworkSource(image, source);
                    }
                });
            }(artworkImages[imageIndex]));
        }
    }

    function renderChartPlayerMarkup(trackName, style) {
        var seed = 0;
        var bars = '';
        var i;
        var waveUrl = playlistWaveUrl({ name: trackName, style: style || '' });
        var waveImage = waveUrl ? '<img class="chart-wave-image" src="' + escapeHtml(waveUrl) + '" alt="" draggable="false">' : '';
        for (i = 0; i < trackName.length; i++) {
            seed = (seed * 31 + trackName.charCodeAt(i)) >>> 0;
        }
        for (i = 0; i < 72; i++) {
            seed = (seed * 1664525 + 1013904223) >>> 0;
            bars += '<span style="height:' + (18 + seed % 76) + '%"></span>';
        }
        return '<div class="chart-row-player" hidden><div class="chart-waveform">' + waveImage + '<div class="chart-wave-bars" aria-hidden="true">' +
            bars + '</div><span class="chart-wave-progress" aria-hidden="true"></span><input class="chart-seek" type="range" min="0" max="1000" step="1" value="0" aria-label="Seek through track" disabled></div>' +
            '<div class="chart-player-times"><span class="chart-current-time">0:00</span><span class="chart-duration">--:--</span></div></div>';
    }

    function updateChartPlayer() {
        var audio = document.getElementById('radio-audio');
        if (!audio || !activeChartTrack || !activeChartTrack.row) {
            return;
        }
        var player = activeChartTrack.row.querySelector('.chart-row-player');
        if (!player) {
            return;
        }
        var matchesTrack = window.LRadioPlayer && !window.LRadioPlayer.isRadioSource() &&
            audio.currentSrc === new URL(activeChartTrack.url, window.location.href).href;
        var duration = matchesTrack ? audio.duration : NaN;
        var hasDuration = isFinite(duration) && duration > 0;
        var currentSeconds = matchesTrack ? audio.currentTime : 0;
        var progress = hasDuration ? Math.max(0, Math.min(1, currentSeconds / duration)) : 0;
        var seek = player.querySelector('.chart-seek');
        var waveform = player.querySelector('.chart-waveform');
        var waveformProgress = player.querySelector('.chart-wave-progress');
        var currentTime = player.querySelector('.chart-current-time');
        var durationLabel = player.querySelector('.chart-duration');
        var toggle = activeChartTrack.row.querySelector('.chart-play-button');
        var isPlaying = matchesTrack && !audio.paused;
        player.hidden = !isPlaying && !activeChartTrack.row.classList.contains('chart-row-pinned');
        if (seek) {
            seek.disabled = !hasDuration;
            seek.value = String(Math.round(progress * 1000));
        }
        if (waveform) {
            waveform.style.setProperty('--playback-progress', (progress * 100) + '%');
        }
        if (waveformProgress) {
            waveformProgress.style.width = (progress * 100) + '%';
        }
        if (currentTime) {
            currentTime.textContent = formatAudioClock(currentSeconds);
        }
        if (durationLabel) {
            durationLabel.textContent = hasDuration ? formatAudioClock(duration) : '--:--';
        }
        if (toggle) {
            if (toggle.getAttribute('data-label')) {
                toggle.textContent = isPlaying ? 'Ⅱ Pause' : '▶ ' + toggle.getAttribute('data-label');
            } else {
                toggle.textContent = isPlaying ? 'Ⅱ' : '▶';
            }
            toggle.setAttribute('aria-label', isPlaying ? 'Pause ' + activeChartTrack.title : 'Play ' + activeChartTrack.title);
            toggle.setAttribute('title', isPlaying ? 'Pause' : 'Play');
        }
    }

    function playChartAudio(element) {
        var row = element.closest('[data-chart-row]');
        var url = element.getAttribute('data-url');
        var title = element.getAttribute('data-title') || 'LUGA RADIO track';
        if (!row || !url) {
            showToast('The track player is not available.');
            return;
        }
        if (activeChartTrack && activeChartTrack.url === url &&
                window.LRadioPlayer && !window.LRadioPlayer.isRadioSource()) {
            var audio = document.getElementById('radio-audio');
            if (audio && !audio.paused) {
                audio.pause();
            } else if (audio) {
                audio.play().then(null, function () {
                    showToast('The track could not be played. Please try again.');
                });
            }
            updateChartPlayer();
            return;
        }
        if (activeChartTrack && activeChartTrack.row) {
            var previousPlayer = activeChartTrack.row.querySelector('.chart-row-player');
            if (previousPlayer && !activeChartTrack.row.classList.contains('chart-row-pinned')) {
                previousPlayer.hidden = true;
            }
        }
        activeChartTrack = { url: url, row: row, title: title };
        var player = row.querySelector('.chart-row-player');
        if (player) {
            player.hidden = false;
        }
        playAudio(url, title);
        updateChartPlayer();
    }

    function handleChartAudioEnded() {
        var audio = document.getElementById('radio-audio');
        if (!audio || !activeChartTrack || !activeChartTrack.row || !document.documentElement.contains(activeChartTrack.row)) {
            return;
        }
        if (audio.currentSrc !== new URL(activeChartTrack.url, window.location.href).href) {
            return;
        }
        var next = activeChartTrack.row.nextElementSibling;
        while (next && !next.hasAttribute('data-chart-row')) {
            next = next.nextElementSibling;
        }
        var button = next ? next.querySelector('.chart-play-button') : null;
        if (button) {
            playChartAudio(button);
            if (next.scrollIntoView) {
                next.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        } else {
            updateChartPlayer();
        }
    }

    function getToken() {
        try {
            return localStorage.getItem('lradio_token') || '';
        } catch (error) {
            return '';
        }
    }

    function verifyPlaylistSession(token, callback) {
        requestJson('GET', apiRoute('ping'), null, token, function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.user) {
                callback(new Error('The saved account session could not be verified.'));
                return;
            }
            callback(null, String(data.user));
        });
    }

    function getUserName() {
        try {
            return localStorage.getItem('lradio_user') || '';
        } catch (error) {
            return '';
        }
    }

    function getUserLevel() {
        try {
            return parseInt(localStorage.getItem('lradio_level') || '0', 10) || 0;
        } catch (error) {
            return 0;
        }
    }

    function saveLogin(data, username) {
        try {
            localStorage.setItem('lradio_token', data.token);
            localStorage.setItem('lradio_user', username);
            localStorage.setItem('lradio_level', String(data.level || 0));
        } catch (error) {
            return false;
        }
        updateNavigation(currentPage);
        return true;
    }

    function apiRoute(route, query) {
        var url = legacyUrl('api/api.php?r=' + encodeURIComponent(route));
        if (query) {
            url += '&' + query;
        }
        return url;
    }

    function defaultPlaylistNameUrl() {
        return rootUrl('profile.php?action=default_playlist_name');
    }

    function readDefaultPlaylistName(token, callback) {
        requestJson('GET', defaultPlaylistNameUrl(), null, token, function (status, data) {
            callback(status === 200 && data && typeof data.name === 'string' ? data.name : '');
        });
    }

    function readPlaylistCollection(token, callback) {
        requestJson('GET', apiRoute('playlists'), null, token, function (status, data) {
            if (status !== 200 || !data || !Array.isArray(data.playlists)) {
                callback(status, null);
                return;
            }
            var defaultPlaylist = data.playlists.find(function (list) { return list.id === data.default_id; }) ||
                data.playlists.find(function (list) { return list.is_default; });
            if (!defaultPlaylist) {
                callback(status, data);
                return;
            }
            readDefaultPlaylistName(token, function (name) {
                defaultPlaylist.name = name || defaultPlaylist.name;
                callback(status, data);
            });
        });
    }

    function loadPlaylistsPage(preferredId) {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        var headingActions = document.getElementById('playlist-heading-actions');
        if (headingActions) {
            headingActions.innerHTML = '';
        }
        var thisRequest = ++playlistListRequest;
        var token = getToken();
        if (!token) {
            renderPlaylistLogin(target, '');
            return;
        }
        renderPlaylistManager(target, null);
        var expectedUser = getUserName();
        function isCurrent() {
            return currentPage === 'playlists' && document.getElementById('route-content') === target &&
                thisRequest === playlistListRequest && getToken() === token;
        }
        verifyPlaylistSession(token, function (identityError, actualUser) {
            if (!isCurrent()) {
                return;
            }
            if (identityError) {
                clearLogin();
                updateNavigation(currentPage);
                renderPlaylistLogin(target, 'Your saved sign-in could not be verified. Please sign in again.');
                return;
            }
            if (expectedUser && expectedUser.toLowerCase() !== actualUser.toLowerCase()) {
                clearLogin();
                updateNavigation(currentPage);
                renderPlaylistLogin(target, 'This session belongs to ' + actualUser + ', not ' + expectedUser + '. Please sign in again.');
                return;
            }
            readPlaylistCollection(token, function (status, data) {
                if (!isCurrent()) {
                    return;
                }
                if (status === 401) {
                    clearLogin();
                    updateNavigation(currentPage);
                    renderPlaylistLogin(target, 'Your session expired. Please sign in again.');
                    return;
                }
                if (!data) {
                    target.innerHTML = '<div class="notice notice-error">Could not load playlists. Please try again.</div>';
                    return;
                }
                renderPlaylistManager(target, data.playlists, data.default_id, preferredId);
            });
        });
    }

    function loadAccountPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        var token = getToken();
        if (!token) {
            renderPlaylistLogin(target, 'Sign in to open your user menu.');
            return;
        }

        target.innerHTML = '<div class="loading-state"><span class="loading-spinner"></span><span>Checking your account…</span></div>';
        requestJson('GET', rootUrl('profile.php'), null, token, function (status, data) {
            if (currentPage !== 'account') {
                return;
            }
            if (status === 401) {
                clearLogin();
                updateNavigation(currentPage);
                renderPlaylistLogin(target, 'Your session expired. Please sign in again.');
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.username) {
                target.innerHTML = '<div class="notice notice-error">Your account could not be verified. Please try again.</div>';
                return;
            }
            try {
                localStorage.setItem('lradio_level', String(data.level || 0));
            } catch (error) {
                showToast('Account role could not be stored in this browser.');
            }
            updateNavigation(currentPage);
            renderAccountPage(target, data);
        });
    }

    function renderAccountPage(target, profile) {
        var username = profile.username || '';
        var level = parseInt(profile.level, 10) || 0;
        var role = level === 1 ? 'Admin' : (level === 2 ? 'Resident DJ' : 'User');

        var avatarMarkup = profile.avatar_url ?
            '<img id="profile-avatar-preview" class="profile-avatar-image" src="' + escapeHtml(legacyUrl(profile.avatar_url.replace(/^\/+/, ''))) + '" alt="Profile avatar">' :
            '<span class="account-profile-avatar" id="profile-avatar-initial" aria-hidden="true">' + escapeHtml(username.charAt(0).toUpperCase() || 'L') + '</span>';
        var editorAvatarMarkup = profile.avatar_url ?
            '<img class="profile-avatar-image profile-avatar-editor-image" src="' + escapeHtml(legacyUrl(profile.avatar_url.replace(/^\/+/, ''))) + '" alt="Current profile avatar">' :
            '<span class="account-profile-avatar profile-avatar-editor-image" aria-hidden="true">' + escapeHtml(username.charAt(0).toUpperCase() || 'L') + '</span>';
        var html = '<section class="account-overview content-card"><div id="profile-avatar-display">' +
            avatarMarkup + '</div><div class="account-profile-copy"><p class="eyebrow">LUGA RADIO ACCOUNT</p><h2>' +
            escapeHtml(username) + '</h2><p>Role: <strong>' + role + '</strong></p></div><button class="account-signout-button" type="button" data-action="playlist-logout" aria-label="Sign out" title="Sign out"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><path d="m16 17 5-5-5-5"></path><path d="M21 12H9"></path></svg></button></section>';

        html += '<section class="content-card account-edit-card"><div class="section-heading"><div><p class="eyebrow">YOUR PROFILE</p><h2>Edit account details</h2></div></div>' +
            '<form id="account-profile-form" class="account-profile-form" novalidate><div class="profile-avatar-editor">' +
            '<div class="profile-avatar-current">' + editorAvatarMarkup + '</div>' +
            '<button class="secondary-button avatar-change-button" type="button" data-action="show-avatar-file">Change photo</button>' +
            '<div id="avatar-upload-options" hidden><label class="profile-file-label" id="avatar-file-picker">Choose a photo from your device<input id="avatar-file" type="file" accept="image/jpeg,image/png,image/gif"></label>' +
            '<p class="profile-help">JPEG, PNG or GIF. Images are cropped square and saved as a compressed 512 × 512 photo.</p></div>' +
            '<p class="form-status" id="avatar-upload-status" role="status"></p>' +
            '<div class="avatar-crop-controls" id="avatar-crop-controls" hidden><canvas id="avatar-crop-canvas" width="512" height="512" aria-label="Drag to position your square avatar crop"></canvas>' +
            '<label class="avatar-zoom-label">Zoom<input id="avatar-zoom" type="range" min="1" max="3" step="0.01" value="1"></label>' +
            '<button class="primary-button" type="button" data-action="save-avatar">Save cropped photo</button></div></div>' +
            '<div class="account-fields"><label>Username<input name="username" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9_]+" value="' + escapeHtml(username) + '" required><small class="profile-help">3–30 letters, numbers or underscores. Your playlists, comments and account history stay linked.</small></label>' +
            '<label>Email<input name="email" type="email" autocomplete="email" maxlength="254" value="' + escapeHtml(profile.email || '') + '"></label>' +
            '<label>Country<span class="country-select-wrap"><span class="country-flag-preview" id="country-flag-preview" aria-hidden="true"><img id="country-flag-image" alt=""><span id="country-flag-fallback"></span></span><select name="country" id="account-country"></select></span></label>' +
            '<label>New password <span class="optional-label">(leave blank to keep current)</span><input name="new_password" type="password" autocomplete="new-password" minlength="8" maxlength="128"></label>' +
            '<label>Confirm new password<input name="new_password_confirm" type="password" autocomplete="new-password" minlength="8" maxlength="128"></label>' +
            '<label id="current-password-field" hidden>Current password<input name="current_password" type="password" autocomplete="current-password"></label>' +
            '<button class="primary-button" type="submit">Save account changes</button><p class="form-status" id="account-profile-status" role="status"></p></div></form></section>';

        html += '<section class="content-card account-delete-card" id="account-delete-card" hidden><div class="section-heading"><div><p class="eyebrow">ACCOUNT REMOVAL</p><h2>Delete your account</h2></div></div>' +
            '<p class="account-delete-copy">This permanently removes your account, profile photo, saved playlists, chat messages and track comments. Your votes will no longer be linked to your account. You will be signed out on all devices.</p>' +
            '<form id="account-delete-form" class="account-delete-form" novalidate>' +
            '<label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>' +
            '<label>Type <strong>DELETE</strong> to confirm<input name="confirmation" type="text" autocomplete="off" required></label>' +
            '<button class="account-delete-button" type="submit">Permanently delete account</button>' +
            '<p class="form-status" id="account-delete-status" role="status" aria-live="polite"></p></form></section>';

        target.innerHTML = html;
        populateCountrySelect(document.getElementById('account-country'), profile.country || '');
        bindCountryFlagPreview();
        bindAvatarCropControls();
    }

    function adminToolsRequest(method, section, payload, callback) {
        var url = rootUrl('admin_tools.php');
        if (section) {
            url += '?section=' + encodeURIComponent(section);
        }
        requestJson(method, url, payload ? JSON.stringify(payload) : null, getToken(), callback);
    }

    function adminGuestSeen() {
        try {
            return JSON.parse(localStorage.getItem('lradio_admin_guest_seen_' + getUserName()) || '[]') || [];
        } catch (error) {
            return [];
        }
    }

    function computeAdminGuestNew() {
        var seen = adminGuestSeen();
        var count = 0;
        for (var i = 0; i < adminNotify.guestIds.length; i++) {
            if (seen.indexOf(adminNotify.guestIds[i]) === -1) {
                count++;
            }
        }
        return count;
    }

    function markAdminGuestSeen(id) {
        var seen = adminGuestSeen();
        if (seen.indexOf(id) === -1) {
            seen.push(id);
            try {
                localStorage.setItem('lradio_admin_guest_seen_' + getUserName(), JSON.stringify(seen.slice(-500)));
            } catch (error) {}
        }
        adminNotify.guest = computeAdminGuestNew();
        applyAdminNotifyBadges();
    }

    function adminChatSeenKey() {
        return 'lradio_admin_chat_seen_' + getUserName();
    }

    function computeAdminChatNew() {
        var tail = adminNotify.tail;
        var seen = '';
        try {
            seen = localStorage.getItem(adminChatSeenKey()) || '';
        } catch (error) {
            seen = '';
        }
        if (!tail.length) {
            return 0;
        }
        if (!seen) {
            try {
                localStorage.setItem(adminChatSeenKey(), tail[tail.length - 1].sig);
            } catch (error) {}
            return 0;
        }
        var start = 0;
        for (var i = tail.length - 1; i >= 0; i--) {
            if (tail[i].sig === seen) {
                start = i + 1;
                break;
            }
        }
        var count = 0;
        for (var j = start; j < tail.length; j++) {
            if (tail[j].username !== getUserName()) {
                count++;
            }
        }
        return count;
    }

    function markAdminChatSeen() {
        var tail = adminNotify.tail;
        if (tail.length) {
            try {
                localStorage.setItem(adminChatSeenKey(), tail[tail.length - 1].sig);
            } catch (error) {}
        }
        adminNotify.chat = 0;
        applyAdminNotifyBadges();
    }

    function setBadge(element, count) {
        if (!element) {
            return;
        }
        var badge = element.querySelector('.admin-notify-badge');
        if (!count) {
            if (badge) {
                badge.parentNode.removeChild(badge);
            }
            return;
        }
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'admin-notify-badge';
            element.appendChild(badge);
        }
        badge.textContent = count > 99 ? '99+' : String(count);
    }

    function applyAdminNotifyBadges() {
        var total = adminNotify.guest + adminNotify.chat;
        setBadge(document.getElementById('account-navigation-link'), total);
        var chatButton = document.querySelector('[data-admin-section="chat"]');
        setBadge(chatButton, adminNotify.chat);
        setBadge(document.querySelector('[data-admin-section="guest_submissions"]'), adminNotify.guest);
        var messagingGroup = chatButton && chatButton.closest ? chatButton.closest('.user-pill-group') : null;
        var messagingSummary = messagingGroup ? messagingGroup.querySelector('summary') : null;
        if (messagingSummary) {
            setBadge(messagingSummary, adminNotify.chat);
            messagingSummary.classList.toggle('has-notification', adminNotify.chat > 0);
        }
        var link = document.getElementById('account-navigation-link');
        if (link) {
            var base = 'User menu: ' + getUserName();
            link.setAttribute('aria-label', total ? base + ', ' + total + ' new' : base);
            var parts = [];
            if (adminNotify.guest) {
                parts.push(adminNotify.guest + ' new Guest DJ submission' + (adminNotify.guest > 1 ? 's' : ''));
            }
            if (adminNotify.chat) {
                parts.push(adminNotify.chat + ' new chat message' + (adminNotify.chat > 1 ? 's' : ''));
            }
            if (parts.length) {
                link.setAttribute('title', parts.join(', '));
            } else {
                link.removeAttribute('title');
            }
        }
    }

    function refreshAdminNotifications() {
        if (getUserLevel() !== 1 || !getToken()) {
            return;
        }
        adminToolsRequest('GET', 'notify', null, function (status, data) {
            if (status !== 200 || !data || !data.ok) {
                return;
            }
            adminNotify.guestIds = data.guest_ids || [];
            adminNotify.guest = computeAdminGuestNew();
            adminNotify.tail = data.chat_tail || [];
            var panel = document.getElementById('global-admin-panel');
            var chatOpen = panel && !panel.hidden && panel.querySelector('.admin-chat-row');
            if (chatOpen) {
                markAdminChatSeen();
                return;
            }
            adminNotify.chat = computeAdminChatNew();
            applyAdminNotifyBadges();
        });
    }

    function startAdminNotifications() {
        if (adminNotify.timer) {
            return;
        }
        adminNotify.timer = window.setInterval(refreshAdminNotifications, 60000);
    }

    function isAdminSectionCurrent(panel, requestId) {
        return panel.isConnected && !panel.hidden && requestId === adminSectionRequest;
    }

    function openAdminSection(section) {
        var level = getUserLevel();
        if (level !== 1 && !(level === 2 && (section === 'resident' || section === 'listeners' || section === 'mix_upload'))) {
            showToast('This section is restricted to Admin accounts.');
            return;
        }
        if (section === 'chat') {
            markAdminChatSeen();
        }
        var panel = document.getElementById('global-admin-panel');
        var pageContent = document.getElementById('route-content');
        if (!panel) {
            return;
        }
        var scan = section === 'track-scan' || section === 'podcast-scan';
        if (scan) {
            var label = section === 'track-scan' ? 'track base' : 'podcast base';
            var extra = section === 'track-scan' ? ' and tracks whose file is gone are flagged inactive' : '';
            if (!window.confirm('Rescan the ' + label + '? Existing catalog entries are preserved' + extra + '.')) {
                return;
            }
        }
        var requestId = ++adminSectionRequest;
        panel.setAttribute('data-admin-section', section);
        panel.hidden = false;
        panel.className = 'content-card admin-panel';
        if (pageContent) {
            pageContent.hidden = true;
        }
        panel.innerHTML = '<div class="loading-state"><span class="loading-spinner"></span><span>Loading administration tools…</span></div>';
        updateAccountMenuSelection();
        if (level === 1) {
            updateAdminNotifications();
        }
        if (section === 'resident') {
            loadResidentPanel(panel, requestId);
            return;
        }
        if (section === 'mix_upload') {
            loadMixUploadPanel(panel, requestId);
            return;
        }

        if (scan) {
            adminToolsRequest('POST', '', {
                action: section === 'track-scan' ? 'scan_tracks' : 'scan_podcasts'
            }, function (status, data) {
                var ok = status >= 200 && status < 300 && data && data.ok;
                if (ok && section === 'podcast-scan') {
                    podcastCache = null;
                    delete feedCache[legacyUrl('data/main.txt')];
                }
                if (isAdminSectionCurrent(panel, requestId)) {
                    if (!ok) {
                        renderAdminPanelMessage(panel, 'The audio catalog could not be rescanned. Check that the server data directories are available and writable.', true);
                        return;
                    }
                    var marked = Array.isArray(data.inactive) ? data.inactive : [];
                    var message = 'Scan complete. Added ' + (parseInt(data.added, 10) || 0) + ' new file(s).';
                    if (section === 'track-scan') {
                        message += ' Flagged inactive: ' + marked.length + '.';
                        if (parseInt(data.reactivated, 10)) {
                            message += ' Reactivated: ' + (parseInt(data.reactivated, 10) || 0) + '.';
                        }
                    } else {
                        // Deleted mixes stay in the archive with their likes; they are only hidden.
                        message += ' Hidden (file removed): ' + (parseInt(data.removed, 10) || 0) + '.';
                        if (parseInt(data.reactivated, 10)) {
                            message += ' Restored: ' + (parseInt(data.reactivated, 10) || 0) + '.';
                        }
                    }
                    renderAdminPanelMessage(panel, message, false, marked, 'Marked inactive');
                }
            });
            return;
        }

        if (section === 'comments') {
            loadAdminComments(panel);
            return;
        }

        if (section === 'tracks') {
            loadAdminTracks(panel);
            return;
        }

        if (section === 'track_upload') {
            loadTrackUploadPanel(panel);
            return;
        }

        if (section === 'geo') {
            loadAdminGeo(panel);
            return;
        }

        if (section === 'live') {
            loadAdminLive(panel);
            return;
        }

        if (section === 'mailer') {
            renderAdminMailer(panel);
            return;
        }

        if (section === 'covers') {
            renderAdminCovers(panel);
            return;
        }

        if (section === 'cover_proposals') {
            renderAdminCoverProposals(panel);
            return;
        }

        if (section === 'cover_finder') {
            renderAdminCoverFinder(panel);
            return;
        }

        if (section === 'guest_submissions') {
            gdjState = { panel: panel, id: '', filters: {} };
            panel.className = 'content-card admin-panel gdj-admin-panel';
            loadGuestAdminList();
            return;
        }

        if (section === 'track_battles') {
            adminToolsRequest('GET', section, null, function (status, data) {
                if (!isAdminSectionCurrent(panel, requestId)) {
                    return;
                }
                if (status < 200 || status >= 300 || !data || !data.ok) {
                    renderAdminPanelMessage(panel, getAdminErrorMessage(data, status), true);
                    return;
                }
                renderAdminTrackBattles(panel, data);
            });
            return;
        }

        if (section === 'listeners') {
            requestJson('GET', rootUrl('admin_stats.php?days=14'), null, getToken(), function (status, data) {
                if (!isAdminSectionCurrent(panel, requestId)) {
                    return;
                }
                var residentView = level === 2;
                if (status < 200 || status >= 300 || !data || !data.daily) {
                    var listenerError = 'Listener statistics are temporarily unavailable' + (data && data.error ? ' (' + data.error + ')' : status ? ' (HTTP ' + status + ')' : '') + '.';
                    if (residentView) {
                        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">RESIDENT DJ</p><h2>Listeners</h2></div></div>' +
                            '<div class="notice notice-error">' + escapeHtml(listenerError) + '</div>';
                    } else {
                        renderAdminPanelMessage(panel, listenerError, true);
                    }
                    return;
                }
                panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">' + (residentView ? 'RESIDENT DJ' : 'ADMINISTRATION') + '</p><h2>Listeners</h2></div></div><div id="admin-listener-stats"></div>';
                renderAdminStats(document.getElementById('admin-listener-stats'), data);
            });
            return;
        }

        adminToolsRequest('GET', section, null, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(panel, getAdminErrorMessage(data, status), true);
                return;
            }
            if (section === 'users') {
                renderAdminUsers(panel, data.users || [], data.shows || []);
            } else if (section === 'schedule') {
                renderAdminSchedule(panel, data.shows || []);
            } else if (section === 'chat') {
                renderAdminChat(panel, data.messages || []);
            } else if (section === 'ip') {
                renderAdminIp(panel, data.streams || []);
            } else {
                renderAdminPanelMessage(panel, 'This administration section is not available.', true);
            }
        });
    }

    var gdjState = null;
    var GDJ_SOCIALS = [['instagram', 'Instagram'], ['facebook', 'Facebook'], ['soundcloud', 'SoundCloud'], ['mixcloud', 'Mixcloud'], ['youtube', 'YouTube'], ['other', 'Other']];
    var GDJ_ERRORS = {
        invalid_status: 'This status change is not allowed.',
        unpublish_first: 'Unpublish the mix before changing its status.',
        approve_first: 'Approve the submission first.',
        profile_required: 'Create and publish the DJ profile first.',
        audio_not_confirmed: 'The audio URL must be https and both confirmations must be checked.',
        image_unavailable: 'The submission has no usable image.',
        invalid_email: 'The email address is invalid.',
        invalid_submission: 'Check the required fields, genre, duration and mix link.',
        invalid_profile: 'The DJ name is required.',
        invalid_mix: 'Check the mix title, genre and duration.',
        invalid_external_url: 'The external link must be a valid http(s) URL.',
        empty_note: 'The note is empty.',
        storage_failed: 'The data could not be saved. Check that data/guest_dj is writable.'
    };

    function gdjValue(name) {
        var node = gdjState.panel.querySelector('[name="' + name + '"]');
        if (!node) {
            return '';
        }
        return node.type === 'checkbox' ? node.checked : node.value;
    }

    function gdjDate(timestamp) {
        return timestamp ? new Date(timestamp * 1000).toISOString().replace('T', ' ').slice(0, 16) : '';
    }

    function gdjHeading(title, backAction) {
        return '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>' + title + '</h2></div>' +
            (backAction ? '<div class="gdj-admin-head-actions"><button class="text-action" type="button" data-action="' + backAction + '">← List</button></div>' : '') + '</div>';
    }

    function loadGuestAdminList() {
        var panel = gdjState.panel;
        var requestId = adminSectionRequest;
        var filters = gdjState.filters;
        var query = '';
        ['status', 'genre', 'from', 'to', 'q'].forEach(function (key) {
            if (filters[key]) {
                query += '&' + key + '=' + encodeURIComponent(filters[key]);
            }
        });
        requestJson('GET', rootUrl('admin_tools.php?section=guest_submissions' + query), null, getToken(), function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(gdjState.panel, getAdminErrorMessage(data, status), true);
                return;
            }
            renderGuestAdminList(data);
        });
    }

    function renderGuestAdminList(data) {
        var filters = gdjState.filters;
        var html = gdjHeading('Guest DJ Submissions', '') + '<div class="gdj-admin-filters">' +
            '<select name="f_status"><option value="">All statuses</option>';
        Object.keys(data.statuses).forEach(function (key) {
            html += '<option value="' + key + '"' + (filters.status === key ? ' selected' : '') + '>' + escapeHtml(data.statuses[key]) + ' (' + (data.counts[key] || 0) + ')</option>';
        });
        html += '</select><select name="f_genre"><option value="">All genres</option>';
        data.genres.forEach(function (genre) {
            html += '<option' + (filters.genre === genre ? ' selected' : '') + '>' + escapeHtml(genre) + '</option>';
        });
        html += '</select><input type="date" name="f_from" value="' + escapeHtml(filters.from || '') + '" aria-label="From date">' +
            '<input type="date" name="f_to" value="' + escapeHtml(filters.to || '') + '" aria-label="To date">' +
            '<input type="search" name="f_q" placeholder="DJ or mix title" value="' + escapeHtml(filters.q || '') + '">' +
            '<button class="primary-button" type="button" data-action="gdj-filter">Filter</button></div><div class="admin-record-list">';
        if (!data.items.length) {
            html += '<p>No submissions found.</p>';
        }
        data.items.forEach(function (item) {
            html += '<button class="gdj-admin-row" type="button" data-action="gdj-open" data-id="' + escapeHtml(item.id) + '">' +
                '<span class="gdj-status gdj-status-' + escapeHtml(item.status) + '">' + escapeHtml(data.statuses[item.status] || item.status) + '</span>' +
                '<strong>' + escapeHtml(item.name) + '</strong><span>' + escapeHtml(item.title) + '</span><small>' + escapeHtml(item.genre) + ' · ' + escapeHtml(gdjDate(item.created)) + '</small></button>';
        });
        gdjState.panel.innerHTML = html + '</div>';
    }

    function openGuestSubmission(id) {
        var panel = gdjState.panel;
        var requestId = adminSectionRequest;
        gdjState.id = id;
        markAdminGuestSeen(id);
        requestJson('GET', rootUrl('admin_tools.php?section=guest_submission&id=' + encodeURIComponent(id)), null, getToken(), function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(gdjState.panel, getAdminErrorMessage(data, status), true);
                return;
            }
            renderGuestDetail(data);
        });
    }

    function gdjInput(label, name, value, type) {
        return '<label>' + label + '<input type="' + (type || 'text') + '" name="' + name + '" value="' + escapeHtml(value || '') + '"></label>';
    }

    function gdjCheck(label, name, checked) {
        return '<label class="gdj-check"><input type="checkbox" name="' + name + '"' + (checked ? ' checked' : '') + '><span>' + label + '</span></label>';
    }

    function renderGuestDetail(data) {
        var sub = data.submission;
        var dj = data.dj;
        var mix = data.mix;
        var html = gdjHeading(escapeHtml(sub.name) + ' — ' + escapeHtml(sub.title), 'gdj-back') +
            '<div class="gdj-admin-detail"><p><span class="gdj-status gdj-status-' + escapeHtml(sub.status) + '">' + escapeHtml(data.statuses[sub.status] || sub.status) +
            '</span> Received ' + escapeHtml(gdjDate(sub.created)) + ' · ID ' + escapeHtml(sub.id) + '</p>';
        html += '<div class="gdj-admin-buttons">';
        [['pending', 'Pending'], ['review', 'Under Review'], ['approved', 'Approve'], ['rejected', 'Reject']].forEach(function (item) {
            html += '<button class="' + (sub.status === item[0] ? 'primary-button' : 'text-action') + '" type="button" data-action="gdj-status" data-status="' + item[0] + '">' + item[1] + '</button>';
        });
        html += '<a class="text-action" target="_blank" rel="noopener noreferrer nofollow" href="' + escapeHtml(sub.mix_url) + '">Open mix link ↗</a>';
        if (sub.status === 'approved' || sub.status === 'rejected') {
            var tpl = data.mail[sub.status];
            html += '<a class="text-action" href="mailto:' + escapeHtml(sub.email) + '?subject=' + encodeURIComponent(tpl.subject) + '&body=' + encodeURIComponent(tpl.body) + '">Email template</a>';
        }
        html += '</div>';
        if (data.image_data) {
            html += '<img class="gdj-admin-image" src="' + data.image_data + '" alt="Submitted artwork">';
        }
        html += '<h3>Submission</h3><div class="gdj-admin-form">' + gdjInput('DJ name', 'name', sub.name) + gdjInput('Email (private)', 'email', sub.email, 'email') +
            gdjInput('Country', 'country', sub.country) + gdjInput('Mix title', 'title', sub.title) +
            '<label>Genre<select name="genre">';
        data.genres.forEach(function (genre) {
            html += '<option' + (sub.genre === genre ? ' selected' : '') + '>' + escapeHtml(genre) + '</option>';
        });
        html += '</select></label>' + gdjInput('Duration (min)', 'duration', sub.duration) + gdjInput('Mix URL', 'mix_url', sub.mix_url, 'url') +
            '<label>Description<textarea name="description" rows="3">' + escapeHtml(sub.description) + '</textarea></label>' +
            '<label>Tracklist<textarea name="tracklist" rows="5">' + escapeHtml(sub.tracklist) + '</textarea></label>';
        GDJ_SOCIALS.forEach(function (item) {
            html += gdjInput(item[1], 'social_' + item[0], (sub.socials || {})[item[0]], 'url');
        });
        html += '<button class="primary-button" type="button" data-action="gdj-save">Save changes</button></div>';

        html += '<h3>Internal notes</h3><div class="gdj-notes">';
        (sub.notes || []).forEach(function (note) {
            html += '<p class="' + (note.system ? 'is-system' : '') + '"><small>' + escapeHtml(gdjDate(note.time)) + ' · ' + escapeHtml(note.user) + '</small><br>' + escapeHtml(note.text) + '</p>';
        });
        html += '</div><div class="gdj-admin-form"><label>New note<textarea name="note" rows="2"></textarea></label><button class="text-action" type="button" data-action="gdj-note">Add note</button></div>';

        if (sub.status === 'approved' || sub.status === 'published') {
            var genres = (dj && dj.genres) || [sub.genre];
            html += '<h3>Public DJ profile</h3><div class="gdj-admin-form">' + gdjInput('Name', 'p_name', dj ? dj.name : sub.name) + gdjInput('Country', 'p_country', dj ? dj.country : sub.country) +
                '<label>Biography<textarea name="p_bio" rows="3">' + escapeHtml(dj ? dj.bio : '') + '</textarea></label><div class="gdj-check-row">';
            data.genres.forEach(function (genre, index) {
                html += gdjCheck(escapeHtml(genre), 'p_genre_' + index, genres.indexOf(genre) !== -1);
            });
            html += '</div>' + (data.image_data ? gdjCheck('Use the submitted image for the profile', 'p_use_image', !dj || !dj.image) : '') +
                gdjCheck('Profile is public', 'p_public', dj ? !!dj.public : false) +
                '<button class="primary-button" type="button" data-action="gdj-profile">Save profile</button>' +
                (dj ? '<a class="text-action" data-page="dj" href="' + escapeHtml(data.dj_url) + '">Open profile</a>' : '') + '</div>';
        }
        if (dj && dj.public && (sub.status === 'approved' || sub.status === 'published')) {
            html += '<h3>Publish mix</h3><div class="gdj-admin-form">' + gdjInput('Title', 'm_title', mix ? mix.title : sub.title) +
                '<label>Description<textarea name="m_description" rows="3">' + escapeHtml(mix ? mix.description : sub.description) + '</textarea></label>' +
                '<label>Tracklist<textarea name="m_tracklist" rows="4">' + escapeHtml(mix ? mix.tracklist : sub.tracklist) + '</textarea></label>' +
                gdjInput('Playable audio URL (https, optional)', 'm_audio_url', mix ? mix.audio_url : '', 'url') +
                gdjCheck('I verified that this URL plays in the browser', 'm_audio_confirmed', mix ? !!mix.audio_confirmed : false) +
                gdjCheck('The DJ gave permission to broadcast and publish', 'm_broadcast_confirmed', mix ? !!mix.broadcast_confirmed : false) +
                gdjInput('External listen link', 'm_external_url', mix ? mix.external_url : sub.mix_url, 'url') +
                (data.image_data ? gdjCheck('Use the submitted image as the mix cover', 'm_use_image', !mix || !mix.image) : '') +
                '<button class="primary-button" type="button" data-action="gdj-publish">' + (mix && mix.published ? 'Update published mix' : 'Publish mix') + '</button>' +
                (mix && mix.published ? '<button class="text-action" type="button" data-action="gdj-unpublish">Unpublish</button><a class="text-action" data-page="gmix" href="' + escapeHtml(data.mix_url_public) + '">Open mix page</a>' : '') + '</div>';
        }
        gdjState.panel.innerHTML = html + '<p class="form-status" id="gdj-admin-status" role="status"></p></div>';
        gdjState.genres = data.genres;
    }

    function handleGuestAdminAction(action, element) {
        if (!gdjState || !gdjState.panel) {
            return;
        }
        if (action === 'gdj-filter') {
            gdjState.filters = { status: gdjValue('f_status'), genre: gdjValue('f_genre'), from: gdjValue('f_from'), to: gdjValue('f_to'), q: gdjValue('f_q') };
            loadGuestAdminList();
            return;
        }
        if (action === 'gdj-open') {
            openGuestSubmission(element.getAttribute('data-id'));
            return;
        }
        if (action === 'gdj-back') {
            loadGuestAdminList();
            return;
        }
        var payload = { id: gdjState.id };
        if (action === 'gdj-status') {
            payload.action = 'gdj_status';
            payload.status = element.getAttribute('data-status');
        } else if (action === 'gdj-note') {
            payload.action = 'gdj_note';
            payload.text = gdjValue('note');
        } else if (action === 'gdj-save') {
            payload.action = 'gdj_update';
            ['name', 'email', 'country', 'title', 'genre', 'duration', 'mix_url', 'description', 'tracklist'].forEach(function (key) {
                payload[key] = gdjValue(key);
            });
            payload.socials = {};
            GDJ_SOCIALS.forEach(function (item) {
                payload.socials[item[0]] = gdjValue('social_' + item[0]);
            });
        } else if (action === 'gdj-profile') {
            payload.action = 'gdj_profile_save';
            payload.name = gdjValue('p_name');
            payload.country = gdjValue('p_country');
            payload.bio = gdjValue('p_bio');
            payload.use_image = gdjValue('p_use_image') === true;
            payload.public = gdjValue('p_public') === true;
            payload.genres = [];
            (gdjState.genres || []).forEach(function (genre, index) {
                if (gdjValue('p_genre_' + index) === true) {
                    payload.genres.push(genre);
                }
            });
            payload.socials = {};
            GDJ_SOCIALS.forEach(function (item) {
                payload.socials[item[0]] = gdjValue('social_' + item[0]);
            });
        } else if (action === 'gdj-publish') {
            payload.action = 'gdj_publish';
            payload.title = gdjValue('m_title');
            payload.description = gdjValue('m_description');
            payload.tracklist = gdjValue('m_tracklist');
            payload.audio_url = gdjValue('m_audio_url');
            payload.audio_confirmed = gdjValue('m_audio_confirmed') === true;
            payload.broadcast_confirmed = gdjValue('m_broadcast_confirmed') === true;
            payload.external_url = gdjValue('m_external_url');
            payload.use_image = gdjValue('m_use_image') === true;
        } else if (action === 'gdj-unpublish') {
            if (!window.confirm('Remove this mix from the public site?')) {
                return;
            }
            payload.action = 'gdj_unpublish';
        } else {
            return;
        }
        var panel = gdjState.panel;
        var requestId = adminSectionRequest;
        adminToolsRequest('POST', '', payload, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                var message = (data && GDJ_ERRORS[data.error]) || getAdminErrorMessage(data, status);
                var box = document.getElementById('gdj-admin-status');
                if (box) {
                    box.className = 'form-status is-error';
                    box.textContent = message;
                }
                showToast(message);
                return;
            }
            renderGuestDetail(data);
            showToast('Saved.');
        });
    }

    // ---- Admin e-mail broadcast -------------------------------------------------------
    var mailerUsers = [];
    var mailerState = null;

    // Small dedicated endpoint so a stale admin_tools copy cannot break sending.
    function mailRequest(method, action, payload, callback) {
        var url = rootUrl('admin_mail.php?action=' + encodeURIComponent(action));
        requestJson(method, url, payload ? JSON.stringify(payload) : null, getToken(), callback);
    }

    function mailerMarkup(data) {
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p>' +
            '<h2>E-mail broadcast</h2></div><span class="mailer-count" data-mailer-count></span></div>';
        if (!data.configured) {
            html += '<p class="mailer-warning">Sending is not configured: ' + escapeHtml((data.missing || []).join(', ')) +
                '. The contact form uses the same Gmail credentials.</p>';
        }
        if (!mailerUsers.length) {
            html += '<p class="mailer-warning">No registered accounts have an e-mail address yet.</p>';
        }
        html += '<div class="mailer-grid"><section class="mailer-block"><h3>Recipients</h3>' +
            '<label class="mailer-all"><input type="checkbox" data-mailer-all> Send to all (' + mailerUsers.length + ')</label>' +
            '<input class="mailer-search" data-mailer-search type="search" placeholder="Filter by name or e-mail" autocomplete="off">' +
            '<div class="mailer-list" data-mailer-list>';
        for (var i = 0; i < mailerUsers.length; i++) {
            var user = mailerUsers[i];
            html += '<label class="mailer-user" data-mailer-row="' +
                escapeHtml((user.username + ' ' + user.email).toLowerCase()) + '"><input type="checkbox" data-mailer-user value="' +
                escapeHtml(user.username) + '"> <span>' + escapeHtml(user.username) + '</span><small>' +
                escapeHtml(user.email) + '</small></label>';
        }
        html += '</div></section><section class="mailer-block mailer-compose"><h3>Message</h3>' +
            '<label class="mailer-subject">Subject<input data-mailer-subject maxlength="180" type="text"></label>' +
            '<div class="mailer-toolbar">' +
            '<button type="button" data-action="mailer-fmt" data-fmt="bold" title="Bold"><b>B</b></button>' +
            '<button type="button" data-action="mailer-fmt" data-fmt="italic" title="Italic"><i>I</i></button>' +
            '<button type="button" data-action="mailer-fmt" data-fmt="underline" title="Underline"><u>U</u></button>' +
            '<button type="button" data-action="mailer-link" title="Link">🔗</button>' +
            '<button type="button" data-action="mailer-image" title="Image">🖼</button>' +
            '<input type="file" class="visually-hidden" data-mailer-file accept="image/png,image/jpeg,image/gif,image/webp">' +
            '</div>' +
            '<div class="mailer-emoji-row">';
        var emojis = getChatEmojis().slice(0, 30);
        for (var j = 0; j < emojis.length; j++) {
            html += '<button type="button" data-action="mailer-emoji" data-emoji="' + escapeHtml(emojis[j]) + '">' +
                escapeHtml(emojis[j]) + '</button>';
        }
        html += '</div><div class="mailer-editor" contenteditable="true" role="textbox" aria-multiline="true" ' +
            'data-mailer-editor data-placeholder="Write the message…"></div>' +
            '<div class="mailer-actions"><button class="primary-button" type="button" data-action="mailer-send">Send</button>' +
            '<button class="text-action" type="button" data-action="mailer-test">Send test to me</button>' +
            '<button class="text-action" type="button" data-action="mailer-preview">Preview</button>' +
            '<span class="mailer-status" data-mailer-status role="status" aria-live="polite"></span></div>' +
            '<div class="mailer-log" data-mailer-log></div>' +
            '<div class="mailer-preview" data-mailer-preview hidden></div>' +
            '<p class="mailer-help">Images are uploaded to the server and inserted as absolute links, so they show in any mail client. Emoji are inserted as text.</p>' +
            '</section></div>';
        return html;
    }

    function updateMailerCount(panel) {
        var output = panel.querySelector('[data-mailer-count]');
        if (!output) {
            return;
        }
        var all = panel.querySelector('[data-mailer-all]');
        var picked = panel.querySelectorAll('[data-mailer-user]:checked').length;
        output.textContent = all && all.checked ? mailerUsers.length + ' selected' : picked + ' selected';
    }

    function renderAdminMailer(panel) {
        panel.className = 'content-card admin-panel mailer-panel';
        panel.innerHTML = '<div class="loading-state"><span class="loading-spinner"></span><span>Loading recipients…</span></div>';
        mailRequest('GET', 'list', null, function (status, data) {
            if (!document.body.contains(panel)) {
                return;
            }
            if (status !== 200 || !data || !data.ok) {
                panel.innerHTML = '<div class="notice notice-error">Recipients could not be loaded.</div>';
                return;
            }
            mailerUsers = data.users || [];
            panel.innerHTML = mailerMarkup(data);
            updateMailerCount(panel);
            var search = panel.querySelector('[data-mailer-search]');
            if (search) {
                search.addEventListener('input', function () {
                    var needle = search.value.trim().toLowerCase();
                    var rows = panel.querySelectorAll('[data-mailer-row]');
                    for (var i = 0; i < rows.length; i++) {
                        rows[i].hidden = needle !== '' && rows[i].getAttribute('data-mailer-row').indexOf(needle) === -1;
                    }
                });
            }
            var all = panel.querySelector('[data-mailer-all]');
            if (all) {
                all.addEventListener('change', function () {
                    var boxes = panel.querySelectorAll('[data-mailer-user]');
                    for (var i = 0; i < boxes.length; i++) {
                        boxes[i].checked = all.checked;
                    }
                    updateMailerCount(panel);
                });
            }
            var list = panel.querySelector('[data-mailer-list]');
            if (list) {
                list.addEventListener('change', function () {
                    updateMailerCount(panel);
                });
            }
            var fileInput = panel.querySelector('[data-mailer-file]');
            if (fileInput) {
                fileInput.addEventListener('change', function () {
                    mailerImageChosen(fileInput);
                });
            }
        });
    }

    function mailerEditor(button) {
        var panel = button.closest ? button.closest('.admin-panel') : null;
        return panel ? panel.querySelector('[data-mailer-editor]') : null;
    }

    function mailerFormat(button, command) {
        var editor = mailerEditor(button);
        if (!editor) {
            return;
        }
        editor.focus();
        try {
            document.execCommand(command, false, null);
        } catch (error) {
            /* command unsupported */
        }
    }

    function mailerLink(button) {
        var editor = mailerEditor(button);
        if (!editor) {
            return;
        }
        var url = window.prompt('Link address (https://…)', 'https://');
        if (!url || url === 'https://') {
            return;
        }
        editor.focus();
        try {
            document.execCommand('createLink', false, url);
        } catch (error) {
            insertPlainTextAtCaret(editor, ' ' + url);
        }
    }

    function mailerEmoji(button) {
        var editor = mailerEditor(button);
        var emoji = button.getAttribute('data-emoji') || '';
        if (!editor || !emoji) {
            return;
        }
        insertPlainTextAtCaret(editor, emoji);
        editor.focus();
    }

    function mailerUploadImage(button) {
        var panel = button.closest ? button.closest('.admin-panel') : null;
        var picker = panel ? panel.querySelector('[data-mailer-file]') : null;
        if (picker) {
            picker.value = '';
            picker.click();
        }
    }

    function mailerImageChosen(picker) {
        var panel = picker.closest ? picker.closest('.admin-panel') : null;
        var editor = panel ? panel.querySelector('[data-mailer-editor]') : null;
        var status = panel ? panel.querySelector('[data-mailer-status]') : null;
        var file = picker.files && picker.files[0];
        if (!editor || !file) {
            return;
        }
        if (file.size > 2200000) {
            if (status) {
                status.textContent = 'Image is larger than 2 MB.';
            }
            return;
        }
        if (status) {
            status.textContent = 'Uploading image…';
        }
        var reader = new FileReader();
        reader.onload = function () {
            mailRequest('POST', 'image', { image: String(reader.result) }, function (code, data) {
                if (code !== 200 || !data || !data.ok) {
                    if (status) {
                        status.textContent = code === 413 ? 'Image is too large for the server.'
                            : (code === 415 ? 'Unsupported image type.' : 'The image could not be uploaded.');
                    }
                    return;
                }
                editor.focus();
                try {
                    document.execCommand('insertImage', false, data.url);
                } catch (error) {
                    insertPlainTextAtCaret(editor, ' ' + data.url);
                }
                mailerStyleImages(editor);
                if (status) {
                    status.textContent = 'Image added to the message.';
                }
            });
        };
        reader.readAsDataURL(file);
    }

    function mailerStyleImages(editor) {
        var images = editor.querySelectorAll('img');
        for (var i = 0; i < images.length; i++) {
            images[i].setAttribute('style', 'max-width:100%;height:auto;border-radius:8px;display:block;margin:10px 0;');
            if (!images[i].getAttribute('alt')) {
                images[i].setAttribute('alt', '');
            }
        }
    }

    function mailerPreview(button) {
        var panel = button.closest ? button.closest('.admin-panel') : null;
        var editor = mailerEditor(button);
        var preview = panel ? panel.querySelector('[data-mailer-preview]') : null;
        if (!editor || !preview) {
            return;
        }
        if (!preview.hidden) {
            preview.hidden = true;
            button.textContent = 'Preview';
            return;
        }
        preview.innerHTML = editor.innerHTML;
        preview.hidden = false;
        button.textContent = 'Hide preview';
    }

    function mailerLogLine(text, isError) {
        var line = document.createElement('div');
        line.className = 'mailer-log-line' + (isError ? ' is-error' : '');
        line.textContent = text;
        return line;
    }

    function sendMailer(button) {
        var panel = button.closest ? button.closest('.admin-panel') : null;
        if (!panel || mailerState) {
            return;
        }
        var editor = panel.querySelector('[data-mailer-editor]');
        var subjectField = panel.querySelector('[data-mailer-subject]');
        var allField = panel.querySelector('[data-mailer-all]');
        var status = panel.querySelector('[data-mailer-status]');
        var subject = subjectField ? subjectField.value.trim() : '';
        var all = !!(allField && allField.checked);
        var picked = [];
        var boxes = panel.querySelectorAll('[data-mailer-user]:checked');
        for (var i = 0; i < boxes.length; i++) {
            picked.push(boxes[i].value);
        }
        if (!subject) {
            showToast('Add a subject.');
            return;
        }
        if (!editor || !editor.textContent.trim()) {
            showToast('Write the message text.');
            return;
        }
        if (!all && !picked.length) {
            showToast('Select at least one recipient.');
            return;
        }
        var total = all ? mailerUsers.length : picked.length;
        if (!window.confirm('Send this message to ' + total + ' recipient(s)?')) {
            return;
        }
        mailerState = { sent: 0, failed: 0, offset: 0, reasons: {}, html: editor.innerHTML, subject: subject, all: all, recipients: picked };
        button.disabled = true;
        if (status) {
            status.textContent = 'Sending…';
        }
        mailerSendBatch(panel, button);
    }

    function mailerSendBatch(panel, button) {
        if (!mailerState) {
            return;
        }
        var status = panel.querySelector('[data-mailer-status]');
        mailRequest('POST', 'send', {
            subject: mailerState.subject,
            html: mailerState.html,
            all: mailerState.all,
            recipients: mailerState.recipients,
            offset: mailerState.offset
        }, function (code, data) {
            if (!mailerState) {
                return;
            }
            if (code !== 200 || !data || !data.ok) {
                if (status) {
                    status.textContent = 'Stopped: ' + getAdminErrorMessage(data, code);
                }
                if (button) {
                    button.disabled = false;
                }
                mailerState = null;
                return;
            }
            mailerState.sent += parseInt(data.sent, 10) || 0;
            var failures = data.failed || [];
            mailerState.failed += failures.length;
            var log = panel.querySelector('[data-mailer-log]');
            var address;
            if (log) {
                for (var s = 0; s < (data.sent_to || []).length; s++) {
                    log.appendChild(mailerLogLine('✓ ' + data.sent_to[s], false));
                }
                for (var f = 0; f < failures.length; f++) {
                    log.appendChild(mailerLogLine('✗ ' + failures[f].email + ' — ' + failures[f].error, true));
                }
                log.scrollTop = log.scrollHeight;
            }
            for (var i = 0; i < failures.length; i++) {
                var reason = failures[i].error || 'error';
                mailerState.reasons[reason] = (mailerState.reasons[reason] || 0) + 1;
            }
            mailerState.offset = parseInt(data.offset, 10) || mailerState.offset;
            if (status) {
                status.textContent = 'Sent ' + mailerState.sent + ' of ' + (parseInt(data.total, 10) || 0) +
                    (mailerState.failed ? ' · ' + mailerState.failed + ' failed' : '');
            }
            if (data.done) {
                var parts = [];
                for (var key in mailerState.reasons) {
                    if (mailerState.reasons.hasOwnProperty(key)) {
                        parts.push(key + ' ×' + mailerState.reasons[key]);
                    }
                }
                if (status) {
                    status.textContent += parts.length ? ' · ' + parts.join(', ') : ' · done';
                }
                if (button) {
                    button.disabled = false;
                }
                mailerState = null;
                return;
            }
            mailerSendBatch(panel, button);
        });
    }

    function mailerTestSend(button) {
        var panel = button.closest ? button.closest('.admin-panel') : null;
        if (!panel) {
            return;
        }
        var editor = panel.querySelector('[data-mailer-editor]');
        var subjectField = panel.querySelector('[data-mailer-subject]');
        var status = panel.querySelector('[data-mailer-status]');
        if (status) {
            status.textContent = 'Sending test…';
        }
        mailRequest('POST', 'test', {
            subject: subjectField ? subjectField.value.trim() : '',
            html: editor ? editor.innerHTML : ''
        }, function (code, data) {
            if (!status) {
                return;
            }
            if (code === 200 && data && data.ok) {
                status.textContent = 'Test sent to ' + data.email;
                return;
            }
            var detail = data && (data.reason || (data.missing || []).join(', ')) || ('http ' + code);
            status.textContent = 'Test failed: ' + (data && data.error ? data.error : 'error') + ' (' + detail + ')';
        });
    }

    function renderAdminPanelMessage(panel, message, isError, files, filesLabel) {
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Admin tools</h2></div></div>' +
            '<div class="notice' + (isError ? ' notice-error' : '') + '">' + escapeHtml(message) + '</div>';
        if (Array.isArray(files) && files.length) {
            html += '<ul class="admin-scan-files" aria-label="' + escapeHtml(filesLabel || 'Added files') + '">';
            for (var i = 0; i < files.length; i++) {
                html += '<li>' + escapeHtml(files[i]) + '</li>';
            }
            html += '</ul>';
            html += '<div class="admin-scan-actions"><button class="secondary-button" type="button" data-action="admin-open" data-admin-section="tracks">Open track base</button></div>';
        }
        panel.innerHTML = html;
    }

    function getAdminErrorMessage(data, status) {
        if (data && data.error === 'forbidden_track') {
            return 'This comment belongs to a track outside your mixshows.';
        }
        if (data && data.error === 'resident_required') {
            return 'This section is available for Resident DJ accounts only.';
        }
        if (data && data.error === 'ip_logs_unavailable') {
            return 'IP log files are not configured on this server. Configure the stream log paths before using this section.';
        }
        if (data && data.error === 'audio_catalog_unavailable') {
            return 'The track base is unavailable or not writable on the server (data/base.txt).';
        }
        if (data && data.error === 'track_not_found') {
            return 'That track is no longer in the base. Run Update Base and try again.';
        }
        if (data && data.error === 'email_taken') {
            return 'That email address is already associated with another account.';
        }
        if (data && data.error === 'cannot_change_own_admin_role') {
            return 'You cannot remove your own Admin access.';
        }
        if (data && data.error === 'cannot_delete_last_admin') {
            return 'The last Admin account cannot be deleted.';
        }
        if (data && (data.error === 'authentication_required' || data.error === 'invalid_token' || data.error === 'token_expired')) {
            return 'Your session has expired. Sign in again to continue.';
        }
        if (data && data.error === 'invalid_password') {
            return 'The password is too long (64 characters maximum).';
        }
        if (data && data.error === 'geo_unavailable') {
            return 'Listener addresses are unavailable: check LRADIO_SHOUTCAST_PASSWORD on the server.';
        }
        if (data && data.error === 'email_not_configured') {
            return 'E-mail sending is not configured on the server.';
        }
        if (data && data.error === 'email_delivery_failed') {
            return 'Gmail rejected the message' + (data.reason ? ' (' + data.reason + ')' : '') + '.';
        }
        if (data && data.error === 'admin_email_missing') {
            return 'Your admin account has no e-mail address.';
        }
        if (status === 403 || (data && data.error === 'admin_required')) {
            return 'This section is restricted to Admin accounts.';
        }
        if (status === 0) {
            return 'The server could not be reached. Check your connection and try again.';
        }
        return 'The administration data could not be loaded. Please try again.';
    }

    function renderAdminTrackBattles(panel, data) {
        panel.classList.add('battle-admin-panel');
        var records = data.battles || [];
        var catalog = data.catalog || [];
        adminTrackNominations = data.nominations || [];
        adminNominationFilters = { query: '', status: '', sort: 'queue' };
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Track Battles</h2></div><div class="battle-admin-heading-actions"><button class="battle-admin-generate" type="button" data-action="admin-battle-generate">Generate random battle</button></div></div>' +
            '<p class="battle-admin-note">A random catalogue battle is created automatically each day unless an administrator schedules one. Approved tracks enter the automatic queue in approval order and are paired with a random catalogue track. Schedule times use Europe/Nicosia. Public pages show percentages only; vote totals are visible here to admins.</p>' +
            (data.catalog_available ? '' : '<div class="notice notice-error">The music catalogue is unavailable. You can still add custom track details.</div>') +
            '<form class="admin-record battle-admin-form" data-battle-admin-form>' +
            '<input type="hidden" name="id" value=""><input type="hidden" name="nomination_id" value=""><label>Battle title<input name="title" maxlength="120" required placeholder="Track Battle of the Day"></label>' +
            renderBattleCatalogSelect(catalog, 'track_a_source', 'Track A') +
            renderBattleCatalogSelect(catalog, 'track_b_source', 'Track B') +
            '<label>Track A artist<input name="track_a_artist" maxlength="120" required></label><label>Track A title<input name="track_a_title" maxlength="160" required></label>' +
            '<label>Track A genre<input name="track_a_genre" maxlength="60"></label><label>Track A cover URL<input name="track_a_cover" maxlength="500" placeholder="Optional image URL"></label>' +
            '<label>Track B artist<input name="track_b_artist" maxlength="120" required></label><label>Track B title<input name="track_b_title" maxlength="160" required></label>' +
            '<label>Track B genre<input name="track_b_genre" maxlength="60"></label><label>Track B cover URL<input name="track_b_cover" maxlength="500" placeholder="Optional image URL"></label>' +
            '<label>Starts (Nicosia)<input name="starts_at" type="datetime-local" value="' + escapeHtml(data.default_starts_at || '') + '" required></label><label>Ends (Nicosia)<input name="ends_at" type="datetime-local" value="' + escapeHtml(data.default_ends_at || '') + '" required></label>' +
            '<label>Status<select name="status"><option value="draft">Draft</option><option value="scheduled">Schedule / Publish</option></select></label>' +
            '<button class="primary-button" type="submit">Save battle</button><button class="battle-admin-icon-button" type="button" data-action="admin-battle-reset" aria-label="Clear form" title="Clear form"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"></path><path d="M8 6V4h8v2"></path><path d="m19 6-1 14H6L5 6"></path><path d="M10 11v5M14 11v5"></path></svg></button><p class="form-status" role="status"></p></form>' +
            '<div class="battle-admin-list-heading"><h3>Battles</h3><span>' + records.length + '</span></div>' +
            '<div class="admin-record-list battle-admin-list">';
        for (var i = 0; i < records.length; i++) {
            var record = records[i];
            var battle = record.battle;
            var summary = battleTrackName(battle.track_a) + ' vs ' + battleTrackName(battle.track_b);
            var editable = (record.status === 'draft' || record.status === 'scheduled') &&
                record.total_votes === 0;
            html += '<article class="battle-admin-row"><div><strong>' + escapeHtml(summary) + '</strong><small>' +
                escapeHtml(battle.date || 'Unscheduled') + ' · ' +
                (record.automatic ? 'Automatic · ' : '') +
                escapeHtml(record.status) + '</small></div><div class="battle-admin-stats"><span>A ' +
                record.votes_a + '</span><span>B ' + record.votes_b + '</span><strong>Total ' +
                record.total_votes + '</strong><span>' + battle.track_a_percent + '% / ' +
                battle.track_b_percent + '% · ' + (battle.leader === 'draw' ? 'Draw' : (battle.leader === 'a' ? 'A leads' : (battle.leader === 'b' ? 'B leads' : 'No votes'))) +
                '</span></div><div class="battle-admin-actions">' +
                (editable ? battleAdminIconButton('admin-battle-edit', battle.battle_id, 'Edit battle', 'edit',
                    JSON.stringify({ battle: battle, track_a_source: record.track_a_source, track_b_source: record.track_b_source, nomination_id: record.nomination_id, status: record.status })) +
                    battleAdminIconButton('admin-battle-activate', battle.battle_id, 'Activate now', 'activate') : '') +
                ((record.status === 'scheduled' || record.status === 'active') ? battleAdminIconButton('admin-battle-cancel', battle.battle_id, 'Cancel battle', 'cancel', '', true) : '') +
                battleAdminIconButton('admin-battle-delete', battle.battle_id, 'Delete battle', 'delete', '', true) +
                '</div></article>';
        }
        html += '</div>';
        panel.innerHTML = html + (records.length ? '' : '<div class="empty-state"><p>No Track Battles have been created.</p></div>') +
            '<section class="battle-admin-nominations"><div class="battle-admin-list-heading"><h3>Track Nominations</h3><span>' +
            adminTrackNominations.length + '</span></div><div class="battle-nomination-admin-filters">' +
            '<input type="search" data-admin-nomination-query placeholder="Search artist or title" aria-label="Search nominations">' +
            '<select data-admin-nomination-status aria-label="Filter nominations by status"><option value="">All statuses</option>' +
            '<option value="pending">Pending</option><option value="shortlisted">Shortlisted</option><option value="used">Used in Battle</option><option value="rejected">Rejected</option></select>' +
            '<select data-admin-nomination-sort aria-label="Sort nominations"><option value="queue">Automatic queue</option><option value="popular">Most nominated</option><option value="date">Latest nominated</option><option value="artist">Artist A–Z</option><option value="title">Title A–Z</option></select>' +
            '</div><div data-admin-nomination-results></div></section>';
        renderAdminNominationRows(panel);
    }

    function battleAdminIconButton(action, id, label, icon, data, danger)
    {
        var icons = {
            edit: '<path d="m15 5 4 4M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4z"></path>',
            activate: '<path d="m8 5 11 7-11 7V5z"></path>',
            cancel: '<path d="M12 3a9 9 0 1 0 9 9"></path><path d="m8 8 8 8"></path>',
            delete: '<path d="M3 6h18"></path><path d="M8 6V4h8v2"></path><path d="m19 6-1 14H6L5 6"></path><path d="M10 11v5M14 11v5"></path>'
        };
        var battleAttribute = data ? ' data-battle="' + data + '"' : '';
        return '<button type="button" class="battle-admin-icon-button' + (danger ? ' is-danger' : '') +
            '" data-action="' + escapeHtml(action) + '" data-battle-id="' + escapeHtml(id) + '"' +
            battleAttribute + ' aria-label="' + escapeHtml(label) + '" title="' + escapeHtml(label) + '">' +
            '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            icons[icon] + '</svg></button>';
    }

    function renderAdminNominationRows(panel)
    {
        var target = panel.querySelector('[data-admin-nomination-results]');
        if (!target) {
            return;
        }
        var items = adminTrackNominations.slice(0);
        var query = (adminNominationFilters.query || '').toLowerCase().replace(/\s+/g, ' ').trim();
        if (adminNominationFilters.status) {
            items = items.filter(function (item) { return item.status === adminNominationFilters.status; });
        }
        if (query) {
            items = items.filter(function (item) {
                return (item.artist + ' ' + item.title).toLowerCase().indexOf(query) !== -1;
            });
        }
        items.sort(function (left, right) {
            if (adminNominationFilters.sort === 'queue') {
                var leftPosition = left.queue_position || 0;
                var rightPosition = right.queue_position || 0;
                if (leftPosition !== rightPosition) {
                    if (!leftPosition) {
                        return 1;
                    }
                    if (!rightPosition) {
                        return -1;
                    }
                    return leftPosition - rightPosition;
                }
                return right.last_nominated_at - left.last_nominated_at;
            }
            if (adminNominationFilters.sort === 'artist') {
                return left.artist.localeCompare(right.artist);
            }
            if (adminNominationFilters.sort === 'title') {
                return left.title.localeCompare(right.title);
            }
            if (adminNominationFilters.sort === 'date') {
                return right.last_nominated_at - left.last_nominated_at;
            }
            return right.unique_nominations - left.unique_nominations ||
                right.last_nominated_at - left.last_nominated_at;
        });
        var html = '<div class="admin-record-list battle-admin-nominations-list">';
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            var statusLabel = item.status === 'used' ? 'Used in Battle' :
                item.status.charAt(0).toUpperCase() + item.status.slice(1);
            if (item.approved && item.status === 'pending') {
                statusLabel += ' · Approved';
            }
            if (item.queue_position) {
                statusLabel += ' · Automatic queue #' + item.queue_position;
            }
            html += '<article class="battle-admin-nomination"><img src="' +
                escapeHtml(item.cover || rootUrl('assets/img/lugaradio_white.jpg')) +
                '" data-admin-nomination-artwork alt="" loading="lazy">' +
                '<div class="battle-admin-nomination-main"><strong>' + escapeHtml(item.title) + '</strong><span>' +
                escapeHtml(item.artist) + '</span><small>' + escapeHtml(statusLabel) + ' · ' +
                item.unique_nominations + ' unique nomination' + (item.unique_nominations === 1 ? '' : 's') + '</small>' +
                '<details><summary>Details</summary><p>First nominated: ' + escapeHtml(formatDate(item.first_nominated_at)) +
                '<br>Last nominated: ' + escapeHtml(formatDate(item.last_nominated_at)) +
                '<br>Unique visitors: ' + item.unique_nominations + '</p></details></div><div class="battle-admin-nomination-actions">';
            if (item.status === 'pending') {
                html += (!item.approved ? adminNominationIconButton('admin-nomination-approve', item.id, '', 'Approve and add to automatic queue', 'check') : '') +
                    adminNominationIconButton('admin-nomination-status', item.id, 'shortlisted', 'Add to shortlist', 'star') +
                    adminNominationIconButton('admin-nomination-status', item.id, 'rejected', 'Reject nomination', 'reject', true);
            } else if (item.status === 'shortlisted') {
                html += adminNominationIconButton('admin-nomination-status', item.id, 'rejected', 'Reject nomination', 'reject', true);
            } else if (item.status === 'rejected') {
                html += adminNominationIconButton('admin-nomination-status', item.id, 'pending', 'Restore nomination', 'restore');
            }
            if (item.status !== 'used') {
                html += adminNominationIconButton('admin-nomination-use', item.id, '', 'Add to new battle', 'add');
            }
            html += adminNominationIconButton('admin-nomination-delete', item.id, '', 'Delete nomination', 'delete', true);
            html += '</div></article>';
        }
        target.innerHTML = html + (items.length ? '' : '<p class="empty-state">No track nominations found.</p>') + '</div>';
        var artworkImages = target.querySelectorAll('[data-admin-nomination-artwork]');
        for (var imageIndex = 0; imageIndex < artworkImages.length; imageIndex++) {
            var nomination = items[imageIndex];
            if (nomination && (!nomination.cover || nomination.cover.indexOf('lugaradio_white.jpg') !== -1)) {
                findAdminNominationArtwork(nomination, artworkImages[imageIndex]);
            }
        }
    }

    function findAdminNominationArtwork(item, image)
    {
        if (Object.prototype.hasOwnProperty.call(nominationArtworkCache, item.id)) {
            if (nominationArtworkCache[item.id] && document.documentElement.contains(image)) {
                image.src = nominationArtworkCache[item.id];
            }
            return;
        }
        findItunesArtwork(item, function (artwork) {
            if (!/^https:\/\/[^/]+\.mzstatic\.com\//i.test(artwork || '')) {
                artwork = '';
            }
            nominationArtworkCache[item.id] = artwork || '';
            if (artwork && document.documentElement.contains(image)) {
                image.src = artwork;
            }
        });
    }

    function adminNominationIconButton(action, id, status, label, icon, danger)
    {
        var icons = {
            check: '<path d="m5 12 4 4L19 6"></path>',
            star: '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9L12 3z"></path>',
            reject: '<path d="m6 6 12 12M18 6 6 18"></path>',
            used: '<path d="M12 3a9 9 0 1 0 9 9"></path><path d="m8 12 3 3 9-10"></path>',
            restore: '<path d="M3 11a9 9 0 1 1 2.6 6.4"></path><path d="M3 4v7h7"></path>',
            add: '<path d="M12 5v14M5 12h14"></path>',
            delete: '<path d="M3 6h18"></path><path d="M8 6V4h8v2"></path><path d="m19 6-1 14H6L5 6"></path><path d="M10 11v5M14 11v5"></path>'
        };
        var statusAttribute = status ? ' data-status="' + escapeHtml(status) + '"' : '';
        return '<button type="button" class="battle-admin-icon-button' + (danger ? ' is-danger' : '') +
            '" data-action="' + escapeHtml(action) + '" data-nomination-id="' + escapeHtml(id) + '"' +
            statusAttribute + ' aria-label="' + escapeHtml(label) + '" title="' + escapeHtml(label) + '">' +
            '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            icons[icon] + '</svg></button>';
    }

    function updateAdminNomination(button, action, status)
    {
        adminToolsRequest('POST', '', {
            action: action,
            nomination_id: button.getAttribute('data-nomination-id'),
            status: status || ''
        }, function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                showToast(data && data.error === 'nomination_not_found' ?
                    'This nomination no longer exists.' : 'The nomination could not be updated.');
                return;
            }
            if (action === 'nomination_approve') {
                showToast('Track approved and added to the automatic queue.');
            } else if (action === 'nomination_status' && status === 'shortlisted') {
                showToast('Track added to the automatic queue.');
            }
            openAdminSection('track_battles');
        });
    }

    function deleteAdminNomination(button)
    {
        if (!window.confirm('Permanently delete this nomination and its nomination history? This cannot be undone.')) {
            return;
        }
        adminToolsRequest('POST', '', {
            action: 'nomination_delete',
            nomination_id: button.getAttribute('data-nomination-id')
        }, function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                showToast(data && data.error === 'nomination_not_found' ?
                    'This nomination no longer exists.' : 'The nomination could not be deleted.');
                return;
            }
            showToast('Track nomination deleted.');
            openAdminSection('track_battles');
        });
    }

    function prefillBattleFromNomination(button)
    {
        var panel = document.getElementById('global-admin-panel');
        var form = panel && panel.querySelector('[data-battle-admin-form]');
        var track = null;
        for (var i = 0; i < adminTrackNominations.length; i++) {
            if (adminTrackNominations[i].id === button.getAttribute('data-nomination-id')) {
                track = adminTrackNominations[i];
                break;
            }
        }
        if (!form || !track) {
            showToast('This nomination could not be added to the battle form.');
            return;
        }
        var target = !form.elements.track_a_source.value ? 'track_a' :
            (!form.elements.track_b_source.value ? 'track_b' : 'track_a');
        var sourceSelect = form.elements[target + '_source'];
        var sourceOption = null;
        for (var optionIndex = 0; optionIndex < sourceSelect.options.length; optionIndex++) {
            if (sourceSelect.options[optionIndex].value === track.source) {
                sourceOption = sourceSelect.options[optionIndex];
                break;
            }
        }
        if (!sourceOption) {
            sourceOption = document.createElement('option');
            sourceOption.value = track.source;
            sourceOption.textContent = track.artist + ' — ' + track.title;
            sourceSelect.appendChild(sourceOption);
        }
        sourceSelect.value = track.source;
        form.elements.nomination_id.value = track.id;
        form.elements[target + '_artist'].value = track.artist;
        form.elements[target + '_title'].value = track.title;
        form.elements[target + '_genre'].value = track.genre || '';
        form.elements[target + '_cover'].value = track.cover || '';
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        form.elements[target + '_artist'].focus();
        showToast('Nomination added to ' + (target === 'track_a' ? 'Track A' : 'Track B') + '.');
    }

    function renderBattleCatalogSelect(catalog, name, label) {
        var html = '<label>Find ' + label + ' by artist or title<input class="battle-catalog-search" type="search" data-battle-catalog-target="' +
            escapeHtml(name) + '" placeholder="Search catalogue"></label><label>' + label + ' catalogue track<select class="battle-catalog-select" name="' +
            name + '"><option value="">Custom / choose a track</option>';
        for (var i = 0; i < catalog.length; i++) {
            var track = catalog[i];
            html += '<option value="' + escapeHtml(track.source) + '" data-artist="' + escapeHtml(track.artist) +
                '" data-title="' + escapeHtml(track.title) + '" data-genre="' + escapeHtml(track.genre) +
                '" data-cover="' + escapeHtml(track.cover) + '">' + escapeHtml(track.artist + ' — ' + track.title) + '</option>';
        }
        return html + '</select></label>';
    }

    function fillBattleTrackFields(select) {
        var form = select.form;
        var choice = select.name.indexOf('track_a') === 0 ? 'track_a' : 'track_b';
        var option = select.options[select.selectedIndex];
        if (!form || !option || !select.value) {
            return;
        }
        form.elements[choice + '_artist'].value = option.getAttribute('data-artist') || '';
        form.elements[choice + '_title'].value = option.getAttribute('data-title') || '';
        form.elements[choice + '_genre'].value = option.getAttribute('data-genre') || '';
        form.elements[choice + '_cover'].value = option.getAttribute('data-cover') || '';
    }

    function nicosiaDateInput(timestamp) {
        var date = new Date(timestamp * 1000);
        if (window.Intl && Intl.DateTimeFormat) {
            var parts = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Europe/Nicosia', year: 'numeric', month: '2-digit',
                day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
            }).formatToParts(date);
            var values = {};
            for (var i = 0; i < parts.length; i++) {
                values[parts[i].type] = parts[i].value;
            }
            if (values.year) {
                return values.year + '-' + values.month + '-' + values.day + 'T' + values.hour + ':' + values.minute;
            }
        }
        return date.toISOString().slice(0, 16);
    }

    function editAdminBattle(button) {
        var panel = document.getElementById('global-admin-panel');
        var form = panel && panel.querySelector('[data-battle-admin-form]');
        var record = null;
        try {
            record = JSON.parse(button.getAttribute('data-battle') || '');
        } catch (error) {
            record = null;
        }
        if (!form || !record || !record.battle) {
            showToast('This battle could not be opened for editing.');
            return;
        }
        var battle = record.battle;
        form.elements.id.value = battle.battle_id;
        form.elements.nomination_id.value = record.nomination_id || '';
        form.elements.title.value = battle.title;
        form.elements.track_a_source.value = record.track_a_source || '';
        form.elements.track_b_source.value = record.track_b_source || '';
        form.elements.track_a_artist.value = battle.track_a.artist || '';
        form.elements.track_a_title.value = battle.track_a.title || '';
        form.elements.track_a_genre.value = battle.track_a.genre || '';
        form.elements.track_a_cover.value = battle.track_a.cover || '';
        form.elements.track_b_artist.value = battle.track_b.artist || '';
        form.elements.track_b_title.value = battle.track_b.title || '';
        form.elements.track_b_genre.value = battle.track_b.genre || '';
        form.elements.track_b_cover.value = battle.track_b.cover || '';
        form.elements.starts_at.value = nicosiaDateInput(battle.starts_at);
        form.elements.ends_at.value = nicosiaDateInput(battle.ends_at);
        form.elements.status.value = record.status === 'draft' ? 'draft' : 'scheduled';
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        form.elements.title.focus();
    }

    function submitBattleAdminForm(form) {
        var payload = {
            action: 'battle_save',
            id: form.elements.id.value,
            nomination_id: form.elements.nomination_id.value,
            title: form.elements.title.value,
            starts_at: form.elements.starts_at.value,
            ends_at: form.elements.ends_at.value,
            status: form.elements.status.value,
            track_a: {
                source: form.elements.track_a_source.value,
                artist: form.elements.track_a_artist.value,
                title: form.elements.track_a_title.value,
                genre: form.elements.track_a_genre.value,
                cover: form.elements.track_a_cover.value
            },
            track_b: {
                source: form.elements.track_b_source.value,
                artist: form.elements.track_b_artist.value,
                title: form.elements.track_b_title.value,
                genre: form.elements.track_b_genre.value,
                cover: form.elements.track_b_cover.value
            }
        };
        var status = form.querySelector('.form-status');
        status.textContent = 'Saving…';
        adminToolsRequest('POST', '', payload, function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                status.textContent = getBattleAdminError(data);
                return;
            }
            showToast(data.nomination_updated === false ?
                'Battle saved, but its nomination status could not be updated.' : 'Track Battle saved.');
            openAdminSection('track_battles');
        });
    }

    function getBattleAdminError(data) {
        var errors = {
            invalid_battle: 'Enter two different tracks, a title and valid dates.',
            invalid_schedule: 'The scheduled battle must end in the future.',
            schedule_overlap: 'This time overlaps another scheduled or active battle.',
            battle_locked: 'Started battles cannot be edited or activated, and completed battles cannot be cancelled.',
            battle_not_found: 'This battle no longer exists.',
            manual_battle_exists: 'An administrator battle is already set for today.',
            catalog_unavailable: 'The track catalogue is unavailable or has fewer than two different tracks.',
            storage_unavailable: 'Battle storage is unavailable or not writable.',
            storage_corrupt: 'Battle storage data could not be read.'
        };
        return data && errors[data.error] ? errors[data.error] : getAdminErrorMessage(data, 0);
    }

    function generateAdminBattle() {
        adminToolsRequest('POST', '', { action: 'battle_generate' }, function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.ok) {
                showToast(getBattleAdminError(data));
                return;
            }
            showToast(data.created ? 'Random battle generated for today.' : 'Today\'s battle is already set.');
            openAdminSection('track_battles');
        });
    }

    function updateAdminBattle(button, action, confirmation) {
        if (!window.confirm(confirmation)) {
            return;
        }
        adminToolsRequest('POST', '', {
            action: action,
            id: button.getAttribute('data-battle-id')
        }, function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.ok) {
                showToast(getBattleAdminError(data));
                return;
            }
            showToast(data.nomination_updated === false ?
                'Battle updated, but its nomination status could not be updated.' :
                (action === 'battle_delete' ? 'Track Battle deleted.' : 'Track Battle updated.'));
            openAdminSection('track_battles');
        });
    }

    function renderAdminUsers(panel, users, allShows) {
        allShows = allShows || [];
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Users</h2></div></div>' +
            '<div class="admin-record-list">';
        for (var i = 0; i < users.length; i++) {
            var user = users[i];
            var countryCode = /^[A-Za-z]{2}$/.test(user.country || '') ? user.country.toLowerCase() : '';
            var flag = countryCode ? '<img class="admin-user-flag" src="https://flagcdn.com/w40/' + countryCode + '.png" alt="' + escapeHtml(user.country) + '" title="' + escapeHtml(user.country) + '" loading="lazy">' : '<span class="admin-user-flag is-empty"></span>';
            var avatar = renderChatAvatar(user.username).replace('class="chat-avatar"', 'class="admin-user-avatar"');
            var userShows = user.shows || [];
            var showChecks = '';
            if (allShows.length) {
                for (var si = 0; si < allShows.length; si++) {
                    var bound = false;
                    for (var ui = 0; ui < userShows.length; ui++) {
                        if (String(userShows[ui].author).toLowerCase() === String(allShows[si].author).toLowerCase() &&
                                String(userShows[ui].title).toLowerCase() === String(allShows[si].title).toLowerCase()) {
                            bound = true;
                            break;
                        }
                    }
                    showChecks += '<label class="admin-user-show"><input type="checkbox" class="admin-user-show-input"' +
                        ' data-show-author="' + escapeHtml(allShows[si].author) + '"' +
                        ' data-show-title="' + escapeHtml(allShows[si].title) + '"' + (bound ? ' checked' : '') + '>' +
                        '<span><strong>' + escapeHtml(allShows[si].title) + '</strong> <small>' + escapeHtml(allShows[si].author) + '</small></span></label>';
                }
            } else {
                showChecks = '<p class="admin-cover-hint">There are no mixshows in the Air Schedule yet.</p>';
            }
            html += '<details class="admin-row admin-user-row" data-username="' + escapeHtml(user.username) + '"><summary>' + flag + avatar + '<strong>' + escapeHtml(user.username) + '</strong>' +
                '<small>' + escapeHtml(formatDate(user.last_login) || '—') + (user.level === 2 ? ' · Resident DJ' : '') + '</small></summary>' +
                '<form class="admin-record admin-user-record" data-admin-submit="update_user">' +
                '<input type="hidden" name="username" value="' + escapeHtml(user.username) + '">' +
                '<div class="admin-user-photo">' + avatar + '<label class="secondary-button admin-avatar-label">Change photo<input class="admin-avatar-file" type="file" accept="image/jpeg,image/png,image/gif" hidden></label><small class="admin-avatar-status" role="status"></small></div>' +
                '<label>Email<input name="email" type="email" maxlength="254" value="' + escapeHtml(user.email) + '"></label>' +
                '<label>Country<select name="country" class="admin-country-select" data-country="' + escapeHtml(user.country || '') + '"></select></label>' +
                '<label>Access level<select name="level"><option value="0"' + (user.level === 0 ? ' selected' : '') + '>User</option><option value="1"' + (user.level === 1 ? ' selected' : '') + '>Admin</option><option value="2"' + (user.level === 2 ? ' selected' : '') + '>Resident DJ</option></select></label>' +
                '<fieldset class="admin-user-shows" data-resident-shows' + (user.level === 2 ? '' : ' hidden') + '><legend>Resident DJ mixshows</legend>' +
                '<div class="admin-user-show-list">' + showChecks + '</div>' +
                '<small class="admin-cover-hint">Residents can edit the description and logo of the selected mixshows and moderate comments on their episodes.</small></fieldset>' +
                '<label>Set new password<input name="new_password" type="password" minlength="8" maxlength="128" autocomplete="new-password" placeholder="Leave blank to keep current"></label>' +
                '<p class="admin-user-dates"><span>Registered: <strong>' + escapeHtml(formatDate(user.registered) || '—') + '</strong></span><span>Last login: <strong>' + escapeHtml(formatDate(user.last_login) || '—') + '</strong></span></p>' +
                '<button class="primary-button" type="submit">Save user</button>' +
                '<p class="form-status" role="status"></p>' +
                (user.username !== getUserName() ? '<button class="admin-danger-button" type="button" data-action="admin-delete-user" data-username="' + escapeHtml(user.username) + '">Delete user</button>' : '') +
                '</form></details>';
        }
        panel.innerHTML = html + (users.length ? '' : '<div class="empty-state"><p>No registered users were found.</p></div>') + '</div>';

        var avatars = panel.querySelectorAll('.admin-user-avatar');
        for (var a = 0; a < avatars.length; a++) {
            avatars[a].onerror = handleChatAvatarError;
        }
        var rows = panel.querySelectorAll('.admin-user-row');
        for (var r = 0; r < rows.length; r++) {
            (function (row) {
                // Country list is built on first open to keep large user lists light
                row.addEventListener('toggle', function () {
                    var select = row.querySelector('.admin-country-select');
                    if (row.open && select && !select.options.length) {
                        populateCountrySelect(select, select.getAttribute('data-country'));
                    }
                });
                row.querySelector('.admin-avatar-file').addEventListener('change', function () {
                    uploadAdminUserAvatar(row, this);
                });
                var levelSelect = row.querySelector('select[name="level"]');
                var showsBox = row.querySelector('[data-resident-shows]');
                if (levelSelect && showsBox) {
                    levelSelect.addEventListener('change', function () {
                        showsBox.hidden = this.value !== '2';
                    });
                }
            })(rows[r]);
        }
    }

    function uploadAdminUserAvatar(row, input) {
        var file = input.files && input.files.length ? input.files[0] : null;
        var status = row.querySelector('.admin-avatar-status');
        if (!file) {
            return;
        }
        if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
            status.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
            return;
        }
        var formData = new FormData();
        formData.append('avatar', file, 'avatar');
        status.textContent = 'Uploading…';
        var username = row.getAttribute('data-username');
        request('POST', rootUrl('admin_tools.php?action=user_avatar&username=' + encodeURIComponent(username)), formData, {
            Authorization: 'Bearer ' + getToken()
        }, function (code, responseText) {
            var data = null;
            try { data = JSON.parse(responseText); } catch (error) { data = null; }
            input.value = '';
            if (code < 200 || code >= 300 || !data || !data.ok) {
                status.textContent = 'The photo could not be saved.';
                return;
            }
            status.textContent = 'Photo saved.';
            var images = row.querySelectorAll('.admin-user-avatar');
            var url = legacyUrl('img/users/' + encodeURIComponent(username) + '.jpg?v=' + new Date().getTime());
            for (var i = 0; i < images.length; i++) {
                images[i].src = url;
            }
            if (username === getUserName()) {
                updateNavigation(currentPage);
            }
        });
    }
    function renderAdminSchedule(panel, shows) {
        var days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Air Schedule</h2></div></div><div class="admin-record-list">';
        for (var d = 0; d < days.length; d++) {
            var dayShows = [];
            for (var i = 0; i < shows.length; i++) {
                if (shows[i].day === d + 1) {
                    dayShows.push(shows[i]);
                }
            }
            dayShows.sort(function (a, b) { return String(a.time).localeCompare(String(b.time)); });
            html += '<section class="admin-day"><h3>' + days[d] + ' <small>' + dayShows.length + '</small></h3>';
            for (var s = 0; s < dayShows.length; s++) {
                html += '<details class="admin-row admin-show-row" data-author="' + escapeHtml(dayShows[s].author || '') + '"><summary>' + renderShowLogo(dayShows[s].author, 'admin-show-logo') + '<strong>' + escapeHtml(dayShows[s].time) + '</strong><span>' + escapeHtml(dayShows[s].title || 'Untitled show') + '</span><small>' + escapeHtml(dayShows[s].author || '') + '</small></summary>' + renderAdminScheduleForm(dayShows[s], days) + '</details>';
            }
            html += '<details class="admin-row admin-row-add"><summary>+ Add show on ' + days[d] + '</summary>' + renderAdminScheduleForm(null, days, d + 1) + '</details></section>';
        }
        panel.innerHTML = html + '</div>';
        var logoInputs = panel.querySelectorAll('.admin-logo-file');
        for (var l = 0; l < logoInputs.length; l++) {
            logoInputs[l].addEventListener('change', function () {
                uploadAdminShowLogo(this.closest('.admin-show-row'), this);
            });
        }
        var logoPasteButtons = panel.querySelectorAll('.admin-logo-paste');
        for (var lp = 0; lp < logoPasteButtons.length; lp++) {
            logoPasteButtons[lp].addEventListener('click', function () {
                pasteAdminShowLogo(this.closest('.admin-show-row'));
            });
        }
    }

    function renderAdminCoverProposals(panel) {
        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Cover proposals</h2></div><div class="section-actions">' +
            '<select class="admin-filter-select" data-filter-type="proposal_status" aria-label="Filter by status">' +
            '<option value="pending">Pending</option>' +
            '<option value="approved">Approved</option>' +
            '<option value="rejected">Rejected</option>' +
            '<option value="all">All</option></select></div></div>' +
            '<p class="form-status admin-proposal-status" role="status">Loading proposals…</p><div class="admin-proposal-list"></div>';
        
        var status = panel.querySelector('.admin-proposal-status');
        var list = panel.querySelector('.admin-proposal-list');
        var filterSelect = panel.querySelector('.admin-filter-select');
        
        function loadProposals(filter) {
            filter = filter || 'pending';
            requestJson('GET', rootUrl('admin_tools.php?section=cover_proposals&filter=' + encodeURIComponent(filter)), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    status.textContent = getAdminErrorMessage(data, code);
                    return;
                }
                var proposals = data.proposals || [];
                status.textContent = proposals.length ? proposals.length + ' proposal(s) found.' : 'No proposals found.';
                renderProposals(proposals);
            });
        }
        
        function renderProposals(proposals) {
            var html = '';
            for (var i = 0; i < proposals.length; i++) {
                var p = proposals[i];
                var statusClass = 'proposal-status-' + p.status;
                var date = new Date(p.timestamp * 1000);
                html += '<article class="admin-proposal-row ' + statusClass + '" data-proposal-id="' + escapeHtml(p.id) + '">' +
                    '<div class="admin-proposal-header">' +
                    '<strong class="admin-proposal-track">' + escapeHtml(p.track.replace(/\.mp3$/i, '')) + '</strong>' +
                    '<span class="admin-proposal-user">by ' + escapeHtml(p.username) + '</span>' +
                    '<time class="admin-proposal-time">' + escapeHtml(date.toLocaleString()) + '</time>' +
                    '<span class="admin-proposal-status-badge">' + p.status.toUpperCase() + '</span></div>' +
                    (p.url ? '<figure class="admin-proposal-image"><img src="' + escapeHtml(p.url) + '" alt="Proposed cover"></figure>' : '') +
                    '<div class="admin-proposal-actions">' +
                    (p.status === 'pending' ? 
                        '<button class="primary-button admin-proposal-approve" type="button" data-proposal-id="' + escapeHtml(p.id) + '">Approve</button>' +
                        '<button class="admin-danger-button admin-proposal-reject" type="button" data-proposal-id="' + escapeHtml(p.id) + '">Reject</button>' : 
                        '') +
                    '</div></article>';
            }
            list.innerHTML = html || '<p class="notice">No proposals to display.</p>';
            
            var approveButtons = list.querySelectorAll('.admin-proposal-approve');
            for (var a = 0; a < approveButtons.length; a++) {
                approveButtons[a].addEventListener('click', function () {
                    approveProposal(this.getAttribute('data-proposal-id'));
                });
            }
            
            var rejectButtons = list.querySelectorAll('.admin-proposal-reject');
            for (var r = 0; r < rejectButtons.length; r++) {
                rejectButtons[r].addEventListener('click', function () {
                    rejectProposal(this.getAttribute('data-proposal-id'));
                });
            }
        }
        
        function approveProposal(proposalId) {
            if (!window.confirm('Approve this cover proposal? The cover will be applied to the track.')) {
                return;
            }
            requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({ action: 'proposal_approve', proposal_id: proposalId }), getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    showToast('The proposal could not be approved: ' + getAdminErrorMessage(data, code));
                    return;
                }
                resetLocalCovers();
                loadProposals(filterSelect.value);
                showToast('Cover approved and applied to the track.');
            });
        }
        
        function rejectProposal(proposalId) {
            if (!window.confirm('Reject this cover proposal?')) {
                return;
            }
            requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({ action: 'proposal_reject', proposal_id: proposalId }), getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    showToast('The proposal could not be rejected: ' + getAdminErrorMessage(data, code));
                    return;
                }
                loadProposals(filterSelect.value);
                showToast('Cover proposal rejected.');
            });
        }
        
        filterSelect.addEventListener('change', function () {
            loadProposals(this.value);
        });
        
        loadProposals('pending');
    }

    function setOrphanStatus(element, text, kind) {
        element.textContent = text;
        element.className = 'form-status ' + (kind || '');
    }

    function orphanSizeKb(size) {
        return Math.max(1, Math.round((size || 0) / 1024));
    }

    function renderAdminCoverFinder(panel) {
        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Auto-find covers</h2></div></div>' +
            '<p class="admin-cover-hint">Automatically searches iTunes, Deezer and Cover Art Archive (MusicBrainz) for tracks that are missing a cover and stores the best match locally.</p>' +
            '<div class="cover-finder-stats" role="status"></div>' +
            '<div class="cover-finder-controls">' +
            '<button class="primary-button" type="button" id="cover-finder-start">Start search</button>' +
            '<button class="secondary-button" type="button" id="cover-finder-stop" disabled>Stop</button>' +
            '</div>' +
            '<p class="form-status cover-finder-status" role="status"></p>' +
            '<div class="cover-finder-progress"></div>' +
            '<h3 class="cover-finder-subtitle">Tracks without covers</h3>' +
            '<p class="admin-cover-hint">Tracks in the active base that still have no stored cover. You can request a cover for a single track.</p>' +
            '<div class="cover-finder-controls">' +
            '<button class="secondary-button" type="button" id="missing-covers-scan">Show tracks without covers</button>' +
            '</div>' +
            '<p class="form-status missing-covers-status" role="status"></p>' +
            '<div class="admin-cover-list missing-covers-list"></div>' +
            '<div class="cover-finder-orphans">' +
            '<h3 class="cover-finder-subtitle">Orphan covers</h3>' +
            '<p class="admin-cover-hint">Cover images that no active track uses (removed or inactive tracks, files missing from the index).</p>' +
            '<div class="cover-finder-controls">' +
            '<button class="secondary-button" type="button" id="orphan-covers-scan">Check orphan covers</button>' +
            '<button class="admin-danger-button" type="button" id="orphan-covers-delete" disabled>Delete all orphan covers</button>' +
            '</div>' +
            '<p class="form-status orphan-covers-status" role="status"></p>' +
            '<div class="admin-cover-list orphan-cover-list"></div>' +
            '</div>' +
            '<h3 class="cover-finder-subtitle">Covers of inactive tracks</h3>' +
            '<p class="admin-cover-hint">Cover images for tracks that are still in the base but marked inactive (their mp3 file is gone).</p>' +
            '<div class="cover-finder-controls">' +
            '<button class="secondary-button" type="button" id="inactive-covers-scan">Show inactive covers</button>' +
            '<button class="admin-danger-button" type="button" id="inactive-covers-delete" disabled>Delete all inactive covers</button>' +
            '</div>' +
            '<p class="form-status inactive-covers-status" role="status"></p>' +
            '<div class="admin-cover-list inactive-cover-list"></div>';
        
        var stats = panel.querySelector('.cover-finder-stats');
        var status = panel.querySelector('.cover-finder-status');
        var progress = panel.querySelector('.cover-finder-progress');
        var startBtn = panel.querySelector('#cover-finder-start');
        var stopBtn = panel.querySelector('#cover-finder-stop');
        var isStopped = false;

        function loadStats() {
            requestJson('GET', rootUrl('admin_tools.php?section=cover_finder&action=stats'), null, getToken(), function (code, data) {
                console.log('Cover finder stats response:', code, data);  // DEBUG
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    stats.innerHTML = '<p class="notice notice-error">Could not load statistics.</p>';
                    console.error('Could not load stats:', data);  // DEBUG
                    return;
                }
                var s = data.stats || {};
                stats.innerHTML = '<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:12px;">' +
                    '<article class="stat-card"><span>Active tracks</span><strong>' + (s.total_tracks || 0) + '</strong></article>' +
                    '<article class="stat-card"><span>Covers stored</span><strong>' + (s.covers_found || 0) + '</strong></article>' +
                    '<article class="stat-card"><span>Active covers</span><strong>' + (s.active_covers || 0) + '</strong></article>' +
                    '<article class="stat-card"><span>Unused covers</span><strong>' + (s.unused_covers || 0) + '</strong></article>' +
                    '<article class="stat-card"><span>Missing covers</span><strong>' + (s.missing || 0) + '</strong></article>' +
                    '<article class="stat-card"><span>Coverage</span><strong>' + (s.coverage_percent || 0) + '%</strong></article>' +
                    '</div>';
            });
        }

        // ---- Tracks without covers: list and per-track "Find cover" requests ----
        var missingScanBtn = panel.querySelector('#missing-covers-scan');
        var missingStatus = panel.querySelector('.missing-covers-status');
        var missingList = panel.querySelector('.missing-covers-list');

        function updateMissingCoversStatus() {
            var openRows = missingList.querySelectorAll('.missing-cover-row:not(.is-covered)').length;
            if (!openRows) {
                setOrphanStatus(missingStatus, 'All listed tracks now have covers.', 'notice notice-success');
                return;
            }
            setOrphanStatus(missingStatus, openRows + ' track' + (openRows === 1 ? '' : 's') + ' without covers.', 'notice notice-warning');
        }

        function findMissingCover(button) {
            var row = button.closest ? button.closest('.missing-cover-row') : null;
            if (!row || button.disabled) {
                return;
            }
            var track = row.getAttribute('data-track');
            var rowStatus = row.querySelector('.missing-cover-row-status');
            var trackLabel = String(track).replace(/\.mp3$/i, '');
            button.disabled = true;
            rowStatus.textContent = 'Searching…';
            requestJson('GET', rootUrl('admin_tools.php?section=cover_finder&action=find_one&track=' + encodeURIComponent(track)), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    button.disabled = false;
                    rowStatus.textContent = 'Error: ' + getAdminErrorMessage(data, code);
                    showToast('Cover search failed: ' + getAdminErrorMessage(data, code));
                    return;
                }
                if (data.found) {
                    row.classList.add('is-covered');
                    rowStatus.textContent = 'Cover added';
                    button.textContent = 'Added';
                    showToast('Cover added for ' + trackLabel + '.');
                    loadStats();
                    updateMissingCoversStatus();
                    return;
                }
                button.disabled = false;
                rowStatus.textContent = 'No cover found';
                showToast('No cover found for ' + trackLabel + '.');
            });
        }

        function renderMissingCovers(tracks) {
            if (!tracks.length) {
                missingList.innerHTML = '';
                return;
            }
            var html = '';
            for (var i = 0; i < tracks.length; i++) {
                var item = tracks[i];
                html += '<article class="admin-cover-row orphan-row missing-cover-row" data-track="' + escapeHtml(item.name) + '">' +
                    '<div class="orphan-row-main"><div class="orphan-row-copy"><strong>' +
                    escapeHtml(String(item.name).replace(/\.mp3$/i, '')) + '</strong><small>' + escapeHtml(item.genre || 'no genre') + '</small></div></div>' +
                    '<div class="admin-cover-actions"><button class="secondary-button missing-cover-find" type="button">Find cover</button>' +
                    '<small class="missing-cover-row-status" role="status"></small></div>' +
                    '</article>';
            }
            missingList.innerHTML = html;
            var buttons = missingList.querySelectorAll('.missing-cover-find');
            for (var b = 0; b < buttons.length; b++) {
                buttons[b].addEventListener('click', function () {
                    findMissingCover(this);
                });
            }
        }

        function scanMissingCovers() {
            setOrphanStatus(missingStatus, 'Loading tracks without covers…', '');
            requestJson('GET', rootUrl('admin_tools.php?section=cover_finder&action=missing'), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    setOrphanStatus(missingStatus, 'Could not load the track list: ' + getAdminErrorMessage(data, code), 'notice notice-error');
                    return;
                }
                var tracks = data.tracks || [];
                renderMissingCovers(tracks);
                if (!tracks.length) {
                    setOrphanStatus(missingStatus, 'All active tracks already have covers.', 'notice notice-info');
                    return;
                }
                setOrphanStatus(missingStatus, tracks.length + ' track' + (tracks.length === 1 ? '' : 's') + ' without covers.', 'notice notice-warning');
            });
        }

        missingScanBtn.addEventListener('click', scanMissingCovers);

        var runTotal = 0;
        var processedTotal = 0;
        var foundTotal = 0;
        var barFill = null;
        var counter = null;

        function buildProgress() {
            var track = document.createElement('div');
            track.className = 'cover-finder-progress-track';

            barFill = document.createElement('div');
            barFill.className = 'cover-finder-bar';
            barFill.setAttribute('role', 'progressbar');
            barFill.setAttribute('aria-valuemin', '0');
            barFill.setAttribute('aria-valuemax', '100');
            barFill.setAttribute('aria-valuenow', '0');
            track.appendChild(barFill);

            counter = document.createElement('span');
            counter.className = 'cover-finder-counter';

            progress.innerHTML = '';
            progress.appendChild(track);
            progress.appendChild(counter);
        }

        function updateProgress(result) {
            if (!barFill || !counter) {
                return;
            }
            var percent = runTotal > 0 ? Math.min(100, Math.round(processedTotal / runTotal * 100)) : 0;
            barFill.style.width = percent + '%';
            barFill.setAttribute('aria-valuenow', String(percent));
            counter.textContent = percent + '% — ' + foundTotal + ' found, ' + (result.remaining || 0) + ' left';
        }

        function findCovers(limit, after) {
            status.textContent = 'Searching for covers…';
            status.className = 'form-status cover-finder-status';

            var url = rootUrl('admin_tools.php?section=cover_finder&action=find&limit=' + limit +
                (after ? '&after=' + encodeURIComponent(after) : ''));

            requestJson('GET', url, null, getToken(), function (code, data) {
                if (isStopped) {
                    startBtn.disabled = false;
                    stopBtn.disabled = true;
                    status.textContent = 'Search stopped.';
                    status.className = 'form-status cover-finder-status notice notice-warning';
                    loadStats();
                    return;
                }

                if (code < 200 || code >= 300 || !data || !data.ok) {
                    startBtn.disabled = false;
                    stopBtn.disabled = true;
                    status.textContent = 'Search failed: ' + (data && data.error ? data.error : 'Unknown error (code: ' + code + ')');
                    status.className = 'form-status cover-finder-status notice notice-error';
                    console.error('Cover finder error:', data);
                    return;
                }

                var result = data.result || {};
                if (!barFill) {
                    runTotal = result.missing_total || 0;
                    buildProgress();
                }
                processedTotal += result.processed || 0;
                foundTotal += result.found || 0;
                updateProgress(result);

                if (!result.done && result.next) {
                    setTimeout(function () {
                        findCovers(limit, result.next);
                    }, 800);
                    return;
                }

                startBtn.disabled = false;
                stopBtn.disabled = true;
                var message = 'Search complete. Found ' + foundTotal + ' cover' + (foundTotal !== 1 ? 's' : '') + '.';
                if (result.total_covers !== undefined) {
                    message += ' Total covers now: ' + result.total_covers + '.';
                }
                if (!processedTotal) {
                    message = 'No missing covers found (all tracks already have covers).';
                }
                status.textContent = message;
                status.className = 'form-status cover-finder-status notice ' + (foundTotal > 0 ? 'notice-success' : 'notice-info');
                loadStats();
            });
        }

        startBtn.addEventListener('click', function () {
            if (!window.confirm('Start searching for missing covers? This may take several minutes.')) {
                return;
            }
            isStopped = false;
            startBtn.disabled = true;
            stopBtn.disabled = false;
            runTotal = 0;
            processedTotal = 0;
            foundTotal = 0;
            barFill = null;
            counter = null;
            progress.innerHTML = '';
            findCovers(10, '');
        });

        stopBtn.addEventListener('click', function () {
            isStopped = true;
            stopBtn.disabled = true;
            status.textContent = 'Stopping after the current batch…';
        });

        stopBtn.disabled = true;

        // ---- Orphan covers: stored covers whose track is gone from the base ----
        var orphanCoverScanBtn = panel.querySelector('#orphan-covers-scan');
        var orphanCoverDeleteBtn = panel.querySelector('#orphan-covers-delete');
        var orphanCoverStatus = panel.querySelector('.orphan-covers-status');
        var orphanCoverList = panel.querySelector('.orphan-cover-list');
        var orphanCovers = [];

        function renderOrphanCovers() {
            if (!orphanCovers.length) {
                orphanCoverList.innerHTML = '';
                orphanCoverDeleteBtn.disabled = true;
                return;
            }
            var html = '';
            for (var i = 0; i < orphanCovers.length; i++) {
                var item = orphanCovers[i];
                var meta = item.file + ' · ' + orphanSizeKb(item.size) + ' KB';
                if (!item.indexed) {
                    meta += ' · not in index';
                }
                if (!item.file_exists) {
                    meta += ' · image file missing';
                }
                html += '<article class="admin-cover-row orphan-row" data-file="' + escapeHtml(item.file) + '">' +
                    '<div class="orphan-row-main">' +
                    (item.file_exists ? '<img class="orphan-thumb" src="' + escapeHtml(legacyUrl(item.url)) + '" alt="" loading="lazy">' : '') +
                    '<div class="orphan-row-copy"><strong>' + escapeHtml(item.name) + '</strong><small>' + escapeHtml(meta) + '</small></div>' +
                    '</div>' +
                    '<div class="admin-cover-actions"><button class="admin-danger-button orphan-remove" type="button">Delete</button></div>' +
                    '</article>';
            }
            orphanCoverList.innerHTML = html;
            var buttons = orphanCoverList.querySelectorAll('.orphan-remove');
            for (var b = 0; b < buttons.length; b++) {
                buttons[b].addEventListener('click', function () {
                    var row = this.closest ? this.closest('.orphan-row') : null;
                    if (!row) {
                        return;
                    }
                    deleteCoverFiles([row.getAttribute('data-file')], orphanCoverStatus, function () { scanOrphanCovers(); });
                });
            }
            orphanCoverDeleteBtn.disabled = false;
        }

        function deleteCoverFiles(files, statusEl, done, totals) {
            totals = totals || { deleted: 0, failed: 0 };
            if (!files.length) {
                if (done) {
                    done(totals);
                }
                return;
            }
            var batch = files.slice(0, 100);
            var rest = files.slice(100);
            setOrphanStatus(statusEl, 'Deleting covers…', '');
            requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({ action: 'orphan_cover_delete', files: batch }), getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    var errorMessage = 'Could not delete covers: ' + getAdminErrorMessage(data, code);
                    setOrphanStatus(statusEl, errorMessage, 'notice notice-error');
                    showToast(errorMessage);
                    return;
                }
                totals.deleted += parseInt(data.deleted, 10) || 0;
                totals.failed += data.failed ? data.failed.length : 0;
                if (rest.length) {
                    deleteCoverFiles(rest, statusEl, done, totals);
                    return;
                }
                var message = 'Deleted ' + totals.deleted + ' cover' + (totals.deleted === 1 ? '' : 's') +
                    (totals.failed ? ', ' + totals.failed + ' could not be deleted' : '') + '.';
                setOrphanStatus(statusEl, message, totals.failed ? 'notice notice-warning' : 'notice notice-success');
                showToast(message);
                if (done) {
                    done(totals);
                }
            });
        }

        function scanOrphanCovers() {
            setOrphanStatus(orphanCoverStatus, 'Checking stored covers…', '');
            requestJson('GET', rootUrl('admin_tools.php?section=cover_finder&action=orphan_covers'), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    setOrphanStatus(orphanCoverStatus, 'Could not check covers: ' + getAdminErrorMessage(data, code), 'notice notice-error');
                    return;
                }
                orphanCovers = data.orphans || [];
                renderOrphanCovers();
                if (!orphanCovers.length) {
                    setOrphanStatus(orphanCoverStatus, 'No orphan covers: every stored cover belongs to an active track.', 'notice notice-info');
                    return;
                }
                setOrphanStatus(orphanCoverStatus, orphanCovers.length + ' orphan cover' +
                    (orphanCovers.length === 1 ? '' : 's') + ' found (' + (data.covers_total || 0) + ' stored in total).', 'notice notice-warning');
            });
        }

        orphanCoverScanBtn.addEventListener('click', scanOrphanCovers);
        orphanCoverDeleteBtn.addEventListener('click', function () {
            if (!orphanCovers.length) {
                return;
            }
            if (!window.confirm('Delete all ' + orphanCovers.length + ' orphan cover(s) from the server?')) {
                return;
            }
            var files = [];
            for (var i = 0; i < orphanCovers.length; i++) {
                files.push(orphanCovers[i].file);
            }
            orphanCoverDeleteBtn.disabled = true;
            deleteCoverFiles(files, orphanCoverStatus, function () {
                scanOrphanCovers();
                loadStats();
            });
        });

        // ---- Covers of inactive tracks ----
        var inactiveScanBtn = panel.querySelector('#inactive-covers-scan');
        var inactiveDeleteBtn = panel.querySelector('#inactive-covers-delete');
        var inactiveStatus = panel.querySelector('.inactive-covers-status');
        var inactiveList = panel.querySelector('.inactive-cover-list');
        var inactiveCovers = [];

        function renderInactiveCovers() {
            if (!inactiveCovers.length) {
                inactiveList.innerHTML = '';
                inactiveDeleteBtn.disabled = true;
                return;
            }
            var html = '';
            for (var i = 0; i < inactiveCovers.length; i++) {
                var item = inactiveCovers[i];
                html += '<article class="admin-cover-row orphan-row" data-file="' + escapeHtml(item.file) + '">' +
                    '<div class="orphan-row-main">' +
                    (item.file_exists ? '<img class="orphan-thumb" src="' + escapeHtml(legacyUrl(item.url)) + '" alt="" loading="lazy">' : '') +
                    '<div class="orphan-row-copy"><strong>' + escapeHtml(item.name) + '</strong><small>' +
                    escapeHtml(item.file + ' · ' + orphanSizeKb(item.size) + ' KB' + (item.file_exists ? '' : ' · image file missing')) +
                    '</small></div></div>' +
                    '<div class="admin-cover-actions"><button class="admin-danger-button inactive-remove" type="button">Delete</button></div>' +
                    '</article>';
            }
            inactiveList.innerHTML = html;
            var buttons = inactiveList.querySelectorAll('.inactive-remove');
            for (var b = 0; b < buttons.length; b++) {
                buttons[b].addEventListener('click', function () {
                    var row = this.closest ? this.closest('.orphan-row') : null;
                    if (!row) {
                        return;
                    }
                    deleteCoverFiles([row.getAttribute('data-file')], inactiveStatus, function () { scanInactiveCovers(); });
                });
            }
            inactiveDeleteBtn.disabled = false;
        }

        function scanInactiveCovers() {
            setOrphanStatus(inactiveStatus, 'Checking inactive covers…', '');
            requestJson('GET', rootUrl('admin_tools.php?section=cover_finder&action=inactive_covers'), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    setOrphanStatus(inactiveStatus, 'Could not check covers: ' + getAdminErrorMessage(data, code), 'notice notice-error');
                    return;
                }
                inactiveCovers = data.covers || [];
                renderInactiveCovers();
                if (!inactiveCovers.length) {
                    setOrphanStatus(inactiveStatus, 'No inactive tracks have stored covers.', 'notice notice-info');
                    return;
                }
                setOrphanStatus(inactiveStatus, inactiveCovers.length + ' cover' +
                    (inactiveCovers.length === 1 ? '' : 's') + ' of inactive tracks found.', 'notice notice-warning');
            });
        }

        inactiveScanBtn.addEventListener('click', scanInactiveCovers);
        inactiveDeleteBtn.addEventListener('click', function () {
            if (!inactiveCovers.length) {
                return;
            }
            if (!window.confirm('Delete all ' + inactiveCovers.length + ' cover(s) of inactive tracks from the server?')) {
                return;
            }
            var files = [];
            for (var i = 0; i < inactiveCovers.length; i++) {
                files.push(inactiveCovers[i].file);
            }
            inactiveDeleteBtn.disabled = true;
            deleteCoverFiles(files, inactiveStatus, function () {
                scanInactiveCovers();
                loadStats();
            });
        });

        loadStats();
    }

    function renderAdminCovers(panel) {
        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Track covers</h2></div></div>' +
            '<p class="admin-cover-hint">A cover uploaded here is used first. Without one, the site searches the internet as before.</p>' +
            '<form class="admin-cover-search" role="search"><input name="q" type="search" maxlength="200" placeholder="Search the track database (artist or title)" autocomplete="off" required>' +
            '<button class="primary-button" type="submit">Search</button></form>' +
            '<p class="form-status admin-cover-status" role="status"></p><div class="admin-cover-list"></div>';
        var form = panel.querySelector('.admin-cover-search');
        var status = panel.querySelector('.admin-cover-status');
        var list = panel.querySelector('.admin-cover-list');

        function search() {
            var query = form.elements.q.value.trim();
            if (!query) {
                return;
            }
            status.textContent = 'Searching…';
            requestJson('GET', rootUrl('admin_tools.php?section=covers&q=' + encodeURIComponent(query)), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    status.textContent = getAdminErrorMessage(data, code);
                    return;
                }
                var tracks = data.tracks || [];
                status.textContent = tracks.length ? tracks.length + ' track(s) found. ' + data.local_total + ' custom cover(s) stored.' : 'No tracks found.';
                renderRows(tracks);
            });
        }

        function renderRows(tracks) {
            var html = '';
            for (var i = 0; i < tracks.length; i++) {
                html += '<article class="admin-cover-row" data-track="' + escapeHtml(tracks[i].name) + '">' +
                    '<strong class="admin-cover-name">' + escapeHtml(tracks[i].name.replace(/\.mp3$/i, '')) + '</strong>' +
                    '<div class="admin-cover-previews">' +
                    '<figure><img class="admin-cover-local" alt="" ' + (tracks[i].cover ? 'src="' + escapeHtml(legacyUrl(tracks[i].cover)) + '"' : 'hidden') + '><figcaption class="admin-cover-local-caption">' + (tracks[i].cover ? 'Uploaded by admin' : 'No uploaded cover') + '</figcaption></figure>' +
                    '<figure><img class="admin-cover-web" alt="" hidden><figcaption class="admin-cover-web-caption">Searching the internet…</figcaption></figure></div>' +
                    '<div class="admin-cover-actions"><label class="secondary-button admin-avatar-label">Replace cover<input class="admin-cover-file" type="file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
                    '<button class="secondary-button admin-cover-paste" type="button" title="Paste a copied image from the clipboard">Paste from clipboard</button>' +
                    '<button class="admin-danger-button admin-cover-delete" type="button"' + (tracks[i].cover ? '' : ' hidden') + '>Remove uploaded cover</button>' +
                    '<small class="admin-cover-row-status" role="status"></small></div></article>';
            }
            list.innerHTML = html;
            var rows = list.querySelectorAll('.admin-cover-row');
            for (var r = 0; r < rows.length; r++) {
                bindRow(rows[r]);
            }
        }

        function bindRow(row) {
            var track = row.getAttribute('data-track');
            var rowStatus = row.querySelector('.admin-cover-row-status');
            var webImage = row.querySelector('.admin-cover-web');
            var webCaption = row.querySelector('.admin-cover-web-caption');
            findItunesArtwork(parseTrackName(track), function (url) {
                if (url) {
                    webImage.src = url;
                    webImage.hidden = false;
                    webCaption.textContent = 'Found on the internet';
                } else {
                    webCaption.textContent = 'Nothing found on the internet';
                }
            });
            function saveCroppedCover(blob, done) {
                var formData = new FormData();
                formData.append('avatar', blob, 'cover.jpg');
                rowStatus.textContent = 'Uploading…';
                request('POST', rootUrl('admin_tools.php?action=track_cover&track=' + encodeURIComponent(track)), formData, {
                    Authorization: 'Bearer ' + getToken()
                }, function (code, responseText) {
                    var data = null;
                    try { data = JSON.parse(responseText); } catch (error) { data = null; }
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        rowStatus.textContent = 'The cover could not be saved' + (data && data.error ? ' (' + data.error + ')' : '') + '.';
                        done(false);
                        return;
                    }
                    done(true);
                    resetLocalCovers();
                    search();
                });
            }
            function openCropperFor(file) {
                if (!file) {
                    return;
                }
                var fileType = file.type || 'image/png';
                if (!/^image\/(jpeg|png|gif|webp|bmp)$/.test(fileType) || file.size > 10485760) {
                    rowStatus.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
                    return;
                }
                rowStatus.textContent = 'Reading image…';
                openCoverCropper(row, file, function (message) {
                    rowStatus.textContent = message;
                }, saveCroppedCover);
            }
            row.querySelector('.admin-cover-file').addEventListener('change', function () {
                var input = this;
                var file = input.files && input.files.length ? input.files[0] : null;
                input.value = '';
                openCropperFor(file);
            });
            var pasteBtn = row.querySelector('.admin-cover-paste');
            if (pasteBtn) {
                pasteBtn.addEventListener('click', function () {
                    rowStatus.textContent = 'Reading the clipboard…';
                    readClipboardImage(function (blob) {
                        openCropperFor(blob);
                    }, function (message) {
                        rowStatus.textContent = message;
                    });
                });
            }
            row.querySelector('.admin-cover-delete').addEventListener('click', function () {
                if (!window.confirm('Remove the uploaded cover? The site will use the internet search again.')) {
                    return;
                }
                rowStatus.textContent = 'Removing…';
                requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({ action: 'track_cover_delete', track: track }), getToken(), function (code, data) {
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        rowStatus.textContent = 'The cover could not be removed.';
                        return;
                    }
                    resetLocalCovers();
                    search();
                });
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            search();
        });
    }

    function openCoverCropper(row, file, report, onSave) {
        var old = row.querySelector('.admin-cover-cropper');
        if (old) {
            old.parentNode.removeChild(old);
        }
        if (!/^image\/(jpeg|png|gif|webp|bmp)$/.test(file.type || 'image/png') || file.size > 10485760) {
            report('Use a JPEG, PNG or GIF under 10 MB.');
            return;
        }
        var reader = new FileReader();
        reader.onerror = function () {
            report('The selected image could not be read.');
        };
        reader.onload = function () {
            var image = new Image();
            image.onerror = function () {
                report('The selected image could not be opened.');
            };
            image.onload = function () {
                if (image.width * image.height > 40000000 || image.width > 10000 || image.height > 10000) {
                    report('This image resolution is too large to process.');
                    return;
                }
                startCropper(image);
            };
            image.src = reader.result;
        };
        reader.readAsDataURL(file);

        function startCropper(image) {
            var size = 600;
            var box = document.createElement('div');
            box.className = 'admin-cover-cropper';
            box.innerHTML = '<canvas class="admin-cover-canvas" width="' + size + '" height="' + size + '" aria-label="Cover crop area"></canvas>' +
                '<div class="admin-cover-cropper-tools"><label>Zoom <input class="admin-cover-zoom" type="range" min="1" max="4" step="0.01" value="1"></label>' +
                '<small>Drag the image to move it, use the slider or mouse wheel to zoom.</small>' +
                '<div><button class="primary-button admin-cover-crop-save" type="button">Save cover</button> ' +
                '<button class="secondary-button admin-cover-crop-cancel" type="button">Cancel</button></div></div>';
            row.appendChild(box);
            report('Position the cover, then press Save cover.');
            var canvas = box.querySelector('canvas');
            var zoom = box.querySelector('.admin-cover-zoom');
            var context = canvas.getContext('2d');
            var baseScale = Math.max(size / image.width, size / image.height);
            var scale = 1;
            var offsetX = (size - image.width * baseScale) / 2;
            var offsetY = (size - image.height * baseScale) / 2;
            var pointer = null;

            function draw() {
                var width = image.width * baseScale * scale;
                var height = image.height * baseScale * scale;
                offsetX = Math.min(0, Math.max(size - width, offsetX));
                offsetY = Math.min(0, Math.max(size - height, offsetY));
                context.fillStyle = '#fff';
                context.fillRect(0, 0, size, size);
                context.imageSmoothingEnabled = true;
                context.imageSmoothingQuality = 'high';
                context.drawImage(image, offsetX, offsetY, width, height);
            }

            function setZoom(value) {
                value = Math.min(4, Math.max(1, value));
                var oldScale = baseScale * scale;
                var focusX = (size / 2 - offsetX) / oldScale;
                var focusY = (size / 2 - offsetY) / oldScale;
                scale = value;
                zoom.value = String(value);
                offsetX = size / 2 - focusX * baseScale * scale;
                offsetY = size / 2 - focusY * baseScale * scale;
                draw();
            }

            zoom.addEventListener('input', function () {
                setZoom(parseFloat(zoom.value) || 1);
            });
            canvas.addEventListener('wheel', function (event) {
                event.preventDefault();
                setZoom(scale + (event.deltaY < 0 ? 0.1 : -0.1));
            });
            canvas.addEventListener('pointerdown', function (event) {
                pointer = { x: event.clientX, y: event.clientY };
                canvas.setPointerCapture(event.pointerId);
            });
            canvas.addEventListener('pointermove', function (event) {
                if (!pointer) {
                    return;
                }
                var ratio = size / canvas.getBoundingClientRect().width;
                offsetX += (event.clientX - pointer.x) * ratio;
                offsetY += (event.clientY - pointer.y) * ratio;
                pointer = { x: event.clientX, y: event.clientY };
                draw();
            });
            canvas.addEventListener('pointerup', function () { pointer = null; });
            canvas.addEventListener('pointercancel', function () { pointer = null; });
            box.querySelector('.admin-cover-crop-cancel').addEventListener('click', function () {
                row.removeChild(box);
                report('');
            });
            var saveButton = box.querySelector('.admin-cover-crop-save');
            saveButton.addEventListener('click', function () {
                saveButton.disabled = true;
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        saveButton.disabled = false;
                        report('The cropped cover could not be prepared.');
                        return;
                    }
                    onSave(blob, function (saved) {
                        if (saved && box.parentNode) {
                            box.parentNode.removeChild(box);
                        } else {
                            saveButton.disabled = false;
                        }
                    });
                }, 'image/jpeg', 0.92);
            });
            draw();
        }
    }

    function renderShowLogo(author, className) {
        return '<img class="' + className + '" src="' + escapeHtml(showLogoUrl(author)) +
            '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' + rootUrl('img/shows/noshow2.jpg') + '\'">';
    }

    // Reads an image from the clipboard. Uses the async Clipboard API when available and
    // falls back to the next Ctrl+V paste event when the browser blocks/does not support it.
    function readClipboardImage(onImage, onError) {
        var pasteTimer = null;
        function cleanup() {
            document.removeEventListener('paste', handlePasteEvent, true);
            if (pasteTimer) {
                window.clearTimeout(pasteTimer);
                pasteTimer = null;
            }
        }
        function handlePasteEvent(event) {
            var clipboard = event.clipboardData;
            var items = clipboard && clipboard.items ? clipboard.items : [];
            for (var i = 0; i < items.length; i++) {
                if (items[i].kind === 'file' && items[i].type && items[i].type.indexOf('image/') === 0) {
                    var pasted = items[i].getAsFile();
                    if (pasted) {
                        event.preventDefault();
                        cleanup();
                        onImage(pasted);
                        return;
                    }
                }
            }
            var files = clipboard && clipboard.files ? clipboard.files : [];
            for (var f = 0; f < files.length; f++) {
                if (files[f].type && files[f].type.indexOf('image/') === 0) {
                    event.preventDefault();
                    cleanup();
                    onImage(files[f]);
                    return;
                }
            }
            cleanup();
            if (onError) {
                onError('No image found on the clipboard. Copy an image first, then press Ctrl+V.');
            }
        }
        function waitForPaste(message) {
            document.addEventListener('paste', handlePasteEvent, true);
            if (pasteTimer) {
                window.clearTimeout(pasteTimer);
            }
            pasteTimer = window.setTimeout(cleanup, 30000);
            if (onError) {
                onError(message || 'Press Ctrl+V to paste the copied image.');
            }
        }
        if (!navigator.clipboard || !navigator.clipboard.read) {
            waitForPaste('Your browser does not support clipboard access. Copy an image and press Ctrl+V.');
            return;
        }
        navigator.clipboard.read().then(function (items) {
            for (var i = 0; i < items.length; i++) {
                var types = items[i].types || [];
                for (var t = 0; t < types.length; t++) {
                    if (types[t] === 'image/png' || types[t] === 'image/jpeg' || types[t] === 'image/gif') {
                        (function (item, type) {
                            item.getType(type).then(function (blob) {
                                onImage(blob);
                            }).catch(function () {
                                if (onError) {
                                    onError('Could not read the image from the clipboard.');
                                }
                            });
                        })(items[i], types[t]);
                        return;
                    }
                }
            }
            if (onError) {
                onError('No image found in the clipboard. Copy an image and try again.');
            }
        }).catch(function () {
            waitForPaste('Clipboard permission was blocked. Press Ctrl+V to paste the copied image.');
        });
    }

    function loadShowLogoImageFromBlob(blob, status, onReady) {
        var reader = new FileReader();
        reader.onerror = function () {
            status.textContent = 'The image could not be read.';
        };
        reader.onload = function () {
            var image = new Image();
            image.onerror = function () {
                status.textContent = 'The image could not be opened.';
            };
            image.onload = function () {
                if (image.width * image.height > 40000000 || image.width > 10000 || image.height > 10000) {
                    status.textContent = 'This image resolution is too large to process.';
                    return;
                }
                status.textContent = '';
                onReady(image);
            };
            image.src = reader.result;
        };
        reader.readAsDataURL(blob);
    }

    // Entry point for the "Change logo" file picker: opens the editor first, uploads after saving.
    // endpoint: '' (main admin) or 'resident' (Resident DJ panel).
    function uploadAdminShowLogo(row, input, endpoint) {
        var file = input.files && input.files.length ? input.files[0] : null;
        var status = row ? row.querySelector('.admin-logo-status') : null;
        if (!file || !status) {
            return;
        }
        input.value = '';
        if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
            status.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
            return;
        }
        var author = row.getAttribute('data-author') || '';
        status.textContent = 'Reading image…';
        loadShowLogoImageFromBlob(file, status, function (image) {
            openShowLogoEditor(author, image, status, endpoint);
        });
    }

    function pasteAdminShowLogo(row, endpoint) {
        var status = row ? row.querySelector('.admin-logo-status') : null;
        if (!status) {
            return;
        }
        var author = row.getAttribute('data-author') || '';
        status.textContent = 'Reading the clipboard…';
        readClipboardImage(function (blob) {
            status.textContent = 'Reading image…';
            loadShowLogoImageFromBlob(blob, status, function (image) {
                openShowLogoEditor(author, image, status, endpoint);
            });
        }, function (message) {
            status.textContent = message;
        });
    }

    // Modal editor for square images (show logos, track covers): rotate, zoom (size), drag, crop.
    // options: { title, hint, saveLabel, upload(blob, status, done) } - optional overrides.
    function openShowLogoEditor(author, image, status, endpoint, options) {
        options = options || {};
        var editorTitle = options.title || 'Edit show logo';
        var editorHint = options.hint || 'The logo is saved as a square 512×512 JPEG used on the site.';
        var saveLabel = options.saveLabel || 'Save logo';
        var size = 600;
        var overlay = document.createElement('div');
        overlay.className = 'image-editor-overlay';
        var modal = document.createElement('div');
        modal.className = 'image-editor-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', editorTitle);
        modal.innerHTML =
            '<div class="image-editor-header">' +
            '<h2>' + escapeHtml(editorTitle) + '</h2>' +
            '<button type="button" class="image-editor-close" aria-label="Close">✕</button>' +
            '</div>' +
            '<div class="image-editor-container">' +
            '<div class="image-editor-preview"><canvas id="image-editor-canvas" width="' + size + '" height="' + size + '"></canvas><div class="image-editor-hint">Drag to move · wheel to zoom · Ctrl+V to paste</div></div>' +
            '<div class="image-editor-controls">' +
            '<div class="editor-control-group">' +
            '<label>Rotation:</label>' +
            '<div class="rotation-buttons">' +
            '<button type="button" class="editor-btn" data-rotation="-90">↺ -90°</button>' +
            '<button type="button" class="editor-btn" data-rotation="90">↻ +90°</button>' +
            '</div>' +
            '</div>' +
            '<div class="editor-control-group">' +
            '<label for="editor-scale">Size:</label>' +
            '<input type="range" id="editor-scale" min="1" max="4" step="0.01" value="1">' +
            '<span class="scale-value">100%</span>' +
            '</div>' +
            '<div class="editor-control-group">' +
            '<label>Position:</label>' +
            '<div class="position-buttons">' +
            '<button type="button" class="editor-btn" data-action="center">↺ Center image</button>' +
            '</div>' +
            '</div>' +
            '<p class="admin-cover-hint">' + escapeHtml(editorHint) + '</p>' +
            '</div>' +
            '</div>' +
            '<div class="image-editor-actions">' +
            '<button type="button" class="editor-cancel-btn">Cancel</button>' +
            '<button type="button" class="editor-submit-btn">' + escapeHtml(saveLabel) + '</button>' +
            '</div>';
        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        var canvas = modal.querySelector('#image-editor-canvas');
        var preview = modal.querySelector('.image-editor-preview');
        var context = canvas.getContext('2d');
        var zoomInput = modal.querySelector('#editor-scale');
        var zoomLabel = modal.querySelector('.scale-value');
        var saveButton = modal.querySelector('.editor-submit-btn');
        var state = { rotation: 0, zoom: 1, offsetX: 0, offsetY: 0 };
        var pointer = null;
        var currentImage = image;

        function isSwapped() {
            return Math.abs(state.rotation % 180) === 90;
        }

        function draw() {
            var swapped = isSwapped();
            var naturalWidth = swapped ? currentImage.height : currentImage.width;
            var naturalHeight = swapped ? currentImage.width : currentImage.height;
            var baseScale = Math.max(size / naturalWidth, size / naturalHeight);
            var scale = baseScale * state.zoom;
            var width = currentImage.width * scale;
            var height = currentImage.height * scale;
            var boxWidth = swapped ? height : width;
            var boxHeight = swapped ? width : height;
            var limitX = Math.max(0, (boxWidth - size) / 2);
            var limitY = Math.max(0, (boxHeight - size) / 2);
            state.offsetX = Math.min(limitX, Math.max(-limitX, state.offsetX));
            state.offsetY = Math.min(limitY, Math.max(-limitY, state.offsetY));
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, size, size);
            context.save();
            context.translate(size / 2 + state.offsetX, size / 2 + state.offsetY);
            context.rotate(state.rotation * Math.PI / 180);
            context.imageSmoothingEnabled = true;
            context.imageSmoothingQuality = 'high';
            context.drawImage(currentImage, -width / 2, -height / 2, width, height);
            context.restore();
        }

        // Ctrl+V inside the editor replaces the image being cropped.
        function replaceEditorImage(nextImage) {
            if (!nextImage) {
                return;
            }
            currentImage = nextImage;
            state.rotation = 0;
            state.zoom = 1;
            state.offsetX = 0;
            state.offsetY = 0;
            zoomInput.value = '1';
            zoomLabel.textContent = '100%';
            draw();
        }

        function onEditorPaste(event) {
            var clipboard = event.clipboardData;
            if (!clipboard) {
                return;
            }
            var pasted = null;
            var items = clipboard.items || [];
            for (var i = 0; i < items.length; i++) {
                if (items[i].kind === 'file' && items[i].type && items[i].type.indexOf('image/') === 0) {
                    pasted = items[i].getAsFile();
                    if (pasted) {
                        break;
                    }
                }
            }
            if (!pasted) {
                var files = clipboard.files || [];
                for (var f = 0; f < files.length; f++) {
                    if (files[f].type && files[f].type.indexOf('image/') === 0) {
                        pasted = files[f];
                        break;
                    }
                }
            }
            if (!pasted) {
                return;
            }
            event.preventDefault();
            var reader = new FileReader();
            reader.onload = function () {
                var next = new Image();
                next.onload = function () {
                    if (next.width * next.height > 40000000 || next.width > 10000 || next.height > 10000) {
                        if (status) {
                            status.textContent = 'This image resolution is too large to process.';
                        }
                        return;
                    }
                    if (status) {
                        status.textContent = '';
                    }
                    replaceEditorImage(next);
                };
                next.onerror = function () {
                    if (status) {
                        status.textContent = 'The pasted image could not be opened.';
                    }
                };
                next.src = reader.result;
            };
            reader.readAsDataURL(pasted);
        }

        function setZoom(value) {
            var next = Math.min(4, Math.max(1, parseFloat(value) || 1));
            state.zoom = next;
            zoomInput.value = String(next);
            zoomLabel.textContent = Math.round(next * 100) + '%';
            draw();
        }

        function closeEditor() {
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
            document.removeEventListener('keydown', onKeyDown);
            document.removeEventListener('paste', onEditorPaste);
        }

        function onKeyDown(event) {
            if (event.key === 'Escape') {
                closeEditor();
            }
        }

        zoomInput.addEventListener('input', function () {
            setZoom(this.value);
        });
        canvas.addEventListener('wheel', function (event) {
            event.preventDefault();
            setZoom(state.zoom + (event.deltaY < 0 ? 0.1 : -0.1));
        }, { passive: false });
        canvas.addEventListener('pointerdown', function (event) {
            pointer = { x: event.clientX, y: event.clientY };
            if (canvas.setPointerCapture) {
                try { canvas.setPointerCapture(event.pointerId); } catch (error) { }
            }
            preview.classList.add('is-dragging');
        });
        canvas.addEventListener('pointermove', function (event) {
            if (!pointer) {
                return;
            }
            var rect = canvas.getBoundingClientRect();
            var ratio = rect.width ? size / rect.width : 1;
            state.offsetX += (event.clientX - pointer.x) * ratio;
            state.offsetY += (event.clientY - pointer.y) * ratio;
            pointer = { x: event.clientX, y: event.clientY };
            draw();
        });
        function endPointer() {
            pointer = null;
            preview.classList.remove('is-dragging');
        }
        canvas.addEventListener('pointerup', endPointer);
        canvas.addEventListener('pointercancel', endPointer);

        var rotationButtons = modal.querySelectorAll('[data-rotation]');
        for (var r = 0; r < rotationButtons.length; r++) {
            rotationButtons[r].addEventListener('click', function () {
                state.rotation = (state.rotation + parseInt(this.getAttribute('data-rotation'), 10) + 360) % 360;
                state.offsetX = 0;
                state.offsetY = 0;
                draw();
            });
        }
        modal.querySelector('[data-action="center"]').addEventListener('click', function () {
            state.offsetX = 0;
            state.offsetY = 0;
            draw();
        });
        modal.querySelector('.image-editor-close').addEventListener('click', closeEditor);
        modal.querySelector('.editor-cancel-btn').addEventListener('click', closeEditor);
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                closeEditor();
            }
        });
        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('paste', onEditorPaste);

        saveButton.addEventListener('click', function () {
            saveButton.disabled = true;
            saveButton.textContent = 'Uploading…';
            if (status) {
                status.textContent = 'Uploading…';
            }
            canvas.toBlob(function (blob) {
                if (!blob) {
                    saveButton.disabled = false;
                    saveButton.textContent = saveLabel;
                    if (status) {
                        status.textContent = 'The image could not be prepared.';
                    }
                    return;
                }
                var uploader = typeof options.upload === 'function'
                    ? options.upload
                    : function (uploadBlob, uploadStatus, done) {
                        uploadShowLogoBlob(author, uploadBlob, uploadStatus, done, endpoint);
                    };
                uploader(blob, status, function (saved) {
                    if (!saved) {
                        saveButton.disabled = false;
                        saveButton.textContent = saveLabel;
                        return;
                    }
                    closeEditor();
                });
            }, 'image/jpeg', 0.92);
        });

        draw();
    }

    function uploadShowLogoBlob(author, blob, status, done, endpoint) {
        var formData = new FormData();
        formData.append('avatar', blob, 'logo.jpg');
        var uploadUrl = endpoint === 'resident'
            ? rootUrl('resident_tools.php?action=show_logo&author=' + encodeURIComponent(author))
            : rootUrl('admin_tools.php?action=show_logo&author=' + encodeURIComponent(author));
        request('POST', uploadUrl, formData, {
            Authorization: 'Bearer ' + getToken()
        }, function (code, responseText) {
            var data = null;
            try { data = JSON.parse(responseText); } catch (error) { data = null; }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.textContent = 'The logo could not be saved' + (data && data.error ? ' (' + data.error + ')' : '') + '.';
                }
                done(false);
                return;
            }
            var version = data.version ? String(data.version) : String(new Date().getTime());
            if (window.LRadioConfig) {
                window.LRadioConfig.showLogoVersion = version;
            }
            var base = data.url ? legacyUrl(data.url) : legacyUrl('img/shows/' + encodeURIComponent(author) + '.jpg');
            refreshShowLogoImages(author, base + '?v=' + encodeURIComponent(version));
            if (status) {
                status.textContent = 'Logo saved.';
            }
            showToast('Show logo saved.');
            done(true);
        });
    }

    // The same author may be scheduled on several days: update every logo preview in the admin.
    function refreshShowLogoImages(author, url) {
        var rows = document.querySelectorAll('.admin-show-row');
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].getAttribute('data-author') !== author) {
                continue;
            }
            var images = rows[i].querySelectorAll('.admin-show-logo, .admin-show-logo-large');
            for (var j = 0; j < images.length; j++) {
                images[j].src = url;
            }
        }
    }

    // ---- Resident DJ panel (access level 2) ----
    function residentRequest(method, section, payload, callback) {
        var url = rootUrl('resident_tools.php');
        if (section) {
            url += '?section=' + encodeURIComponent(section);
        }
        requestJson(method, url, payload ? JSON.stringify(payload) : null, getToken(), callback);
    }

    function getResidentErrorMessage(data, status) {
        var code = data && data.error ? data.error : '';
        if (code === 'authentication_required' || code === 'invalid_token' || code === 'token_expired') {
            return 'Your session has expired. Sign in again to continue.';
        }
        if (code === 'resident_required') {
            return 'This section is available for Resident DJ accounts only.';
        }
        if (code === 'show_not_bound') {
            return 'This mixshow is no longer linked to your account. Reload the page.';
        }
        if (code === 'invalid_description') {
            return 'The description is too long (5000 characters maximum) or contains an unsupported character (|).';
        }
        if (code === 'show_not_found') {
            return 'This mixshow was not found in the Air Schedule.';
        }
        if (code === 'storage_unavailable' || code === 'image_storage_unavailable' || code === 'image_save_failed') {
            return 'The server storage is unavailable. Please try again a bit later.';
        }
        if (code === 'invalid_image' || code === 'upload_failed') {
            return 'The image could not be uploaded. Use a JPEG, PNG or GIF under 10 MB.';
        }
        if (code === 'unsupported_image_format') {
            return 'Use a JPEG, PNG or GIF image.';
        }
        if (status === 0) {
            return 'The server could not be reached. Check your connection and try again.';
        }
        return 'The Resident DJ data could not be loaded. Please try again.';
    }

    function applyResidentNotifyBadges() {
        if (getUserLevel() !== 2) {
            return;
        }
        var count = residentNotify.count;
        var link = document.getElementById('account-navigation-link');
        setBadge(link, count);
        setBadge(document.querySelector('[data-admin-section="resident"]'), count);
        if (link) {
            var base = 'User menu: ' + getUserName();
            link.setAttribute('aria-label', count ? base + ', ' + count + ' new comment' + (count === 1 ? '' : 's') : base);
            if (count) {
                link.setAttribute('title', count + ' new comment' + (count === 1 ? '' : 's') + ' on your mixshows');
            } else {
                link.removeAttribute('title');
            }
        }
    }

    function refreshResidentNotifications() {
        if (getUserLevel() !== 2 || !getToken()) {
            return;
        }
        requestJson('GET', rootUrl('resident_tools.php?section=notify'), null, getToken(), function (status, data) {
            if (status !== 200 || !data || !data.ok) {
                return;
            }
            var count = parseInt(data.new_comments, 10) || 0;
            var keys = {};
            var items = data.items || [];
            for (var i = 0; i < items.length; i++) {
                keys[items[i].key] = true;
            }
            var previous = residentNotify.count;
            residentNotify.count = count;
            residentNotify.keys = keys;
            applyResidentNotifyBadges();
            if (count > previous && count > 0) {
                showToast(count === 1 ? 'You have 1 new comment on your mixshow.' : 'You have ' + count + ' new comments on your mixshows.');
            }
        });
    }

    function startResidentNotifications() {
        if (residentNotify.timer) {
            return;
        }
        residentNotify.timer = window.setInterval(refreshResidentNotifications, 60000);
    }

    function markResidentCommentsSeen() {
        if (getUserLevel() !== 2 || !getToken() || !residentNotify.count) {
            return;
        }
        residentNotify.count = 0;
        applyResidentNotifyBadges();
        residentRequest('POST', '', { action: 'mark_seen' }, function () { });
    }

    function loadResidentPanel(panel, requestId) {
        residentRequest('GET', 'shows', null, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderResidentPanelMessage(panel, getResidentErrorMessage(data, status), true);
                return;
            }
            if (typeof data.new_comments === 'number') {
                residentNotify.count = data.new_comments;
                applyResidentNotifyBadges();
            }
            renderResidentPanel(panel, data);
        });
    }

    function renderResidentPanelMessage(panel, message, isError) {
        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">RESIDENT DJ</p><h2>My Mixshows</h2></div></div>' +
            '<div class="notice' + (isError ? ' notice-error' : '') + '">' + escapeHtml(message) + '</div>';
    }

    function renderResidentPanel(panel, data) {
        var shows = data.shows || [];
        var html = '<div class="section-heading"><div><p class="eyebrow">RESIDENT DJ</p><h2>My Mixshows</h2></div>' +
            '<div class="section-actions"><button class="primary-button" type="button" data-action="admin-open" data-admin-section="mix_upload">Upload / manage mixes</button></div></div>' +
            '<p class="admin-cover-hint">Edit the description and logo of your mixshows, moderate comments on your episodes and upload new mixes.</p>';
        if (!shows.length) {
            html += '<div class="empty-state"><p>No mixshow is linked to your account yet. Ask the main admin to link your mixshow in the Users section.</p></div>';
            panel.innerHTML = html;
            return;
        }
        html += '<div class="admin-record-list">';
        for (var i = 0; i < shows.length; i++) {
            var show = shows[i];
            var episodeCount = parseInt(show.episodes, 10) || 0;
            var commentCount = parseInt(show.comments, 10) || 0;
            var newCount = parseInt(show.new_comments, 10) || 0;
            html += '<section class="admin-record resident-show-card admin-show-row" data-author="' + escapeHtml(show.author) + '" data-show-title="' + escapeHtml(show.title) + '">' +
                '<div class="resident-show-head"><h3>' + escapeHtml(show.title) + '</h3>' +
                '<small>' + escapeHtml(show.author) + ' · ' + episodeCount + ' episode' + (episodeCount === 1 ? '' : 's') +
                ' · ' + commentCount + ' comment' + (commentCount === 1 ? '' : 's') +
                (newCount ? ' <span class="resident-new-badge">' + newCount + ' new</span>' : '') + '</small></div>' +
                '<div class="admin-show-photo">' + renderShowLogo(show.author, 'admin-show-logo-large') +
                '<label class="secondary-button admin-avatar-label">Change logo<input class="admin-logo-file" type="file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
                '<button class="secondary-button admin-logo-paste" type="button" title="Paste a copied image from the clipboard">Paste from clipboard</button>' +
                '<small class="admin-logo-status" role="status"></small></div>' +
                '<form class="admin-record resident-description-form" data-resident-description="1">' +
                '<input type="hidden" name="author" value="' + escapeHtml(show.author) + '">' +
                '<input type="hidden" name="title" value="' + escapeHtml(show.title) + '">' +
                '<label class="admin-description-field">Mixshow description<textarea name="description" rows="8" maxlength="5000">' + escapeHtml(show.description || '') + '</textarea></label>' +
                '<button class="primary-button" type="submit">Save description</button>' +
                '<p class="form-status" role="status"></p></form></section>';
        }
        html += '</div>' +
            '<section class="resident-comments-section">' +
            '<div class="section-heading"><div><p class="eyebrow">COMMENTS</p><h2>Comments on my mixes</h2></div></div>' +
            '<p class="form-status resident-comments-status" role="status">Loading comments…</p>' +
            '<div class="admin-record-list resident-comments-list"></div></section>';
        panel.innerHTML = html;
        var logoInputs = panel.querySelectorAll('.admin-logo-file');
        for (var l = 0; l < logoInputs.length; l++) {
            logoInputs[l].addEventListener('change', function () {
                uploadAdminShowLogo(this.closest('.admin-show-row'), this, 'resident');
            });
        }
        var pasteButtons = panel.querySelectorAll('.admin-logo-paste');
        for (var p = 0; p < pasteButtons.length; p++) {
            pasteButtons[p].addEventListener('click', function () {
                pasteAdminShowLogo(this.closest('.admin-show-row'), 'resident');
            });
        }
        loadResidentComments(panel);
    }

    function loadResidentComments(panel) {
        var status = panel.querySelector('.resident-comments-status');
        var list = panel.querySelector('.resident-comments-list');
        if (!list) {
            return;
        }
        adminCommentsRequest('GET', null, function (code, data) {
            if (!panel.isConnected || panel.hidden) {
                return;
            }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.textContent = getResidentErrorMessage(data, code);
                }
                return;
            }
            var tracks = data.tracks || [];
            renderResidentComments(list, tracks);
            var total = 0;
            for (var t = 0; t < tracks.length; t++) {
                total += (tracks[t].comments || []).length;
            }
            if (status) {
                status.textContent = total ? total + ' comment' + (total === 1 ? '' : 's') + ' on your mixes.' : 'There are no comments on your mixes yet.';
            }
            markResidentCommentsSeen();
        });
    }

    function renderResidentComments(list, tracks) {
        var html = '';
        for (var i = 0; i < tracks.length; i++) {
            var track = tracks[i];
            html += '<h3 class="admin-comments-track">' + escapeHtml(track.track) + '</h3>';
            for (var j = track.comments.length - 1; j >= 0; j--) {
                var item = track.comments[j];
                var when = new Date(item.time * 1000).toLocaleString();
                var isNew = !!residentNotify.keys[track.hash + ':' + item.id];
                html += '<form class="admin-chat-row" data-comment-admin="1" data-hash="' + escapeHtml(track.hash) + '" data-id="' + escapeHtml(item.id) + '">' +
                    renderChatAvatar(item.user).replace('class="chat-avatar"', 'class="admin-user-avatar"') +
                    '<div class="admin-chat-body"><div class="admin-chat-meta"><strong>' + escapeHtml(item.user) + '</strong>' +
                    (isNew ? '<span class="resident-new-badge">NEW</span>' : '') +
                    '<time>' + escapeHtml(when) + '</time></div>' +
                    '<p class="admin-chat-text">' + formatChatMessage(item.text) + '</p>' +
                    '<textarea class="admin-chat-edit" name="text" rows="2" maxlength="300" required>' + escapeHtml(item.text) + '</textarea>' +
                    '<p class="form-status" role="status"></p></div>' +
                    '<div class="admin-chat-actions">' +
                    '<button class="admin-chat-icon admin-chat-view-only" type="button" data-action="admin-edit-chat" title="Edit comment" aria-label="Edit comment">&#9998;</button>' +
                    '<button class="primary-button admin-chat-edit-only" type="submit">Save</button>' +
                    '<button class="secondary-button admin-chat-edit-only" type="button" data-action="admin-cancel-chat">Cancel</button>' +
                    '<button class="admin-chat-icon is-danger" type="button" data-action="admin-delete-comment" title="Delete comment" aria-label="Delete comment">&#10005;</button>' +
                    '</div></form>';
            }
        }
        list.innerHTML = html;
        var avatars = list.querySelectorAll('.admin-user-avatar');
        for (var a = 0; a < avatars.length; a++) {
            avatars[a].onerror = handleChatAvatarError;
        }
        bindChatSmileyImageFallbacks(list);
    }

    function submitResidentDescription(form) {
        var status = form.querySelector('.form-status');
        var button = form.querySelector('button[type="submit"]');
        var area = form.querySelector('textarea[name="description"]');
        var authorInput = form.querySelector('input[name="author"]');
        var titleInput = form.querySelector('input[name="title"]');
        if (!area || !authorInput || !titleInput) {
            return;
        }
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Saving…';
        }
        residentRequest('POST', '', {
            action: 'update_description',
            author: authorInput.value,
            title: titleInput.value,
            description: area.value
        }, function (code, data) {
            if (button) {
                button.disabled = false;
            }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.className = 'form-status is-error';
                    status.textContent = getResidentErrorMessage(data, code);
                }
                return;
            }
            if (status) {
                status.className = 'form-status is-success';
                status.textContent = 'Description saved.';
            }
            scheduleCache = null;
            delete feedCache[legacyUrl('data/air_base.txt')];
            showToast('Mixshow description saved.');
        });
    }

    function renderAdminScheduleForm(show, days, presetDay) {
        var isNew = !show;
        var weeks = show ? show.weeks : [1, 1, 1, 1];
        var html = '<form class="admin-record admin-schedule-record" data-admin-submit="' + (isNew ? 'add_schedule' : 'update_schedule') + '">';
        if (!isNew) {
            html += '<input type="hidden" name="index" value="' + show.index + '">';
        }
        html += '<div class="admin-schedule-main">' + (isNew ? '<div class="admin-record-heading"><strong>Add scheduled show</strong><small>Add the logo after saving</small></div>' :
            '<div class="admin-show-photo">' + renderShowLogo(show.author, 'admin-show-logo-large') + '<label class="secondary-button admin-avatar-label">Change logo<input class="admin-logo-file" type="file" accept="image/jpeg,image/png,image/gif" hidden></label>' + '<button class="secondary-button admin-logo-paste" type="button" title="Paste a copied image from the clipboard">Paste from clipboard</button><small class="admin-logo-status" role="status"></small></div>') +
            '<div class="admin-schedule-fields"><label>Day<select name="day">';
        for (var dayIndex = 0; dayIndex < days.length; dayIndex++) {
            html += '<option value="' + (dayIndex + 1) + '"' + ((show ? show.day : presetDay) === dayIndex + 1 ? ' selected' : '') + '>' + days[dayIndex] + '</option>';
        }
        html += '</select></label><label>Time<input name="time" type="time" value="' + escapeHtml(show ? show.time : '12:00') + '" required></label>' +
            '<label>Show title<input name="title" maxlength="200" value="' + escapeHtml(show ? show.title : '') + '" required></label>' +
            '<label>DJ / author<input name="author" maxlength="120"             value="' + escapeHtml(show ? show.author : '') + '"></label></div></div>' +
            '<fieldset class="admin-week-fields"><legend>Broadcast weeks</legend>';
        for (var weekIndex = 0; weekIndex < 4; weekIndex++) {
            html += '<label><input type="checkbox" name="week' + weekIndex + '"' + (parseInt(weeks[weekIndex], 10) === 1 ? ' checked' : '') + '> Week ' + (weekIndex + 1) + '</label>';
        }
        html += '</fieldset><label class="admin-description-field">Description<textarea name="description" rows="8" maxlength="5000">' + escapeHtml(show ? show.description : '') + '</textarea></label>' +
            '<button class="primary-button" type="submit">' + (isNew ? 'Add show' : 'Save show') + '</button>';
        if (!isNew) {
            html += '<button class="admin-danger-button" type="button" data-action="admin-delete-schedule" data-index="' + show.index + '">Delete show</button>';
        }
        return html + '<p class="form-status" role="status"></p></form>';
    }

    // ---- Mixshow upload page (Resident DJ and admin) ----
    var mixUploadState = { token: '', info: null, selectedShow: '' };

    function getMixUploadErrorMessage(data, status) {
        var code = data && data.error ? data.error : '';
        if (code === 'no_bound_show') {
            return 'No mixshow is linked to your account yet. Ask the main admin to link a mixshow in the Users section.';
        }
        if (code === 'file_too_large') {
            var limitMb = data && data.limit ? Math.round(data.limit / 1048576) : 0;
            return 'The file is too large for the server' + (limitMb ? ' (' + limitMb + ' MB max per request)' : '') + '. Try a smaller MP3 file.';
        }
        if (code === 'not_mp3') {
            return 'This is not an MP3 file. Only MP3 files with a bitrate of at least 128 kbps are accepted.';
        }
        if (code === 'bitrate_too_low') {
            return 'The MP3 bitrate is ' + (data && data.bitrate ? data.bitrate : '?') + ' kbps. At least 128 kbps is required.';
        }
        if (code === 'empty_file' || code === 'upload_failed') {
            return 'The file could not be uploaded. Please choose the file again.';
        }
        if (code === 'invalid_number') {
            return 'The episode number must contain digits only (up to 6 digits).';
        }
        if (code === 'invalid_time') {
            return 'Choose the date and time when the mix becomes available.';
        }
        if (code === 'not_scheduled') {
            return 'This mix is already published, so its publication time can no longer be changed.';
        }
        if (code === 'episode_exists') {
            return 'A mix with this file name already exists. Change the number or the extra title.';
        }
        if (code === 'upload_not_found') {
            return 'The uploaded file has expired. Choose the MP3 file again.';
        }
        if (code === 'upload_forbidden') {
            return 'This upload belongs to another account. Choose the MP3 file again.';
        }
        if (code === 'show_unknown') {
            return 'The mixshow of this episode could not be recognised, so it cannot be renamed.';
        }
        if (code === 'mix_forbidden') {
            return 'This mix belongs to another mixshow.';
        }
        if (code === 'cover_index_unavailable') {
            return 'The cover index is unavailable on the server. Please try again a bit later.';
        }
        return getResidentErrorMessage(data, status);
    }

    function loadMixUploadPanel(panel, requestId) {
        residentRequest('GET', 'upload', null, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderMixUploadPanelMessage(panel, getMixUploadErrorMessage(data, status), true);
                return;
            }
            renderMixUploadPanel(panel, data);
        });
    }

    function renderMixUploadPanelMessage(panel, message, isError) {
        var eyebrow = getUserLevel() === 1 ? 'ADMINISTRATION' : 'RESIDENT DJ';
        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">' + eyebrow + '</p><h2>Upload Mixshow</h2></div></div>' +
            '<div class="notice' + (isError ? ' notice-error' : '') + '">' + escapeHtml(message) + '</div>';
    }

    function mixUploadSelectedShow(panel) {
        var data = mixUploadState.data || {};
        var shows = data.shows || [];
        var select = panel.querySelector('.mix-upload-show-select');
        var index = 0;
        if (select) {
            index = parseInt(select.value, 10) || 0;
        }
        return shows[index] || null;
    }

    function mixUploadFileName(panel) {
        var show = mixUploadSelectedShow(panel);
        if (!show) {
            return '';
        }
        var numberInput = panel.querySelector('.mix-upload-number');
        var extraInput = panel.querySelector('.mix-upload-extra');
        var number = numberInput ? numberInput.value.replace(/[^0-9]/g, '').slice(0, 6) : '';
        var extra = extraInput ? extraInput.value.replace(/\s+/g, ' ').trim() : '';
        var base = show.author + ' - ' + show.title;
        if (number) {
            base += ' ' + number;
        }
        if (extra) {
            base += ' ' + extra;
        }
        return base + '.mp3';
    }

    function mixUploadUpdatePreview(panel) {
        var preview = panel.querySelector('.mix-upload-name');
        if (preview) {
            preview.textContent = mixUploadFileName(panel);
        }
    }

    function mixUploadRefreshShowFields(panel) {
        var show = mixUploadSelectedShow(panel);
        if (!show) {
            return;
        }
        var authorInput = panel.querySelector('.mix-upload-author');
        var titleInput = panel.querySelector('.mix-upload-title');
        var whenInput = panel.querySelector('.mix-upload-when');
        var hint = panel.querySelector('.mix-upload-schedule-hint');
        if (authorInput) {
            authorInput.value = show.author;
        }
        if (titleInput) {
            titleInput.value = show.title;
        }
        if (whenInput && show.next_air) {
            whenInput.value = show.next_air;
        }
        if (hint) {
            hint.textContent = show.next_air
                ? 'Default time: the nearest broadcast of this show in the Air Schedule — ' +
                    (show.next_air_label || show.next_air) + '. The mix appears in the podcast list at this time.'
                : 'No upcoming broadcast found in the Air Schedule. Choose the date and time manually.';
        }
        mixUploadUpdatePreview(panel);
    }

    function mixUploadShowKey(show) {
        return String((show && show.author) || '').toLowerCase() + '|' + String((show && show.title) || '').toLowerCase();
    }

    function mixUploadMixesForShow(panel) {
        var data = mixUploadState.data || {};
        var mixes = data.mixes || [];
        var show = mixUploadSelectedShow(panel);
        if (!show) {
            return [];
        }
        var author = String(show.author || '').toLowerCase();
        var title = String(show.title || '').toLowerCase();
        var filtered = [];
        for (var i = 0; i < mixes.length; i++) {
            var mix = mixes[i];
            if (String(mix.show_author || '').toLowerCase() === author &&
                    String(mix.show_title || '').toLowerCase() === title) {
                filtered.push(mix);
            }
        }
        return filtered;
    }

    function mixUploadUpdateMixesForShow(panel) {
        var show = mixUploadSelectedShow(panel);
        var label = panel.querySelector('.mix-upload-list-show');
        if (label) {
            label.textContent = show ? (show.title + ' — ' + show.author) : '';
        }
        mixUploadState.selectedShow = show ? mixUploadShowKey(show) : '';
        renderMixUploadList(panel, mixUploadMixesForShow(panel));
    }

    function renderMixUploadPanel(panel, data) {
        mixUploadState.data = data;
        mixUploadState.token = '';
        mixUploadState.info = null;
        var shows = data.shows || [];
        var isAdmin = !!data.is_admin;
        var eyebrow = isAdmin ? 'ADMINISTRATION' : 'RESIDENT DJ';
        var html = '<div class="section-heading"><div><p class="eyebrow">' + eyebrow + '</p><h2>Upload Mixshow</h2></div></div>';
        if (!shows.length) {
            html += '<div class="notice">No mixshow is linked to your account yet. Ask the main admin to link a mixshow in the Users section.</div>';
            panel.innerHTML = html;
            return;
        }
        html += '<section class="mix-upload-card"><div class="section-heading"><div><p class="eyebrow">STEP 1</p><h3>Choose an MP3 file</h3></div></div>' +
            '<p class="admin-cover-hint">Only MP3 files with a bitrate of 128 kbps or higher are accepted (up to 500 MB). The file is uploaded to a temporary folder on the site in small parts, so large mixes are fine.</p>';
        if (shows.length > 1) {
            html += '<label class="mix-upload-field">Mixshow<select class="mix-upload-show-select">';
            for (var s = 0; s < shows.length; s++) {
                html += '<option value="' + s + '">' + escapeHtml(shows[s].title) + ' — ' + escapeHtml(shows[s].author) + '</option>';
            }
            html += '</select></label>';
        } else {
            html += '<p class="mix-upload-fixed-show"><span>Author:</span> <strong>' + escapeHtml(shows[0].author) +
                '</strong> · <span>Show:</span> <strong>' + escapeHtml(shows[0].title) + '</strong></p>';
        }
        html += '<div class="mix-upload-pick"><label class="secondary-button admin-avatar-label mix-upload-file-label">Choose MP3 file' +
            '<input type="file" class="mix-upload-file" accept="audio/mpeg,.mp3" hidden></label>' +
            '<span class="mix-upload-file-name"></span></div>' +
            '<div class="mix-upload-progress" hidden><div class="mix-upload-progress-bar"></div></div>' +
            '<p class="form-status mix-upload-status" role="status"></p></section>' +
            '<section class="mix-upload-details" hidden>' +
            '<div class="section-heading"><div><p class="eyebrow">STEP 2</p><h3>Mix details</h3></div></div>' +
            '<div class="admin-record mix-upload-details-grid">' +
            '<label>Author<input class="mix-upload-author" type="text" readonly></label>' +
            '<label>Show title<input class="mix-upload-title" type="text" readonly></label>' +
            '<label>Episode number<input class="mix-upload-number" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="e.g. 113"></label>' +
            '<label>Extra title<input class="mix-upload-extra" type="text" maxlength="120" placeholder="Optional text after the number"></label>' +
            '<label>Available from (Cyprus time)<input class="mix-upload-when" type="datetime-local"></label>' +
            '</div>' +
            '<p class="mix-upload-preview">File name: <code class="mix-upload-name"></code></p>' +
            '<p class="admin-cover-hint mix-upload-schedule-hint"></p>' +
            '<div class="mix-upload-cover">' +
            '<span class="mix-upload-cover-thumb" hidden><img alt=""></span>' +
            '<span class="mix-upload-cover-caption">Cover: the mixshow logo is used by default. You can attach a separate cover for this mix.</span>' +
            '<label class="secondary-button admin-avatar-label">Change cover<input class="mix-upload-cover-file" type="file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
            '<button class="secondary-button mix-upload-cover-paste" type="button">Paste cover</button>' +
            '<button class="admin-danger-button mix-upload-cover-remove" type="button" hidden>Remove cover</button>' +
            '</div>' +
            '<div class="mix-upload-apply-row">' +
            '<button class="primary-button mix-upload-apply" type="button" disabled>Publish mix</button>' +
            '<button class="secondary-button mix-upload-reset" type="button">Choose another file</button>' +
            '<button class="admin-danger-button mix-upload-delete-file" type="button">Delete uploaded file</button>' +
            '</div>' +
            '<p class="form-status mix-upload-apply-status" role="status"></p></section>' +
            '<section class="mix-upload-list-section"><div class="section-heading"><div><p class="eyebrow">MIXES</p><h3>Mixes of the show</h3></div>' +
            '<span class="analytics-footnote mix-upload-count"></span></div>' +
            '<p class="admin-cover-hint">Showing mixes of <strong class="mix-upload-list-show"></strong>. Up to ' +
            (parseInt(data.max_mixes, 10) || 5) + ' mixes per show — when a new mix is published, the oldest one is removed automatically. Edit the episode number/extra title or delete a mix (the file, signature and comments are removed).' +
            '</p><div class="mix-upload-list"></div><p class="form-status mix-upload-list-status" role="status"></p></section>';
        panel.innerHTML = html;
        var showSelect = panel.querySelector('.mix-upload-show-select');
        if (showSelect && mixUploadState.selectedShow) {
            for (var si = 0; si < shows.length; si++) {
                if (mixUploadShowKey(shows[si]) === mixUploadState.selectedShow) {
                    showSelect.value = String(si);
                    break;
                }
            }
        }
        bindMixUploadPanel(panel);
        mixUploadUpdateMixesForShow(panel);
    }

    function formatMixDuration(seconds) {
        seconds = parseInt(seconds, 10) || 0;
        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        var secs = seconds % 60;
        return (hours ? hours + ':' + ('0' + minutes).slice(-2) : String(minutes)) + ':' + ('0' + secs).slice(-2);
    }

    function resetMixUploadForm(panel) {
        mixUploadState.token = '';
        mixUploadState.info = null;
        var details = panel.querySelector('.mix-upload-details');
        if (details) {
            details.hidden = true;
        }
        var status = panel.querySelector('.mix-upload-status');
        if (status) {
            status.className = 'form-status mix-upload-status';
            status.textContent = '';
        }
        var applyStatus = panel.querySelector('.mix-upload-apply-status');
        if (applyStatus) {
            applyStatus.className = 'form-status mix-upload-apply-status';
            applyStatus.textContent = '';
        }
        var progress = panel.querySelector('.mix-upload-progress');
        if (progress) {
            progress.hidden = true;
        }
        var fileName = panel.querySelector('.mix-upload-file-name');
        if (fileName) {
            fileName.textContent = '';
        }
        applyMixUploadCover(panel, '');
    }

    function cancelMixUploadFile(panel) {
        var token = mixUploadState.token;
        if (token) {
            residentRequest('POST', '', { action: 'mix_cancel_upload', token: token }, function () { });
        }
        resetMixUploadForm(panel);
        showToast('Uploaded file deleted.');
    }

    function mixUploadShowDetails(panel) {
        var details = panel.querySelector('.mix-upload-details');
        if (!details) {
            return;
        }
        details.hidden = false;
        mixUploadRefreshShowFields(panel);
        applyMixUploadCover(panel, (mixUploadState.info && mixUploadState.info.cover) || '');
        var applyBtn = panel.querySelector('.mix-upload-apply');
        if (applyBtn) {
            applyBtn.disabled = false;
        }
        var applyStatus = panel.querySelector('.mix-upload-apply-status');
        if (applyStatus) {
            applyStatus.className = 'form-status mix-upload-apply-status';
            applyStatus.textContent = '';
        }
        var numberInput = panel.querySelector('.mix-upload-number');
        if (numberInput) {
            numberInput.focus();
        }
    }

    // Cover of the mix that is still in the upload form: shown instead of the mixshow logo.
    function applyMixUploadCover(panel, coverUrl) {
        var thumb = panel.querySelector('.mix-upload-cover-thumb');
        var image = thumb ? thumb.querySelector('img') : null;
        var caption = panel.querySelector('.mix-upload-cover-caption');
        var removeBtn = panel.querySelector('.mix-upload-cover-remove');
        var hasCover = !!coverUrl;
        if (thumb && image) {
            if (hasCover) {
                image.src = legacyUrl(coverUrl) + '&t=' + new Date().getTime();
                thumb.hidden = false;
            } else {
                image.removeAttribute('src');
                thumb.hidden = true;
            }
        }
        if (caption) {
            caption.textContent = hasCover
                ? 'Own cover attached to this mix (instead of the mixshow logo).'
                : 'Cover: the mixshow logo is used by default. You can attach a separate cover for this mix.';
        }
        if (removeBtn) {
            removeBtn.hidden = !hasCover;
        }
        if (mixUploadState.info) {
            mixUploadState.info.cover = coverUrl || '';
        }
    }

    function openMixUploadCoverEditor(panel, image) {
        var status = panel.querySelector('.mix-upload-apply-status');
        var token = mixUploadState.token || '';
        openShowLogoEditor(token, image, status, '', {
            title: 'Edit mix cover',
            hint: 'The cover is saved as a square 600×600 JPEG and is used for this mix instead of the mixshow logo.',
            saveLabel: 'Save cover',
            upload: function (blob, uploadStatus, done) {
                var formData = new FormData();
                formData.append('avatar', blob, 'cover.jpg');
                request('POST', rootUrl('resident_tools.php?action=mix_upload_cover&token=' + encodeURIComponent(token)), formData, {
                    Authorization: 'Bearer ' + getToken()
                }, function (code, responseText) {
                    var data = null;
                    try { data = JSON.parse(responseText); } catch (error) { data = null; }
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (uploadStatus) {
                            uploadStatus.textContent = getMixUploadErrorMessage(data, code);
                        }
                        done(false);
                        return;
                    }
                    applyMixUploadCover(panel, data.cover || '');
                    resetLocalCovers();
                    if (uploadStatus) {
                        uploadStatus.textContent = '';
                    }
                    showToast('Cover saved for this mix.');
                    done(true);
                });
            }
        });
    }

    function mixUploadRandomToken() {
        var hex = '';
        if (window.crypto && window.crypto.getRandomValues) {
            var bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            for (var i = 0; i < bytes.length; i++) {
                hex += ('0' + bytes[i].toString(16)).slice(-2);
            }
            return hex;
        }
        while (hex.length < 32) {
            hex += Math.floor(Math.random() * 16).toString(16);
        }
        return hex;
    }

    // The file is uploaded in 1 MB chunks, so PHP upload_max_filesize / post_max_size cannot block large mixes.
    function uploadMixTempFile(panel, file) {
        var status = panel.querySelector('.mix-upload-status');
        var progress = panel.querySelector('.mix-upload-progress');
        var bar = panel.querySelector('.mix-upload-progress-bar');
        var details = panel.querySelector('.mix-upload-details');
        if (details) {
            details.hidden = true;
        }
        if (!/\.mp3$/i.test(file.name)) {
            if (status) {
                status.className = 'form-status is-error mix-upload-status';
                status.textContent = 'Only MP3 files are accepted.';
            }
            return;
        }
        if (!file.size) {
            if (status) {
                status.className = 'form-status is-error mix-upload-status';
                status.textContent = 'The file is empty.';
            }
            return;
        }
        if (file.size > 524288000) {
            if (status) {
                status.className = 'form-status is-error mix-upload-status';
                status.textContent = 'The file is too large (max 500 MB).';
            }
            return;
        }
        if (mixUploadState.token) {
            residentRequest('POST', '', { action: 'mix_cancel_upload', token: mixUploadState.token }, function () { });
        }
        mixUploadState.token = '';
        mixUploadState.info = null;
        if (progress) {
            progress.hidden = false;
        }
        if (bar) {
            bar.style.width = '0%';
        }
        if (status) {
            status.className = 'form-status mix-upload-status';
            status.textContent = 'Uploading…';
        }
        var token = mixUploadRandomToken();
        var chunkSize = 1024 * 1024;
        var chunks = Math.ceil(file.size / chunkSize) || 1;
        var index = 0;
        var uploadedBytes = 0;

        function setProgress(percent) {
            if (bar) {
                bar.style.width = percent + '%';
            }
            if (status) {
                status.textContent = 'Uploading… ' + percent + '%';
            }
        }

        function fail(data, httpStatus) {
            if (progress) {
                progress.hidden = true;
            }
            if (status) {
                status.className = 'form-status is-error mix-upload-status';
                status.textContent = getMixUploadErrorMessage(data, httpStatus);
            }
        }

        function sendNextChunk() {
            var start = index * chunkSize;
            var end = Math.min(file.size, start + chunkSize);
            var part = file.slice(start, end);
            var formData = new FormData();
            formData.append('chunk', part, 'chunk.bin');
            var xhr = new XMLHttpRequest();
            xhr.open('POST', rootUrl('resident_tools.php?action=mix_upload_chunk&token=' + token +
                '&index=' + index + '&chunks=' + chunks + '&filename=' + encodeURIComponent(file.name)), true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Authorization', 'Bearer ' + getToken());
            xhr.upload.onprogress = function (event) {
                if (event.lengthComputable) {
                    var loaded = uploadedBytes + Math.min(event.loaded, end - start);
                    setProgress(Math.max(0, Math.min(100, Math.round((loaded / file.size) * 100))));
                }
            };
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) {
                    return;
                }
                var data = null;
                try { data = JSON.parse(xhr.responseText); } catch (error) { data = null; }
                if (xhr.status < 200 || xhr.status >= 300 || !data || !data.ok) {
                    fail(data, xhr.status);
                    return;
                }
                uploadedBytes = end;
                index++;
                if (index < chunks) {
                    sendNextChunk();
                    return;
                }
                mixUploadState.token = data.token || token;
                mixUploadState.info = data;
                if (status) {
                    status.className = 'form-status is-success mix-upload-status';
                    status.textContent = 'Uploaded: ' + (data.filename || file.name) + ' · ' + data.bitrate + ' kbps' +
                        (data.duration ? ' · ' + formatMixDuration(data.duration) : '');
                }
                mixUploadShowDetails(panel);
            };
            xhr.onerror = function () {
                fail(null, 0);
            };
            xhr.send(formData);
        }

        sendNextChunk();
    }

    function applyMixUpload(panel) {
        var show = mixUploadSelectedShow(panel);
        var token = mixUploadState.token;
        var status = panel.querySelector('.mix-upload-apply-status');
        var button = panel.querySelector('.mix-upload-apply');
        if (!show || !token) {
            if (status) {
                status.className = 'form-status is-error mix-upload-apply-status';
                status.textContent = 'Choose and upload an MP3 file first.';
            }
            return;
        }
        var numberInput = panel.querySelector('.mix-upload-number');
        var extraInput = panel.querySelector('.mix-upload-extra');
        var whenInput = panel.querySelector('.mix-upload-when');
        var number = numberInput ? numberInput.value.replace(/[^0-9]/g, '') : '';
        var extra = extraInput ? extraInput.value.trim() : '';
        if (!whenInput || !whenInput.value) {
            if (status) {
                status.className = 'form-status is-error mix-upload-apply-status';
                status.textContent = 'Choose the date and time when the mix becomes available.';
            }
            return;
        }
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.className = 'form-status mix-upload-apply-status';
            status.textContent = 'Publishing…';
        }
        residentRequest('POST', '', {
            action: 'mix_apply',
            token: token,
            author: show.author,
            title: show.title,
            number: number,
            extra: extra,
            activate_local: whenInput.value
        }, function (code, data) {
            if (button) {
                button.disabled = false;
            }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.className = 'form-status is-error mix-upload-apply-status';
                    status.textContent = getMixUploadErrorMessage(data, code);
                }
                return;
            }
            podcastCache = null;
            delete feedCache[legacyUrl('data/main.txt')];
            var removed = data.removed || [];
            var message = (data.queued ? 'Mix scheduled: ' : 'Mix published: ') + data.title;
            if (removed.length) {
                message += '. Oldest mix removed: ' + removed.join(', ');
            }
            showToast(message);
            mixUploadState.token = '';
            mixUploadState.info = null;
            loadMixUploadPanel(panel, adminSectionRequest);
        });
    }

    function bindMixUploadPanel(panel) {
        var select = panel.querySelector('.mix-upload-show-select');
        if (select) {
            select.addEventListener('change', function () {
                mixUploadRefreshShowFields(panel);
                mixUploadUpdateMixesForShow(panel);
            });
        }
        var fileInput = panel.querySelector('.mix-upload-file');
        if (fileInput) {
            fileInput.addEventListener('change', function () {
                var file = this.files && this.files.length ? this.files[0] : null;
                this.value = '';
                if (!file) {
                    return;
                }
                var fileName = panel.querySelector('.mix-upload-file-name');
                if (fileName) {
                    fileName.textContent = file.name;
                }
                uploadMixTempFile(panel, file);
            });
        }
        var numberInput = panel.querySelector('.mix-upload-number');
        if (numberInput) {
            numberInput.addEventListener('input', function () {
                var digits = this.value.replace(/[^0-9]/g, '').slice(0, 6);
                if (digits !== this.value) {
                    this.value = digits;
                }
                mixUploadUpdatePreview(panel);
            });
        }
        var extraInput = panel.querySelector('.mix-upload-extra');
        if (extraInput) {
            extraInput.addEventListener('input', function () {
                mixUploadUpdatePreview(panel);
            });
        }
        var applyBtn = panel.querySelector('.mix-upload-apply');
        if (applyBtn) {
            applyBtn.addEventListener('click', function () {
                applyMixUpload(panel);
            });
        }
        var resetBtn = panel.querySelector('.mix-upload-reset');
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                resetMixUploadForm(panel);
            });
        }
        bindMixUploadCover(panel);
        var deleteFileBtn = panel.querySelector('.mix-upload-delete-file');
        if (deleteFileBtn) {
            deleteFileBtn.addEventListener('click', function () {
                if (!mixUploadState.token && !mixUploadState.info) {
                    resetMixUploadForm(panel);
                    return;
                }
                if (!window.confirm('Delete the uploaded file from the server? You will need to choose and upload it again.')) {
                    return;
                }
                cancelMixUploadFile(panel);
            });
        }
    }

    // Cover actions for the mix that is still in the form (before publishing).
    function bindMixUploadCover(panel) {
        var status = panel.querySelector('.mix-upload-apply-status');
        function needFile() {
            if (mixUploadState.token) {
                return true;
            }
            if (status) {
                status.className = 'form-status is-error mix-upload-apply-status';
                status.textContent = 'Upload the MP3 file first.';
            }
            return false;
        }
        var coverFile = panel.querySelector('.mix-upload-cover-file');
        if (coverFile) {
            coverFile.addEventListener('change', function () {
                var input = this;
                var file = input.files && input.files.length ? input.files[0] : null;
                input.value = '';
                if (!file || !needFile()) {
                    return;
                }
                if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
                    if (status) {
                        status.className = 'form-status is-error mix-upload-apply-status';
                        status.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
                    }
                    return;
                }
                loadShowLogoImageFromBlob(file, status, function (image) {
                    openMixUploadCoverEditor(panel, image);
                });
            });
        }
        var pasteBtn = panel.querySelector('.mix-upload-cover-paste');
        if (pasteBtn) {
            pasteBtn.addEventListener('click', function () {
                if (!needFile()) {
                    return;
                }
                if (status) {
                    status.textContent = 'Reading the clipboard…';
                }
                readClipboardImage(function (blob) {
                    loadShowLogoImageFromBlob(blob, status, function (image) {
                        openMixUploadCoverEditor(panel, image);
                    });
                }, function (message) {
                    if (status) {
                        status.textContent = message;
                    }
                });
            });
        }
        var removeBtn = panel.querySelector('.mix-upload-cover-remove');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                var token = mixUploadState.token;
                if (!token || !window.confirm('Remove the cover of this mix?')) {
                    return;
                }
                residentRequest('POST', '', { action: 'mix_cover_delete', token: token }, function (code, data) {
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (status) {
                            status.textContent = getMixUploadErrorMessage(data, code);
                        }
                        return;
                    }
                    applyMixUploadCover(panel, '');
                    resetLocalCovers();
                    showToast('Cover removed. The mixshow logo is used again.');
                });
            });
        }
    }

    function renderMixUploadList(panel, mixes) {
        var list = panel.querySelector('.mix-upload-list');
        var count = panel.querySelector('.mix-upload-count');
        if (!list) {
            return;
        }
        if (count) {
            count.textContent = mixes.length ? mixes.length + ' mix' + (mixes.length === 1 ? '' : 'es') : '';
        }
        if (!mixes.length) {
            list.innerHTML = '<div class="empty-state"><p>There are no mixes for this show yet.</p></div>';
            return;
        }
        var html = '';
        for (var i = 0; i < mixes.length; i++) {
            var mix = mixes[i];
            var when = mix.activate_at ? new Date(mix.activate_at * 1000).toLocaleString() : '';
            var scheduledLabel = mix.activate_local ? mix.activate_local.replace('T', ' ') + ' (Cyprus)' : when;
            var statusLabel = mix.status === 'scheduled' ? 'Scheduled: ' + scheduledLabel : 'Active · ' + when;
            var showLine = mix.show_title ? (mix.show_title + (mix.show_author ? ' · ' + mix.show_author : '')) : 'Unrecognised show';
            var coverUrl = mix.cover ? legacyUrl(mix.cover) : '';
            var defaultCover = showLogoUrl(mix.show_author || '');
            html += '<article class="mix-upload-row" data-name="' + escapeHtml(mix.name) + '">' +
                '<div class="mix-upload-row-main">' +
                '<strong title="' + escapeHtml(mix.name) + '">' + escapeHtml(mix.title) + '</strong>' +
                '<small>' + escapeHtml(showLine) + ' · <span class="mix-upload-status-badge' + (mix.status === 'scheduled' ? ' is-scheduled' : '') + '">' +
                escapeHtml(statusLabel) + '</span>' + (mix.likes ? ' · ♥ ' + (parseInt(mix.likes, 10) || 0) : '') + '</small>' +
                '<div class="mix-upload-cover mix-upload-row-cover">' +
                '<span class="mix-upload-cover-thumb" data-default="' + escapeHtml(defaultCover) + '">' +
                '<img src="' + escapeHtml(coverUrl || defaultCover) + '" alt="" loading="lazy"></span>' +
                '<span class="mix-upload-cover-caption">' + (coverUrl ? 'Own cover' : 'Mixshow logo (default)') + '</span>' +
                '<label class="secondary-button admin-avatar-label">Change cover<input type="file" class="mix-upload-row-cover-file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
                '<button class="secondary-button mix-upload-row-cover-paste" type="button">Paste cover</button>' +
                '<button class="admin-danger-button mix-upload-row-cover-remove" type="button"' + (coverUrl ? '' : ' hidden') + '>Remove cover</button>' +
                '<small class="mix-upload-row-cover-status" role="status"></small>' +
                '</div>' +
                '</div>' +
                '<div class="mix-upload-row-actions">' +
                '<button class="secondary-button mix-upload-edit-toggle" type="button">Edit</button>' +
                '<button class="admin-danger-button mix-upload-delete" type="button">Delete</button>' +
                '</div>' +
                '<form class="mix-upload-edit-form" hidden>' +
                '<label>Episode number<input class="mix-upload-edit-number" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" value="' + escapeHtml(mix.number || '') + '"></label>' +
                '<label>Extra title<input class="mix-upload-edit-extra" type="text" maxlength="120" value="' + escapeHtml(mix.extra || '') + '"></label>' +
                (mix.status === 'scheduled'
                    ? '<label>Available from (Cyprus time)<input class="mix-upload-edit-when" type="datetime-local" value="' +
                      escapeHtml(mix.activate_local || '') + '"></label>'
                    : '') +
                '<div class="mix-upload-edit-actions">' +
                '<button class="primary-button" type="submit">Save</button>' +
                '<button class="secondary-button mix-upload-edit-cancel" type="button">Cancel</button>' +
                '</div>' +
                '<p class="form-status" role="status"></p>' +
                '</form>' +
                '</article>';
        }
        list.innerHTML = html;
        bindMixUploadList(panel, list);
    }

    function bindMixUploadList(panel, list) {
        var rows = list.querySelectorAll('.mix-upload-row');
        for (var i = 0; i < rows.length; i++) {
            (function (row) {
                var toggle = row.querySelector('.mix-upload-edit-toggle');
                var form = row.querySelector('.mix-upload-edit-form');
                var cancel = row.querySelector('.mix-upload-edit-cancel');
                var deleteBtn = row.querySelector('.mix-upload-delete');
                var numberInput = row.querySelector('.mix-upload-edit-number');
                bindMixUploadRowCover(row);
                if (toggle && form) {
                    toggle.addEventListener('click', function () {
                        form.hidden = !form.hidden;
                        toggle.textContent = form.hidden ? 'Edit' : 'Close';
                    });
                }
                if (cancel && form) {
                    cancel.addEventListener('click', function () {
                        form.hidden = true;
                        if (toggle) {
                            toggle.textContent = 'Edit';
                        }
                    });
                }
                if (numberInput) {
                    numberInput.addEventListener('input', function () {
                        var digits = this.value.replace(/[^0-9]/g, '').slice(0, 6);
                        if (digits !== this.value) {
                            this.value = digits;
                        }
                    });
                }
                if (form) {
                    form.addEventListener('submit', function (event) {
                        event.preventDefault();
                        var status = form.querySelector('.form-status');
                        var button = form.querySelector('button[type="submit"]');
                        if (button) {
                            button.disabled = true;
                        }
                        if (status) {
                            status.className = 'form-status';
                            status.textContent = 'Saving…';
                        }
                        var extraField = form.querySelector('.mix-upload-edit-extra');
                        var whenField = form.querySelector('.mix-upload-edit-when');
                        var payload = {
                            action: 'mix_edit',
                            name: row.getAttribute('data-name'),
                            number: numberInput ? numberInput.value.replace(/[^0-9]/g, '') : '',
                            extra: extraField ? extraField.value.trim() : ''
                        };
                        if (whenField) {
                            if (!whenField.value) {
                                if (button) {
                                    button.disabled = false;
                                }
                                if (status) {
                                    status.className = 'form-status is-error';
                                    status.textContent = 'Choose the date and time when the mix becomes available.';
                                }
                                return;
                            }
                            payload.activate_local = whenField.value;
                        }
                        residentRequest('POST', '', payload, function (code, data) {
                            if (button) {
                                button.disabled = false;
                            }
                            if (code < 200 || code >= 300 || !data || !data.ok) {
                                if (status) {
                                    status.className = 'form-status is-error';
                                    status.textContent = getMixUploadErrorMessage(data, code);
                                }
                                return;
                            }
                            podcastCache = null;
                            delete feedCache[legacyUrl('data/main.txt')];
                            if (data.queued === false) {
                                showToast('Mix published: ' + data.title);
                            } else {
                                showToast('Mix updated: ' + data.title + (data.activate_local ? ' · ' + data.activate_local.replace('T', ' ') + ' (Cyprus)' : ''));
                            }
                            loadMixUploadPanel(panel, adminSectionRequest);
                        });
                    });
                }
                if (deleteBtn) {
                    deleteBtn.addEventListener('click', function () {
                        var name = row.getAttribute('data-name') || '';
                        if (!window.confirm('Delete this mix? The MP3 file, its waveform signature and comments will be removed from the server.')) {
                            return;
                        }
                        var listStatus = panel.querySelector('.mix-upload-list-status');
                        deleteBtn.disabled = true;
                        if (listStatus) {
                            listStatus.className = 'form-status mix-upload-list-status';
                            listStatus.textContent = 'Deleting…';
                        }
                        residentRequest('POST', '', { action: 'mix_delete', name: name }, function (code, data) {
                            deleteBtn.disabled = false;
                            if (code < 200 || code >= 300 || !data || !data.ok) {
                                if (listStatus) {
                                    listStatus.className = 'form-status is-error mix-upload-list-status';
                                    listStatus.textContent = getMixUploadErrorMessage(data, code);
                                }
                                return;
                            }
                            podcastCache = null;
                            delete feedCache[legacyUrl('data/main.txt')];
                            showToast('Mix deleted.');
                            loadMixUploadPanel(panel, adminSectionRequest);
                        });
                    });
                }
            })(rows[i]);
        }
    }

    // Cover of one already published mix: change / paste / remove (falls back to the mixshow logo).
    function bindMixUploadRowCover(row) {
        var name = row.getAttribute('data-name') || '';
        var status = row.querySelector('.mix-upload-row-cover-status');
        var thumb = row.querySelector('.mix-upload-cover-thumb');
        var image = thumb ? thumb.querySelector('img') : null;
        var caption = row.querySelector('.mix-upload-cover-caption');
        var removeBtn = row.querySelector('.mix-upload-row-cover-remove');
        var defaultCover = thumb ? (thumb.getAttribute('data-default') || '') : '';

        function applyRowCover(coverUrl) {
            var hasCover = !!coverUrl;
            if (thumb && image) {
                image.src = hasCover ? (legacyUrl(coverUrl) + '&t=' + new Date().getTime()) : defaultCover;
                thumb.setAttribute('data-cover', hasCover ? legacyUrl(coverUrl) : '');
            }
            if (caption) {
                caption.textContent = hasCover ? 'Own cover' : 'Mixshow logo (default)';
            }
            if (removeBtn) {
                removeBtn.hidden = !hasCover;
            }
        }

        function uploadRowCover(file) {
            loadShowLogoImageFromBlob(file, status, function (picked) {
                openShowLogoEditor(name, picked, status, '', {
                    title: 'Edit mix cover',
                    hint: 'The cover is saved as a square 600×600 JPEG and is used for this mix instead of the mixshow logo.',
                    saveLabel: 'Save cover',
                    upload: function (blob, uploadStatus, done) {
                        var formData = new FormData();
                        formData.append('avatar', blob, 'cover.jpg');
                        request('POST', rootUrl('resident_tools.php?action=mix_cover&name=' + encodeURIComponent(name)), formData, {
                            Authorization: 'Bearer ' + getToken()
                        }, function (code, responseText) {
                            var data = null;
                            try { data = JSON.parse(responseText); } catch (error) { data = null; }
                            if (code < 200 || code >= 300 || !data || !data.ok) {
                                if (uploadStatus) {
                                    uploadStatus.textContent = getMixUploadErrorMessage(data, code);
                                }
                                done(false);
                                return;
                            }
                            applyRowCover(data.cover || '');
                            resetLocalCovers();
                            if (uploadStatus) {
                                uploadStatus.textContent = '';
                            }
                            showToast('Cover saved for this mix.');
                            done(true);
                        });
                    }
                });
            });
        }

        var fileInput = row.querySelector('.mix-upload-row-cover-file');
        if (fileInput) {
            fileInput.addEventListener('change', function () {
                var input = this;
                var file = input.files && input.files.length ? input.files[0] : null;
                input.value = '';
                if (!file) {
                    return;
                }
                if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
                    if (status) {
                        status.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
                    }
                    return;
                }
                uploadRowCover(file);
            });
        }
        var pasteBtn = row.querySelector('.mix-upload-row-cover-paste');
        if (pasteBtn) {
            pasteBtn.addEventListener('click', function () {
                if (status) {
                    status.textContent = 'Reading the clipboard…';
                }
                readClipboardImage(function (blob) {
                    uploadRowCover(blob);
                }, function (message) {
                    if (status) {
                        status.textContent = message;
                    }
                });
            });
        }
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                if (!window.confirm('Remove the cover of this mix? The mixshow logo will be used again.')) {
                    return;
                }
                residentRequest('POST', '', { action: 'mix_cover_delete', name: name }, function (code, data) {
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (status) {
                            status.textContent = getMixUploadErrorMessage(data, code);
                        }
                        return;
                    }
                    applyRowCover('');
                    resetLocalCovers();
                    if (status) {
                        status.textContent = '';
                    }
                    showToast('Cover removed. The mixshow logo is used again.');
                });
            });
        }
    }

    function renderAdminChat(panel, messages) {
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Chat moderation</h2></div></div><div class="admin-record-list">';
        for (var i = messages.length - 1; i >= 0; i--) {
            var message = messages[i];
            html += '<form class="admin-chat-row" data-admin-submit="update_chat"><input type="hidden" name="index" value="' + message.index + '">' +
                renderChatAvatar(message.username).replace('class="chat-avatar"', 'class="admin-user-avatar"') +
                '<div class="admin-chat-body"><div class="admin-chat-meta"><strong>' + escapeHtml(message.username) + '</strong><time>' + escapeHtml(message.time) + '</time></div>' +
                '<p class="admin-chat-text">' + formatChatMessage(message.message) + '</p>' +
                '<textarea class="admin-chat-edit" name="message" rows="2" maxlength="300" required>' + escapeHtml(message.message) + '</textarea>' +
                '<p class="form-status" role="status"></p></div>' +
                '<div class="admin-chat-actions">' +
                '<button class="admin-chat-icon admin-chat-view-only" type="button" data-action="admin-edit-chat" title="Edit message" aria-label="Edit message">✎</button>' +
                '<button class="primary-button admin-chat-edit-only" type="submit">Save</button>' +
                '<button class="secondary-button admin-chat-edit-only" type="button" data-action="admin-cancel-chat">Cancel</button>' +
                '<button class="admin-chat-icon is-danger" type="button" data-action="admin-delete-chat" data-index="' + message.index + '" title="Delete message" aria-label="Delete message">✕</button>' +
                '</div></form>';
        }
        panel.innerHTML = html + (messages.length ? '' : '<div class="empty-state"><p>There are no chat messages to moderate.</p></div>') + '</div>';
        var chatAvatars = panel.querySelectorAll('.admin-user-avatar');
        for (var a = 0; a < chatAvatars.length; a++) {
            chatAvatars[a].onerror = handleChatAvatarError;
        }
        bindChatSmileyImageFallbacks(panel);
    }

    function adminCommentsRequest(method, body, callback) {
        var urls = [rootUrl('comments_api.php?admin=1'), legacyUrl('comments_api.php?admin=1')];
        var index = 0;
        var token = getToken();
        function attempt() {
            requestJson(method, urls[index], body ? JSON.stringify(body) : null, token, function (status, data) {
                if ((status === 404 || status === 0) && index < urls.length - 1) {
                    index++;
                    attempt();
                    return;
                }
                callback(status, data);
            }, token ? { 'X-Auth-Token': token } : null);
        }
        attempt();
    }

    function loadAdminComments(panel) {
        var requestId = adminSectionRequest;
        adminCommentsRequest('GET', null, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(panel, getAdminErrorMessage(data, status), true);
                return;
            }
            renderAdminComments(panel, data.tracks || []);
        });
    }

    function renderAdminComments(panel, tracks) {
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Track comments</h2></div></div><div class="admin-record-list">';
        for (var i = 0; i < tracks.length; i++) {
            var track = tracks[i];
            html += '<h3 class="admin-comments-track">' + escapeHtml(track.track) + '</h3>';
            for (var j = track.comments.length - 1; j >= 0; j--) {
                var item = track.comments[j];
                var when = new Date(item.time * 1000).toLocaleString();
                html += '<form class="admin-chat-row" data-comment-admin="1" data-hash="' + escapeHtml(track.hash) + '" data-id="' + escapeHtml(item.id) + '">' +
                    renderChatAvatar(item.user).replace('class="chat-avatar"', 'class="admin-user-avatar"') +
                    '<div class="admin-chat-body"><div class="admin-chat-meta"><strong>' + escapeHtml(item.user) + '</strong><time>' + escapeHtml(when) + '</time></div>' +
                    '<p class="admin-chat-text">' + formatChatMessage(item.text) + '</p>' +
                    '<textarea class="admin-chat-edit" name="text" rows="2" maxlength="300" required>' + escapeHtml(item.text) + '</textarea>' +
                    '<p class="form-status" role="status"></p></div>' +
                    '<div class="admin-chat-actions">' +
                    '<button class="admin-chat-icon admin-chat-view-only" type="button" data-action="admin-edit-chat" title="Edit comment" aria-label="Edit comment">&#9998;</button>' +
                    '<button class="primary-button admin-chat-edit-only" type="submit">Save</button>' +
                    '<button class="secondary-button admin-chat-edit-only" type="button" data-action="admin-cancel-chat">Cancel</button>' +
                    '<button class="admin-chat-icon is-danger" type="button" data-action="admin-delete-comment" title="Delete comment" aria-label="Delete comment">&#10005;</button>' +
                    '</div></form>';
            }
        }
        panel.innerHTML = html + (tracks.length ? '' : '<div class="empty-state"><p>There are no track comments yet.</p></div>') + '</div>';
        var avatars = panel.querySelectorAll('.admin-user-avatar');
        for (var a = 0; a < avatars.length; a++) {
            avatars[a].onerror = handleChatAvatarError;
        }
        bindChatSmileyImageFallbacks(panel);
    }

    function submitAdminComment(form) {
        var area = form.querySelector('textarea');
        var status = form.querySelector('.form-status');
        adminCommentsRequest('POST', { action: 'admin_edit', hash: form.getAttribute('data-hash'), id: form.getAttribute('data-id'), text: area.value }, function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                status.className = 'form-status is-error';
                status.textContent = getAdminErrorMessage(data, code);
                return;
            }
            var text = form.querySelector('.admin-chat-text');
            text.innerHTML = formatChatMessage(data.text);
            area.value = data.text;
            form.classList.remove('is-editing');
            status.textContent = '';
        });
    }

    function deleteAdminComment(form) {
        if (!window.confirm('Delete this comment?')) {
            return;
        }
        adminCommentsRequest('POST', { action: 'admin_delete', hash: form.getAttribute('data-hash'), id: form.getAttribute('data-id') }, function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                showToast(getAdminErrorMessage(data, code));
                return;
            }
            form.parentNode.removeChild(form);
        });
    }
    function loadAdminLive(panel) {
        var requestId = adminSectionRequest;
        adminToolsRequest('GET', 'live', null, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(panel, getAdminErrorMessage(data, status), true);
                return;
            }
            renderAdminLive(panel, data.mode);
        });
    }

    function renderAdminLive(panel, mode) {
        var options = [
            ['off', 'Off', 'The counter is hidden for everyone.'],
            ['admins', 'Admins only', 'Visible only to signed-in administrators.'],
            ['all', 'Everyone', 'Visible to every visitor, guests included.']
        ];
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Live listener counter</h2></div></div>' +
            '<p class="analytics-footnote">Number of connected listeners in the player area of the main page, with the change against an hour ago. Data comes from the listener sampler.</p>' +
            '<form id="live-mode-form" class="admin-live-form">';
        for (var i = 0; i < options.length; i++) {
            html += '<label class="admin-live-option"><input type="radio" name="mode" value="' + options[i][0] + '"' +
                (mode === options[i][0] ? ' checked' : '') + '><span><strong>' + options[i][1] +
                '</strong><small>' + options[i][2] + '</small></span></label>';
        }
        html += '<button class="primary-button" type="submit">Save</button>' +
            '<p class="form-status" role="status" aria-live="polite"></p></form>';
        panel.innerHTML = html;
    }

    function saveAdminLiveMode(form) {
        var selected = form.querySelector('input[name="mode"]:checked');
        var status = form.querySelector('.form-status');
        var button = form.querySelector('button[type="submit"]');
        if (!selected || !button) {
            return;
        }
        button.disabled = true;
        adminToolsRequest('POST', '', { action: 'live_mode', mode: selected.value }, function (code, data) {
            button.disabled = false;
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.textContent = getAdminErrorMessage(data, code);
                }
                return;
            }
            if (status) {
                status.textContent = 'Saved. The counter updates on the next page load or poll.';
            }
            showToast('Counter setting saved.');
        });
    }

    function loadAdminGeo(panel) {
        var requestId = adminSectionRequest;
        adminToolsRequest('GET', 'geo', null, function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(panel, getAdminErrorMessage(data, status), true);
                return;
            }
            renderAdminGeo(panel, data);
        });
    }

    function renderAdminGeo(panel, payload) {
        var data = payload.data || {};
        var rows = data.countries || [];
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Listener geography</h2></div>' +
            '<div class="battle-admin-heading-actions"><button class="secondary-button" type="button" data-action="admin-geo-purge">Clear data</button></div></div>';
        var source = payload.password_source || 'default';
        var sourceText = source === 'env'
            ? 'Password comes from the LRADIO_SHOUTCAST_PASSWORD environment variable.'
            : (source === 'file'
                ? 'Password is stored in data/shoutcast_admin.txt.'
                : 'Using the built-in default password. Save the current one if the stream host changes it.');
        html += '<form id="geo-password-form" class="admin-geo-password" data-geo-password>' +
            '<label>Stream admin password (user “admin”)<input name="password" type="password" maxlength="64" autocomplete="off" placeholder="admin.cgi password"></label>' +
            '<button class="secondary-button" type="submit">Save password</button>' +
            '<a class="text-action" href="' + rootUrl('geo_sampler.php') + '" target="_blank" rel="noopener noreferrer">Run sampler now</a>' +
            '<span class="analytics-footnote" data-geo-password-status>' + escapeHtml(sourceText) + '</span></form>';
        html += '<div class="stats-cards">' +
            '<article class="stat-card"><span>Listeners now</span><strong>' + (parseInt(data.current_total, 10) || 0) + '</strong></article>' +
            '<article class="stat-card"><span>Countries (24 h)</span><strong>' + (parseInt(data.countries_24h, 10) || 0) + '</strong></article>' +
            '<article class="stat-card"><span>Samples (24 h)</span><strong>' + (parseInt(data.samples_24h, 10) || 0) + '</strong></article>' +
            '<article class="stat-card"><span>Cached addresses</span><strong>' + (parseInt(payload.cache_rows, 10) || 0) + '</strong></article>' +
            '<article class="stat-card"><span>Lookup queue</span><strong>' + (parseInt(payload.pending_rows, 10) || 0) + '</strong></article>' +
            '</div>';
        var last = payload.last_run;
        if (last) {
            var when = new Date(last.time * 1000);
            html += '<p class="analytics-footnote">Last run: ' +
                ('0' + when.getHours()).slice(-2) + ':' + ('0' + when.getMinutes()).slice(-2) +
                ' — ' + (last.ok
                    ? 'ok, ' + escapeHtml(last.detail || 'collected')
                    : 'failed, ' + escapeHtml(last.detail || 'unknown reason')) + '</p>';
        } else {
            html += '<p class="analytics-footnote">No run recorded yet. Collection runs inside listeners_sampler.php every 5 minutes.</p>';
        }
        html += '<p class="analytics-footnote">Collected by <code>listeners_sampler.php</code> (at most every 5 minutes; <code>geo_sampler.php</code> is only for manual runs). Addresses are cached for 30 days; hourly totals are kept 7 days. Raw addresses never appear on the site.</p>';
        if (!rows.length) {
            panel.innerHTML = html + '<div class="empty-state"><p>No located listeners yet. The first samples appear a few minutes after the cron starts.</p></div>';
            return;
        }
        html += '<div class="admin-record-list">';
        for (var i = 0; i < rows.length; i++) {
            html += '<div class="admin-geo-row">' + flagImage(rows[i].cc) +
                '<strong>' + escapeHtml(rows[i].country || rows[i].cc) + '</strong>' +
                '<span class="admin-geo-values">' + (parseInt(rows[i].current, 10) || 0) + ' now · ' +
                (parseInt(rows[i].today, 10) || 0) + ' / 24 h</span></div>';
        }
        panel.innerHTML = html + '</div>';
    }

    function saveAdminGeoPassword(form) {
        var input = form.elements.password;
        var status = form.querySelector('[data-geo-password-status]');
        var button = form.querySelector('button[type="submit"]');
        var value = input ? input.value.trim() : '';
        if (button) {
            button.disabled = true;
        }
        adminToolsRequest('POST', '', { action: 'geo_password', password: value }, function (code, data) {
            if (button) {
                button.disabled = false;
            }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                showToast(getAdminErrorMessage(data, code));
                return;
            }
            if (input) {
                input.value = '';
            }
            if (status) {
                status.textContent = value === ''
                    ? 'Password cleared, the built-in default is used.'
                    : 'Password saved. Run the sampler to check it.';
            }
            showToast('Saved.');
        });
    }

    function purgeAdminGeo(button) {
        if (!window.confirm('Clear all collected geography data? New samples appear after the next cron run.')) {
            return;
        }
        button.disabled = true;
        adminToolsRequest('POST', '', { action: 'geo_purge' }, function (status, data) {
            button.disabled = false;
            if (status < 200 || status >= 300 || !data || !data.ok) {
                showToast(getAdminErrorMessage(data, status));
                return;
            }
            openAdminSection('geo');
            showToast('Geography data cleared.');
        });
    }

    // ---- Track base uploads: new MP3 files via the temporary folder data/track_uploads ----
    var trackUploadState = { data: null, selected: {}, uploading: false };

    function getTrackUploadErrorMessage(data, status) {
        var code = data && data.error ? data.error : '';
        if (code === 'not_mp3') {
            return 'This file is not an MP3.';
        }
        if (code === 'bitrate_too_low') {
            return 'The bitrate is too low' + (data && data.bitrate ? ' (' + data.bitrate + ' kbps)' : '') +
                '. At least 128 kbps is required.';
        }
        if (code === 'file_too_large') {
            return 'The file is too large (max 500 MB).';
        }
        if (code === 'empty_file') {
            return 'The file is empty.';
        }
        if (code === 'cover_not_found') {
            return 'No cover was found on the internet for this artist/title.';
        }
        if (code === 'upload_not_found' || code === 'file_missing') {
            return 'This upload is no longer on the server. Reload the page.';
        }
        if (code === 'invalid_name') {
            return 'Artist and title cannot both be empty.';
        }
        if (code === 'invalid_image' || code === 'unsupported_image_format' || code === 'upload_failed') {
            return 'Use a JPEG, PNG or GIF image under 10 MB.';
        }
        if (code === 'storage_unavailable' || code === 'audio_catalog_unavailable') {
            return 'The server storage is unavailable. Please try again a bit later.';
        }
        if (status === 0) {
            return 'The server could not be reached. Check your connection and try again.';
        }
        return 'The request failed. Please try again.';
    }

    function loadTrackUploadPanel(panel) {
        var requestId = adminSectionRequest;
        requestJson('GET', rootUrl('admin_tools.php?section=track_upload'), null, getToken(), function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(panel, getTrackUploadErrorMessage(data, status), true);
                return;
            }
            trackUploadState.data = data;
            renderTrackUploadPanel(panel);
        });
    }

    function renderTrackUploadPanel(panel) {
        panel.innerHTML = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Upload tracks</h2></div>' +
            '<div class="battle-admin-heading-actions"><button class="secondary-button" type="button" data-action="admin-open" data-admin-section="tracks">Open track base</button></div></div>' +
            '<p class="admin-cover-hint">Only MP3 files with a bitrate of 128 kbps or higher are accepted (up to 500 MB each). ' +
            'Files are uploaded to the temporary folder <code>data/track_uploads</code> in small parts and are moved to ' +
            '<code>mp3_lradio/main/base/&lt;style&gt;/</code> only after you confirm them.</p>' +
            '<section class="track-upload-card"><div class="track-upload-pick">' +
            '<label class="secondary-button admin-avatar-label track-upload-file-label">Choose MP3 files' +
            '<input type="file" class="track-upload-file" accept="audio/mpeg,.mp3" multiple hidden></label>' +
            '<span class="track-upload-file-name"></span></div>' +
            '<div class="track-upload-progress" hidden><div class="track-upload-progress-bar"></div></div>' +
            '<p class="form-status track-upload-status" role="status"></p></section>' +
            '<section class="track-upload-list-section"><div class="section-heading"><div><p class="eyebrow">UPLOADED</p>' +
            '<h3>Uploaded tracks</h3></div><span class="analytics-footnote track-upload-count"></span></div>' +
            '<p class="admin-cover-hint">Listen to each file, fix the artist, title and style, choose a cover, then confirm the tracks ' +
            'you want to add to the base. Confirmed tracks get ID3 tags: Title, Artist, Year, Publisher = Lugaradio, URL = www.lradio.in.</p>' +
            '<div class="track-upload-list"></div>' +
            '<div class="track-upload-actions">' +
            '<label class="track-upload-select-all-label"><input type="checkbox" class="track-upload-select-all"> Select all</label>' +
            '<button class="primary-button track-upload-confirm" type="button" disabled>Confirm selected</button>' +
            '<button class="admin-danger-button track-upload-discard-all" type="button">Delete all files</button>' +
            '</div><p class="form-status track-upload-confirm-status" role="status"></p></section>';
        bindTrackUploadPanel(panel);
        renderTrackUploadList(panel);
    }

    function trackUploadRowMarkup(item, genres) {
        var options = '';
        var list = (genres || []).slice(0);
        if (item.genre && list.indexOf(item.genre) === -1) {
            list.push(item.genre);
        }
        for (var g = 0; g < list.length; g++) {
            options += '<option value="' + escapeHtml(list[g]) + '"' + (list[g] === item.genre ? ' selected' : '') + '>' +
                escapeHtml(list[g]) + '</option>';
        }
        var coverUrl = item.cover ? legacyUrl(item.cover) : '';
        return '<article class="track-upload-row" data-token="' + escapeHtml(item.token) + '">' +
            '<div class="track-upload-row-head">' +
            '<label class="track-upload-row-select"><input type="checkbox" class="track-upload-check"' +
            (trackUploadState.selected[item.token] ? ' checked' : '') + '> select</label>' +
            '<strong class="track-upload-row-original" title="' + escapeHtml(item.original || '') + '">' +
            escapeHtml(item.original || item.name) + '</strong>' +
            '<span class="analytics-footnote">' + (parseInt(item.bitrate, 10) || 0) + ' kbps' +
            (item.duration ? ' · ' + formatMixDuration(item.duration) : '') + '</span>' +
            '<button class="admin-danger-button track-upload-delete" type="button">Delete file</button></div>' +
            '<audio class="track-upload-audio" controls preload="none" src="' + escapeHtml(legacyUrl(item.audio)) + '"></audio>' +
            '<div class="track-upload-fields">' +
            '<label>Artist<input class="track-upload-artist" type="text" maxlength="120" value="' + escapeHtml(item.artist) + '"></label>' +
            '<label>Title<input class="track-upload-title" type="text" maxlength="160" value="' + escapeHtml(item.title) + '"></label>' +
            '<label>Style<select class="track-upload-genre">' + options + '</select></label></div>' +
            '<p class="track-upload-path">Saved to: <code class="track-upload-name">mp3_lradio/main/base/' +
            escapeHtml(item.genre) + '/' + escapeHtml(item.name) + '</code></p>' +
            '<div class="track-upload-cover">' +
            '<span class="track-upload-cover-thumb"' + (coverUrl ? '' : ' hidden') + '><img' +
            (coverUrl ? ' src="' + escapeHtml(coverUrl) + '"' : '') + ' alt=""></span>' +
            '<span class="track-upload-cover-caption">' + (coverUrl ? 'Cover selected' : 'No cover selected') + '</span>' +
            '<button class="secondary-button track-upload-find-cover" type="button">Search cover</button>' +
            '<label class="secondary-button admin-avatar-label">Change cover<input class="track-upload-cover-file" type="file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
            '<button class="secondary-button track-upload-paste-cover" type="button">Paste cover</button>' +
            '<button class="admin-danger-button track-upload-remove-cover" type="button"' + (coverUrl ? '' : ' hidden') + '>Remove cover</button>' +
            '</div><p class="form-status track-upload-row-status" role="status"></p></article>';
    }

    function renderTrackUploadList(panel) {
        var data = trackUploadState.data || {};
        var uploads = data.uploads || [];
        var list = panel.querySelector('.track-upload-list');
        var count = panel.querySelector('.track-upload-count');
        if (!list) {
            return;
        }
        if (count) {
            count.textContent = uploads.length ? uploads.length + ' file' + (uploads.length === 1 ? '' : 's') : '';
        }
        if (!uploads.length) {
            list.innerHTML = '<div class="empty-state"><p>No uploaded tracks yet. Choose MP3 files above.</p></div>';
        } else {
            var html = '';
            for (var i = 0; i < uploads.length; i++) {
                html += trackUploadRowMarkup(uploads[i], data.genres || []);
            }
            list.innerHTML = html;
            var rows = list.querySelectorAll('.track-upload-row');
            for (var r = 0; r < rows.length; r++) {
                bindTrackUploadRow(rows[r]);
            }
        }
        trackUploadUpdateConfirm(panel);
    }

    function applyTrackUploadEntry(row, upload) {
        if (!row || !upload) {
            return;
        }
        var nameEl = row.querySelector('.track-upload-name');
        if (nameEl) {
            nameEl.textContent = 'mp3_lradio/main/base/' + (upload.genre || '') + '/' + (upload.name || '');
        }
        var thumb = row.querySelector('.track-upload-cover-thumb');
        var coverImg = row.querySelector('.track-upload-cover-thumb img');
        var caption = row.querySelector('.track-upload-cover-caption');
        var removeBtn = row.querySelector('.track-upload-remove-cover');
        if (thumb && coverImg) {
            if (upload.cover) {
                coverImg.src = legacyUrl(upload.cover) + '&t=' + new Date().getTime();
                thumb.hidden = false;
            } else {
                coverImg.removeAttribute('src');
                thumb.hidden = true;
            }
        }
        if (caption) {
            caption.textContent = upload.cover ? 'Cover selected' : 'No cover selected';
        }
        if (removeBtn) {
            removeBtn.hidden = !upload.cover;
        }
    }

    function trackUploadRowFields(row) {
        var artistEl = row.querySelector('.track-upload-artist');
        var titleEl = row.querySelector('.track-upload-title');
        var genreEl = row.querySelector('.track-upload-genre');
        return {
            token: row.getAttribute('data-token') || '',
            artist: artistEl ? artistEl.value : '',
            title: titleEl ? titleEl.value : '',
            genre: genreEl ? genreEl.value : ''
        };
    }

    function saveTrackUploadRow(row, callback) {
        var fields = trackUploadRowFields(row);
        var status = row.querySelector('.track-upload-row-status');
        requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({
            action: 'track_upload_save',
            token: fields.token,
            artist: fields.artist,
            title: fields.title,
            genre: fields.genre
        }), getToken(), function (code, data) {
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.textContent = getTrackUploadErrorMessage(data, code);
                }
                if (callback) {
                    callback(false, null);
                }
                return;
            }
            applyTrackUploadEntry(row, data.upload);
            if (status) {
                status.textContent = 'Saved.';
            }
            if (callback) {
                callback(true, data.upload);
            }
        });
    }

    function trackUploadCoverUploader(row, fields) {
        return function (blob, status, done) {
            var formData = new FormData();
            formData.append('avatar', blob, 'cover.jpg');
            var url = rootUrl('admin_tools.php?action=track_upload_cover&token=' + encodeURIComponent(fields.token) +
                '&artist=' + encodeURIComponent(fields.artist) +
                '&title=' + encodeURIComponent(fields.title) +
                '&genre=' + encodeURIComponent(fields.genre));
            request('POST', url, formData, {
                Authorization: 'Bearer ' + getToken()
            }, function (code, responseText) {
                var data = null;
                try { data = JSON.parse(responseText); } catch (error) { data = null; }
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    if (status) {
                        status.textContent = getTrackUploadErrorMessage(data, code);
                    }
                    done(false);
                    return;
                }
                applyTrackUploadEntry(row, data.upload);
                resetLocalCovers();
                if (status) {
                    status.textContent = '';
                }
                showToast('Cover saved for the uploaded track.');
                done(true);
            });
        };
    }

    function openTrackUploadCoverEditor(row, image) {
        var fields = trackUploadRowFields(row);
        var status = row.querySelector('.track-upload-row-status');
        openShowLogoEditor(fields.token, image, status, '', {
            title: 'Edit cover image',
            hint: 'The cover is saved as a square 600×600 JPEG and is used after the track is confirmed.',
            saveLabel: 'Save cover',
            upload: trackUploadCoverUploader(row, fields)
        });
    }

    function bindTrackUploadRow(row) {
        var token = row.getAttribute('data-token') || '';
        var status = row.querySelector('.track-upload-row-status');
        var check = row.querySelector('.track-upload-check');
        if (check) {
            check.addEventListener('change', function () {
                if (this.checked) {
                    trackUploadState.selected[token] = true;
                } else {
                    delete trackUploadState.selected[token];
                }
                trackUploadUpdateConfirm(row.closest ? row.closest('.admin-panel') : null);
            });
        }
        var inputs = row.querySelectorAll('.track-upload-artist, .track-upload-title, .track-upload-genre');
        for (var i = 0; i < inputs.length; i++) {
            inputs[i].addEventListener('change', function () {
                saveTrackUploadRow(row);
            });
        }
        var deleteBtn = row.querySelector('.track-upload-delete');
        if (deleteBtn) {
            deleteBtn.addEventListener('click', function () {
                var panel = row.closest ? row.closest('.admin-panel') : document.getElementById('global-admin-panel');
                if (!window.confirm('Delete this uploaded file from the server?')) {
                    return;
                }
                requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({
                    action: 'track_upload_delete_file', token: token
                }), getToken(), function (code, data) {
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (status) {
                            status.textContent = getTrackUploadErrorMessage(data, code);
                        }
                        return;
                    }
                    delete trackUploadState.selected[token];
                    showToast('Uploaded file deleted.');
                    loadTrackUploadPanel(panel);
                });
            });
        }
        bindTrackUploadRowCovers(row, token, status);
    }

    function bindTrackUploadRowCovers(row, token, status) {
        var coverFile = row.querySelector('.track-upload-cover-file');
        if (coverFile) {
            coverFile.addEventListener('change', function () {
                var input = this;
                var file = input.files && input.files.length ? input.files[0] : null;
                input.value = '';
                if (!file) {
                    return;
                }
                if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
                    if (status) {
                        status.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
                    }
                    return;
                }
                loadShowLogoImageFromBlob(file, status, function (image) {
                    openTrackUploadCoverEditor(row, image);
                });
            });
        }
        var pasteBtn = row.querySelector('.track-upload-paste-cover');
        if (pasteBtn) {
            pasteBtn.addEventListener('click', function () {
                if (status) {
                    status.textContent = 'Reading the clipboard…';
                }
                readClipboardImage(function (blob) {
                    loadShowLogoImageFromBlob(blob, status, function (image) {
                        openTrackUploadCoverEditor(row, image);
                    });
                }, function (message) {
                    if (status) {
                        status.textContent = message;
                    }
                });
            });
        }
        var findBtn = row.querySelector('.track-upload-find-cover');
        if (findBtn) {
            findBtn.addEventListener('click', function () {
                var fields = trackUploadRowFields(row);
                findBtn.disabled = true;
                if (status) {
                    status.className = 'form-status track-upload-row-status';
                    status.textContent = 'Searching the internet for a cover…';
                }
                requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({
                    action: 'track_upload_find_cover',
                    token: fields.token,
                    artist: fields.artist,
                    title: fields.title,
                    genre: fields.genre
                }), getToken(), function (code, data) {
                    findBtn.disabled = false;
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (status) {
                            status.className = 'form-status is-error track-upload-row-status';
                            status.textContent = getTrackUploadErrorMessage(data, code);
                        }
                        return;
                    }
                    applyTrackUploadEntry(row, data.upload);
                    resetLocalCovers();
                    if (status) {
                        status.className = 'form-status is-success track-upload-row-status';
                        status.textContent = 'Cover found and saved.';
                    }
                });
            });
        }
        var removeBtn = row.querySelector('.track-upload-remove-cover');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                if (!window.confirm('Remove the cover of this uploaded track?')) {
                    return;
                }
                requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({
                    action: 'track_upload_remove_cover', token: token
                }), getToken(), function (code, data) {
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (status) {
                            status.textContent = getTrackUploadErrorMessage(data, code);
                        }
                        return;
                    }
                    applyTrackUploadEntry(row, data.upload);
                    resetLocalCovers();
                    if (status) {
                        status.textContent = '';
                    }
                });
            });
        }
    }

    function trackUploadUpdateConfirm(panel) {
        if (!panel) {
            panel = document.getElementById('global-admin-panel');
        }
        if (!panel) {
            return;
        }
        var data = trackUploadState.data || {};
        var uploads = data.uploads || [];
        var count = 0;
        for (var i = 0; i < uploads.length; i++) {
            if (trackUploadState.selected[uploads[i].token]) {
                count++;
            }
        }
        var button = panel.querySelector('.track-upload-confirm');
        if (button) {
            button.disabled = count === 0;
            button.textContent = 'Confirm selected' + (count ? ' (' + count + ')' : '');
        }
        var selectAll = panel.querySelector('.track-upload-select-all');
        if (selectAll) {
            selectAll.checked = uploads.length > 0 && count === uploads.length;
        }
    }

    function bindTrackUploadPanel(panel) {
        var fileInput = panel.querySelector('.track-upload-file');
        if (fileInput) {
            fileInput.addEventListener('change', function () {
                var files = this.files ? Array.prototype.slice.call(this.files) : [];
                this.value = '';
                if (!files.length) {
                    return;
                }
                uploadTrackFiles(panel, files);
            });
        }
        var selectAll = panel.querySelector('.track-upload-select-all');
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                var data = trackUploadState.data || {};
                var uploads = data.uploads || [];
                trackUploadState.selected = {};
                if (this.checked) {
                    for (var i = 0; i < uploads.length; i++) {
                        trackUploadState.selected[uploads[i].token] = true;
                    }
                }
                var checks = panel.querySelectorAll('.track-upload-check');
                for (var c = 0; c < checks.length; c++) {
                    checks[c].checked = this.checked;
                }
                trackUploadUpdateConfirm(panel);
            });
        }
        var confirmBtn = panel.querySelector('.track-upload-confirm');
        if (confirmBtn) {
            confirmBtn.addEventListener('click', function () {
                confirmTrackUploads(panel);
            });
        }
        var discardBtn = panel.querySelector('.track-upload-discard-all');
        if (discardBtn) {
            discardBtn.addEventListener('click', function () {
                var data = trackUploadState.data || {};
                var uploads = data.uploads || [];
                if (!uploads.length) {
                    return;
                }
                if (!window.confirm('Delete all ' + uploads.length + ' uploaded file(s) from the server?')) {
                    return;
                }
                discardBtn.disabled = true;
                deleteTrackUploads(panel, uploads, 0);
            });
        }
    }

    function deleteTrackUploads(panel, uploads, index) {
        if (index >= uploads.length) {
            trackUploadState.selected = {};
            showToast('Uploaded files deleted.');
            loadTrackUploadPanel(panel);
            return;
        }
        requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({
            action: 'track_upload_delete_file', token: uploads[index].token
        }), getToken(), function () {
            deleteTrackUploads(panel, uploads, index + 1);
        });
    }

    // Uploads several MP3 files one after another; every file goes in 1 MB chunks, so PHP
    // upload_max_filesize / post_max_size can never block the upload.
    function uploadTrackFiles(panel, files) {
        if (trackUploadState.uploading) {
            return;
        }
        var status = panel.querySelector('.track-upload-status');
        var progress = panel.querySelector('.track-upload-progress');
        var bar = panel.querySelector('.track-upload-progress-bar');
        var fileNameEl = panel.querySelector('.track-upload-file-name');
        var errors = [];
        var index = 0;
        var dots = 0;
        trackUploadState.uploading = true;
        if (progress) {
            progress.hidden = false;
        }
        if (bar) {
            bar.style.width = '0%';
        }

        function finish() {
            trackUploadState.uploading = false;
            if (progress) {
                progress.hidden = true;
            }
            if (fileNameEl) {
                fileNameEl.textContent = '';
            }
            if (status) {
                status.className = 'form-status track-upload-status' + (errors.length ? ' is-error' : ' is-success');
                status.textContent = errors.length
                    ? errors.join(' ')
                    : 'Uploaded ' + dots + ' file' + (dots === 1 ? '' : 's') + ' to the temporary folder.';
            }
            renderTrackUploadList(panel);
        }

        function next() {
            if (index >= files.length) {
                finish();
                return;
            }
            var file = files[index];
            if (!/\.mp3$/i.test(file.name)) {
                errors.push(file.name + ': only MP3 files are accepted.');
                index++;
                next();
                return;
            }
            if (!file.size) {
                errors.push(file.name + ': the file is empty.');
                index++;
                next();
                return;
            }
            if (file.size > 524288000) {
                errors.push(file.name + ': the file is too large (max 500 MB).');
                index++;
                next();
                return;
            }
            var label = 'Uploading file ' + (index + 1) + ' of ' + files.length + ': ' + file.name;
            if (fileNameEl) {
                fileNameEl.textContent = file.name;
            }
            uploadTrackTempFile(panel, file, label, errors, function (entry) {
                if (entry) {
                    dots++;
                    if (!trackUploadState.data) {
                        trackUploadState.data = { uploads: [], genres: [] };
                    }
                    if (!trackUploadState.data.uploads) {
                        trackUploadState.data.uploads = [];
                    }
                    trackUploadState.data.uploads.unshift(entry);
                }
                index++;
                next();
            });
        }

        next();
    }

    function uploadTrackTempFile(panel, file, label, errors, done) {
        var status = panel.querySelector('.track-upload-status');
        var bar = panel.querySelector('.track-upload-progress-bar');
        var token = mixUploadRandomToken();
        var chunkSize = 1024 * 1024;
        var chunks = Math.ceil(file.size / chunkSize) || 1;
        var index = 0;
        var uploadedBytes = 0;

        function setProgress(percent) {
            if (bar) {
                bar.style.width = percent + '%';
            }
            if (status) {
                status.className = 'form-status track-upload-status';
                status.textContent = label + ' — ' + percent + '%';
            }
        }

        function fail(data, httpStatus) {
            errors.push(file.name + ': ' + getTrackUploadErrorMessage(data, httpStatus));
            done(null);
        }

        function sendNextChunk() {
            var start = index * chunkSize;
            var end = Math.min(file.size, start + chunkSize);
            var part = file.slice(start, end);
            var formData = new FormData();
            formData.append('chunk', part, 'chunk.bin');
            var xhr = new XMLHttpRequest();
            xhr.open('POST', rootUrl('admin_tools.php?action=track_upload_chunk&token=' + token +
                '&index=' + index + '&chunks=' + chunks + '&filename=' + encodeURIComponent(file.name)), true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Authorization', 'Bearer ' + getToken());
            xhr.upload.onprogress = function (event) {
                if (event.lengthComputable) {
                    var loaded = uploadedBytes + Math.min(event.loaded, end - start);
                    setProgress(Math.max(0, Math.min(100, Math.round((loaded / file.size) * 100))));
                }
            };
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) {
                    return;
                }
                var data = null;
                try { data = JSON.parse(xhr.responseText); } catch (error) { data = null; }
                if (xhr.status < 200 || xhr.status >= 300 || !data || !data.ok) {
                    fail(data, xhr.status);
                    return;
                }
                uploadedBytes = end;
                index++;
                if (index < chunks) {
                    sendNextChunk();
                    return;
                }
                setProgress(100);
                done(data.upload || null);
            };
            xhr.onerror = function () {
                fail(null, 0);
            };
            xhr.send(formData);
        }

        sendNextChunk();
    }

    // Sends the selected uploads to mp3_lradio/main/base/<style>/ and data/base.txt.
    function confirmTrackUploads(panel) {
        var data = trackUploadState.data || {};
        var uploads = data.uploads || [];
        var items = [];
        for (var i = 0; i < uploads.length; i++) {
            var upload = uploads[i];
            if (!trackUploadState.selected[upload.token]) {
                continue;
            }
            var row = panel.querySelector('.track-upload-row[data-token="' + upload.token + '"]');
            if (row) {
                var fields = trackUploadRowFields(row);
                items.push({ token: fields.token, artist: fields.artist, title: fields.title, genre: fields.genre });
            } else {
                items.push({ token: upload.token, artist: upload.artist, title: upload.title, genre: upload.genre });
            }
        }
        var status = panel.querySelector('.track-upload-confirm-status');
        var button = panel.querySelector('.track-upload-confirm');
        if (!items.length) {
            if (status) {
                status.className = 'form-status is-error track-upload-confirm-status';
                status.textContent = 'Select at least one uploaded track.';
            }
            return;
        }
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.className = 'form-status track-upload-confirm-status';
            status.textContent = 'Saving ' + items.length + ' track(s) to the base…';
        }
        requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({
            action: 'track_upload_confirm', items: items
        }), getToken(), function (code, response) {
            if (code < 200 || code >= 300 || !response || !response.ok) {
                if (button) {
                    button.disabled = false;
                }
                if (status) {
                    status.className = 'form-status is-error track-upload-confirm-status';
                    status.textContent = getTrackUploadErrorMessage(response, code);
                }
                return;
            }
            var added = response.added || [];
            var failed = response.failed || [];
            var message = added.length + ' track' + (added.length === 1 ? '' : 's') + ' added to the base';
            if (failed.length) {
                message += ', ' + failed.length + ' failed';
            }
            if (status) {
                status.className = 'form-status track-upload-confirm-status' + (failed.length ? ' is-error' : ' is-success');
                status.textContent = message + '.';
            }
            showToast(message + '.');
            trackUploadState.selected = {};
            trackUploadState.data = {
                genres: data.genres || [],
                default_genre: data.default_genre || '',
                uploads: response.uploads || []
            };
            if (added.length) {
                resetLocalCovers();
                adminTrackCoverCache = {};
                delete feedCache[legacyUrl('data/base.txt')];
            }
            renderTrackUploadList(panel);
        });
    }

    // Track base administration: sorting, filtering and activating/deactivating records.
    var trackAdminState = { filter: 'all', sort: 'name', dir: 'asc', offset: 0, query: '', limit: 50 };

    function adminTracksUrl() {
        return rootUrl('admin_tools.php?section=tracks&filter=' + encodeURIComponent(trackAdminState.filter) +
            '&sort=' + encodeURIComponent(trackAdminState.sort) + '&dir=' + trackAdminState.dir +
            '&offset=' + trackAdminState.offset + '&q=' + encodeURIComponent(trackAdminState.query));
    }

    function loadAdminTracks(panel) {
        var requestId = adminSectionRequest;
        requestJson('GET', adminTracksUrl(), null, getToken(), function (status, data) {
            if (!isAdminSectionCurrent(panel, requestId)) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.ok) {
                renderAdminPanelMessage(panel, getAdminErrorMessage(data, status), true);
                return;
            }
            renderAdminTracks(panel, data);
        });
    }

    function trackSortArrow(key) {
        if (trackAdminState.sort !== key) {
            return '';
        }
        return trackAdminState.dir === 'asc' ? ' ▲' : ' ▼';
    }

    function renderAdminTracks(panel, data) {
        var rows = data.tracks || [];
        var total = parseInt(data.total, 10) || 0;
        var offset = parseInt(data.offset, 10) || 0;
        trackAdminState.limit = parseInt(data.limit, 10) || 50;
        var signatures = data.signatures || {};
        var signatureTotal = parseInt(signatures.total, 10) || 0;
        var signatureMissing = parseInt(signatures.missing_total, 10) || 0;
        var filters = [['all', 'All tracks'], ['active', 'Active only'], ['inactive', 'Inactive only']];
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>Track base</h2></div>' +
            '<div class="battle-admin-heading-actions"><button class="secondary-button" type="button" data-action="admin-open" data-admin-section="track_upload">Upload tracks</button>' +
            '<button class="secondary-button" type="button" data-action="admin-open" data-admin-section="track-scan">Update Base</button></div></div>' +
            '<p class="analytics-footnote">' + (parseInt(data.active_total, 10) || 0) + ' active · ' +
            (parseInt(data.inactive_total, 10) || 0) + ' inactive. Inactive records keep their likes but are skipped by rotation, search and the cover finder.</p>' +
            '<p class="analytics-footnote admin-signature-summary">' +
            (signatureMissing
                ? 'Signatures (Waves): <strong>' + signatureMissing + '</strong> missing of ' + signatureTotal + ' track' + (signatureTotal === 1 ? '' : 's') + ' — see the list below.'
                : 'Signatures (Waves): all ' + signatureTotal + ' track' + (signatureTotal === 1 ? '' : 's') + ' have a PNG.') +
            '</p>' +
            '<form class="admin-track-toolbar" role="search"><input name="q" type="search" maxlength="120" autocomplete="off" placeholder="Filter by artist, title or genre" value="' + escapeHtml(trackAdminState.query) + '">' +
            '<select name="filter" aria-label="Status filter">';
        for (var f = 0; f < filters.length; f++) {
            html += '<option value="' + filters[f][0] + '"' + (trackAdminState.filter === filters[f][0] ? ' selected' : '') + '>' + filters[f][1] + '</option>';
        }
        html += '</select><button class="secondary-button" type="submit">Apply</button></form>';
        if (!rows.length) {
            panel.innerHTML = html + '<div class="empty-state"><p>No tracks match this filter.</p></div>' +
                missingSignaturesMarkup(signatures) + orphanSignaturesMarkup();
            bindAdminTracks(panel);
            bindAdminOrphanSignatures(panel);
            return;
        }
        var columns = [['name', 'Track'], ['genre', 'Genre'], ['likes', 'Likes'], ['added', 'Added'], ['status', 'Status'], ['signature', 'Waves']];
        html += '<div class="admin-track-head"><span class="admin-track-head-label">Cover</span>';
        for (var c = 0; c < columns.length; c++) {
            html += '<button type="button" data-action="admin-track-sort" data-sort="' + columns[c][0] + '">' +
                columns[c][1] + trackSortArrow(columns[c][0]) + '</button>';
        }
        html += '<span></span></div><div class="admin-track-list">';
        for (var i = 0; i < rows.length; i++) {
            var row = rows[i];
            html += '<div class="admin-track-row' + (row.active ? '' : ' is-inactive') + '">' +
                adminTrackCoverMarkup(row) +
                '<strong title="' + escapeHtml(row.name) + '">' + escapeHtml(String(row.name).replace(/\.mp3$/i, '')) + '</strong>' +
                '<span title="' + escapeHtml(row.genre || '') + '">' + escapeHtml(row.genre || '—') + '</span>' +
                '<span>' + (parseInt(row.likes, 10) || 0) + '</span>' +
                '<span>' + escapeHtml(formatDate(row.added) || '—') + '</span>' +
                '<span class="admin-track-state-label">' + (row.active ? 'active' : 'inactive') + '</span>' +
                '<span class="admin-track-signature' + (row.signature === true ? ' is-present' : (row.signature === false ? ' is-missing' : '')) + '" title="' +
                (row.signature === true ? 'Waves signature present' : (row.signature === false ? 'Waves signature missing' : 'No signature info')) + '">' +
                (row.signature === true ? '✓' : (row.signature === false ? 'missing' : '—')) + '</span>' +
                '<button class="admin-track-state" type="button" data-action="admin-track-state" data-track="' + escapeHtml(row.name) +
                '" data-active="' + (row.active ? '1' : '0') + '">' + (row.active ? 'Deactivate' : 'Activate') + '</button></div>';
        }
        html += '</div><div class="admin-track-pager"><button class="secondary-button" type="button" data-action="admin-track-page" data-page="prev"' +
            (offset > 0 ? '' : ' disabled') + '>Previous</button><span class="analytics-footnote">' +
            (offset + 1) + '–' + (offset + rows.length) + ' of ' + total + '</span>' +
            '<button class="secondary-button" type="button" data-action="admin-track-page" data-page="next"' +
            (offset + rows.length < total ? '' : ' disabled') + '>Next</button></div>';
        panel.innerHTML = html + missingSignaturesMarkup(signatures) + orphanSignaturesMarkup();
        bindAdminTracks(panel);
        bindAdminOrphanSignatures(panel);
    }

    function missingSignaturesMarkup(signatures) {
        var missing = signatures && signatures.missing ? signatures.missing : [];
        if (!missing.length) {
            return '';
        }
        var html = '<section class="admin-missing-signatures">' +
            '<h3 class="cover-finder-subtitle">Missing signatures (' + missing.length + ')</h3>' +
            '<p class="admin-cover-hint">Tracks in the base without a waveform PNG in mp3_lradio/main/base/&lt;genre&gt;/Waves/.</p>' +
            '<div class="admin-cover-list missing-signature-list">';
        for (var i = 0; i < missing.length; i++) {
            var item = missing[i];
            var meta = (item.genre || 'no genre') + ' · ' + (item.expected || '') + (item.active === false ? ' · inactive' : '');
            html += '<article class="admin-cover-row orphan-row">' +
                '<div class="orphan-row-main"><div class="orphan-row-copy"><strong>' +
                escapeHtml(String(item.name || '').replace(/\.mp3$/i, '')) + '</strong><small>' + escapeHtml(meta) + '</small></div></div>' +
                '</article>';
        }
        html += '</div></section>';
        return html;
    }

    function orphanSignaturesMarkup() {
        return '<section class="orphan-signatures">' +
            '<h3 class="cover-finder-subtitle">Orphan signatures</h3>' +
            '<p class="admin-cover-hint">Waveform images in the Waves folders that no active track uses (removed or inactive tracks).</p>' +
            '<div class="cover-finder-controls">' +
            '<button class="secondary-button" type="button" data-orphan-waves-scan>Check orphan signatures</button>' +
            '<button class="admin-danger-button" type="button" data-orphan-waves-delete disabled>Delete all orphan signatures</button>' +
            '</div>' +
            '<p class="form-status orphan-waves-status" role="status"></p>' +
            '<div class="admin-cover-list orphan-wave-list"></div>' +
            '</section>';
    }

    function bindAdminOrphanSignatures(panel) {
        var scanBtn = panel.querySelector('[data-orphan-waves-scan]');
        var deleteBtn = panel.querySelector('[data-orphan-waves-delete]');
        var statusEl = panel.querySelector('.orphan-waves-status');
        var list = panel.querySelector('.orphan-wave-list');
        if (!scanBtn || !deleteBtn || !statusEl || !list) {
            return;
        }
        var orphanWaves = [];

        function render() {
            if (!orphanWaves.length) {
                list.innerHTML = '';
                deleteBtn.disabled = true;
                return;
            }
            var html = '';
            var lastFolder = '';
            for (var i = 0; i < orphanWaves.length; i++) {
                var item = orphanWaves[i];
                if (item.folder !== lastFolder) {
                    lastFolder = item.folder;
                    html += '<div class="orphan-folder-heading">' + escapeHtml(item.folder) + '</div>';
                }
                html += '<article class="admin-cover-row orphan-row" data-file="' + escapeHtml(item.file) + '">' +
                    '<div class="orphan-row-main">' +
                    '<img class="orphan-wave" src="' + escapeHtml(legacyUrl(item.url)) + '" alt="" loading="lazy">' +
                    '<div class="orphan-row-copy"><strong>' + escapeHtml(item.name) + '</strong><small>' + orphanSizeKb(item.size) + ' KB</small></div>' +
                    '</div>' +
                    '<div class="admin-cover-actions"><button class="admin-danger-button orphan-remove" type="button">Delete</button></div>' +
                    '</article>';
            }
            list.innerHTML = html;
            var buttons = list.querySelectorAll('.orphan-remove');
            for (var b = 0; b < buttons.length; b++) {
                buttons[b].addEventListener('click', function () {
                    var row = this.closest ? this.closest('.orphan-row') : null;
                    if (!row) {
                        return;
                    }
                    remove([row.getAttribute('data-file')], function () { scan(); });
                });
            }
            deleteBtn.disabled = false;
        }

        function remove(files, done, totals) {
            totals = totals || { deleted: 0, failed: 0 };
            if (!files.length) {
                if (done) {
                    done(totals);
                }
                return;
            }
            var batch = files.slice(0, 100);
            var rest = files.slice(100);
            setOrphanStatus(statusEl, 'Deleting orphan signatures…', '');
            requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({ action: 'orphan_wave_delete', files: batch }), getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    var errorMessage = 'Could not delete signatures: ' + getAdminErrorMessage(data, code);
                    setOrphanStatus(statusEl, errorMessage, 'notice notice-error');
                    showToast(errorMessage);
                    return;
                }
                totals.deleted += parseInt(data.deleted, 10) || 0;
                totals.failed += data.failed ? data.failed.length : 0;
                if (rest.length) {
                    remove(rest, done, totals);
                    return;
                }
                var message = 'Deleted ' + totals.deleted + ' orphan signature' + (totals.deleted === 1 ? '' : 's') +
                    (totals.failed ? ', ' + totals.failed + ' could not be deleted' : '') + '.';
                setOrphanStatus(statusEl, message, totals.failed ? 'notice notice-warning' : 'notice notice-success');
                showToast(message);
                if (done) {
                    done(totals);
                }
            });
        }

        function scan() {
            setOrphanStatus(statusEl, 'Checking Waves folders…', '');
            requestJson('GET', rootUrl('admin_tools.php?section=cover_finder&action=orphan_waves'), null, getToken(), function (code, data) {
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    setOrphanStatus(statusEl, 'Could not check signatures: ' + getAdminErrorMessage(data, code), 'notice notice-error');
                    return;
                }
                orphanWaves = data.orphans || [];
                render();
                if (!orphanWaves.length) {
                    setOrphanStatus(statusEl, 'No orphan signatures: ' + (data.total || 0) + ' image(s) scanned, all belong to tracks in the base.', 'notice notice-info');
                    return;
                }
                setOrphanStatus(statusEl, orphanWaves.length + ' orphan signature' +
                    (orphanWaves.length === 1 ? '' : 's') + ' found (' + (data.total || 0) + ' image(s) scanned).', 'notice notice-warning');
            });
        }

        scanBtn.addEventListener('click', scan);
        deleteBtn.addEventListener('click', function () {
            if (!orphanWaves.length) {
                return;
            }
            if (!window.confirm('Delete all ' + orphanWaves.length + ' orphan signature(s) from the server?')) {
                return;
            }
            var files = [];
            for (var i = 0; i < orphanWaves.length; i++) {
                files.push(orphanWaves[i].file);
            }
            deleteBtn.disabled = true;
            remove(files, function () {
                scan();
            });
        });
    }

    // ---- Track base: cover preview (custom / show logo / web / station logo) and replacement ----
    var adminTrackCoverCache = {};

    function adminTrackCoverMarkup(row) {
        var fallback = rootUrl('assets/img/lugaradio_white.jpg');
        var hasCover = !!row.cover;
        var coverUrl = hasCover ? legacyUrl(row.cover) : fallback;
        return '<div class="admin-track-cover' + (hasCover ? ' is-custom' : '') + '" data-track="' + escapeHtml(row.name) + '"' +
            ' data-cover="' + (hasCover ? escapeHtml(row.cover) : '') + '">' +
            '<label class="admin-track-cover-thumb" title="Click to change the cover">' +
            '<img class="admin-track-cover-img" src="' + escapeHtml(coverUrl) + '" alt="" loading="lazy"' +
            ' onerror="this.onerror=null;this.src=\'' + fallback + '\'">' +
            '<input type="file" class="admin-track-cover-file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
            '<button type="button" class="admin-track-cover-remove"' + (hasCover ? '' : ' hidden') +
            ' title="Remove uploaded cover" aria-label="Remove uploaded cover">×</button>' +
            '<div class="admin-track-cover-meta">' +
            '<span class="admin-track-cover-source' + (hasCover ? ' is-custom' : '') + '" title="' +
            (hasCover ? 'Custom cover uploaded in the admin' : 'Searching which cover the site uses…') + '">' +
            (hasCover ? 'Custom' : 'Auto') + '</span>' +
            '<span class="admin-track-cover-buttons">' +
            '<label class="admin-track-cover-btn">Change<input type="file" class="admin-track-cover-file" accept="image/jpeg,image/png,image/gif" hidden></label>' +
            '<button type="button" class="admin-track-cover-btn admin-track-cover-paste" title="Paste a copied image from the clipboard">Paste</button>' +
            '</span>' +
            '<small class="admin-track-cover-status" role="status"></small>' +
            '</div></div>';
    }

    // Resolves which artwork the site picks automatically: show logo -> iTunes search -> station logo.
    function resolveAdminTrackCoverSource(trackName, callback) {
        var cacheKey = String(trackName || '').toLowerCase();
        if (Object.prototype.hasOwnProperty.call(adminTrackCoverCache, cacheKey)) {
            callback(adminTrackCoverCache[cacheKey]);
            return;
        }
        var track = parseTrackName(trackName);
        findShowArtwork(track, function (showUrl) {
            if (showUrl) {
                adminTrackCoverCache[cacheKey] = { url: showUrl, source: 'show' };
                callback(adminTrackCoverCache[cacheKey]);
                return;
            }
            findItunesArtwork(track, function (itunesUrl) {
                adminTrackCoverCache[cacheKey] = itunesUrl
                    ? { url: itunesUrl, source: 'itunes' }
                    : { url: '', source: 'fallback' };
                callback(adminTrackCoverCache[cacheKey]);
            });
        });
    }

    function applyTrackCoverPreview(coverEl, result) {
        if (!coverEl || !result || coverEl.getAttribute('data-cover')) {
            return; // a custom cover was already set while the lookup was running
        }
        var img = coverEl.querySelector('.admin-track-cover-img');
        var label = coverEl.querySelector('.admin-track-cover-source');
        if (img && result.url) {
            img.src = result.url;
        }
        if (label) {
            if (result.source === 'show') {
                label.textContent = 'Show';
                label.title = 'Uses the mixshow logo (matched by show title from the Air Schedule)';
            } else if (result.source === 'itunes') {
                label.textContent = 'Web';
                label.title = 'Artwork found on the internet (iTunes search)';
            } else {
                label.textContent = 'Logo';
                label.title = 'No artwork found — the station logo is shown';
            }
        }
        coverEl.setAttribute('data-cover-source', result.source || '');
    }

    function resolveTrackBaseCovers(panel) {
        var covers = panel.querySelectorAll('.admin-track-cover[data-cover=""]');
        if (!covers.length) {
            return;
        }
        var index = 0;
        var active = 0;
        function pump() {
            if (!panel.isConnected || panel.hidden) {
                return;
            }
            while (active < 3 && index < covers.length) {
                (function (coverEl) {
                    active++;
                    resolveAdminTrackCoverSource(coverEl.getAttribute('data-track') || '', function (result) {
                        active--;
                        if (panel.isConnected && !panel.hidden && coverEl.parentNode) {
                            applyTrackCoverPreview(coverEl, result);
                        }
                        pump();
                    });
                })(covers[index++]);
            }
        }
        pump();
    }

    function applyTrackCoverToRow(coverEl, coverUrl) {
        if (!coverEl) {
            return;
        }
        var img = coverEl.querySelector('.admin-track-cover-img');
        var source = coverEl.querySelector('.admin-track-cover-source');
        var removeBtn = coverEl.querySelector('.admin-track-cover-remove');
        var fallback = rootUrl('assets/img/lugaradio_white.jpg');
        if (coverUrl) {
            if (img) {
                img.src = coverUrl;
            }
            coverEl.setAttribute('data-cover', coverUrl);
            coverEl.setAttribute('data-cover-source', 'custom');
            coverEl.classList.add('is-custom');
            if (source) {
                source.textContent = 'Custom';
                source.title = 'Custom cover uploaded in the admin';
                source.classList.add('is-custom');
            }
            if (removeBtn) {
                removeBtn.hidden = false;
            }
        } else {
            coverEl.setAttribute('data-cover', '');
            coverEl.classList.remove('is-custom');
            if (img) {
                img.src = fallback;
            }
            if (source) {
                source.textContent = 'Auto';
                source.title = 'Searching which cover the site uses…';
                source.classList.remove('is-custom');
            }
            if (removeBtn) {
                removeBtn.hidden = true;
            }
        }
    }

    function refreshTrackCoverAuto(coverEl) {
        var trackName = coverEl ? (coverEl.getAttribute('data-track') || '') : '';
        if (!coverEl || !trackName) {
            return;
        }
        resolveAdminTrackCoverSource(trackName, function (result) {
            if (coverEl.parentNode && !coverEl.getAttribute('data-cover')) {
                applyTrackCoverPreview(coverEl, result);
            }
        });
    }

    function uploadTrackCoverBlob(trackName, blob, status, done, coverEl) {
        var formData = new FormData();
        formData.append('avatar', blob, 'cover.jpg');
        request('POST', rootUrl('admin_tools.php?action=track_cover&track=' + encodeURIComponent(trackName)), formData, {
            Authorization: 'Bearer ' + getToken()
        }, function (code, responseText) {
            var data = null;
            try { data = JSON.parse(responseText); } catch (error) { data = null; }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.textContent = 'The cover could not be saved' + (data && data.error ? ' (' + data.error + ')' : '') + '.';
                }
                done(false);
                return;
            }
            var coverUrl = data.cover ? legacyUrl(data.cover) : '';
            if (coverUrl) {
                applyTrackCoverToRow(coverEl, coverUrl);
                adminTrackCoverCache[String(trackName || '').toLowerCase()] = { url: coverUrl, source: 'custom' };
            }
            resetLocalCovers();
            if (status) {
                status.textContent = '';
            }
            showToast('Track cover saved.');
            done(true);
        });
    }

    function openTrackCoverEditor(coverEl, image) {
        var trackName = coverEl.getAttribute('data-track') || '';
        var status = coverEl.querySelector('.admin-track-cover-status');
        openShowLogoEditor(trackName, image, status, '', {
            title: 'Edit cover image',
            hint: 'The cover is saved as a square 600×600 JPEG used on the site.',
            saveLabel: 'Save cover',
            upload: function (blob, uploadStatus, done) {
                uploadTrackCoverBlob(trackName, blob, uploadStatus, done, coverEl);
            }
        });
    }

    function bindTrackCoverRow(coverEl) {
        var trackName = coverEl.getAttribute('data-track') || '';
        var status = coverEl.querySelector('.admin-track-cover-status');
        var fileInputs = coverEl.querySelectorAll('.admin-track-cover-file');
        for (var f = 0; f < fileInputs.length; f++) {
            fileInputs[f].addEventListener('change', function () {
                var input = this;
                var file = input.files && input.files.length ? input.files[0] : null;
                if (!file) {
                    return;
                }
                input.value = '';
                if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
                    if (status) {
                        status.textContent = 'Use a JPEG, PNG or GIF under 10 MB.';
                    }
                    return;
                }
                if (status) {
                    status.textContent = 'Reading image…';
                }
                loadShowLogoImageFromBlob(file, status, function (image) {
                    openTrackCoverEditor(coverEl, image);
                });
            });
        }
        var pasteBtn = coverEl.querySelector('.admin-track-cover-paste');
        if (pasteBtn) {
            pasteBtn.addEventListener('click', function () {
                if (status) {
                    status.textContent = 'Reading the clipboard…';
                }
                readClipboardImage(function (blob) {
                    if (status) {
                        status.textContent = 'Reading image…';
                    }
                    loadShowLogoImageFromBlob(blob, status, function (image) {
                        openTrackCoverEditor(coverEl, image);
                    });
                }, function (message) {
                    if (status) {
                        status.textContent = message;
                    }
                });
            });
        }
        var removeBtn = coverEl.querySelector('.admin-track-cover-remove');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                if (!window.confirm('Remove the uploaded cover? The site will use the automatic cover again.')) {
                    return;
                }
                if (status) {
                    status.textContent = 'Removing…';
                }
                requestJson('POST', rootUrl('admin_tools.php'), JSON.stringify({ action: 'track_cover_delete', track: trackName }), getToken(), function (code, data) {
                    if (code < 200 || code >= 300 || !data || !data.ok) {
                        if (status) {
                            status.textContent = 'The cover could not be removed.';
                        }
                        return;
                    }
                    applyTrackCoverToRow(coverEl, '');
                    delete adminTrackCoverCache[String(trackName || '').toLowerCase()];
                    resetLocalCovers();
                    if (status) {
                        status.textContent = '';
                    }
                    showToast('Cover removed. Automatic cover will be used again.');
                    refreshTrackCoverAuto(coverEl);
                });
            });
        }
    }

    function bindAdminTracks(panel) {
        var form = panel.querySelector('.admin-track-toolbar');
        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                trackAdminState.query = form.elements.q.value.trim();
                trackAdminState.filter = form.elements.filter.value;
                trackAdminState.offset = 0;
                loadAdminTracks(panel);
            });
        }
        var coverEls = panel.querySelectorAll('.admin-track-cover');
        for (var c = 0; c < coverEls.length; c++) {
            bindTrackCoverRow(coverEls[c]);
        }
        resolveTrackBaseCovers(panel);
    }

    function sortAdminTracks(button) {
        var panel = button.closest('.admin-panel');
        var sort = button.getAttribute('data-sort');
        if (trackAdminState.sort === sort) {
            trackAdminState.dir = trackAdminState.dir === 'asc' ? 'desc' : 'asc';
        } else {
            trackAdminState.sort = sort;
            trackAdminState.dir = 'asc';
        }
        trackAdminState.offset = 0;
        if (panel) {
            loadAdminTracks(panel);
        }
    }

    function pageAdminTracks(button) {
        var panel = button.closest('.admin-panel');
        var step = trackAdminState.limit || 50;
        var next = button.getAttribute('data-page') === 'next';
        trackAdminState.offset = Math.max(0, trackAdminState.offset + (next ? step : -step));
        if (panel) {
            loadAdminTracks(panel);
        }
    }

    function toggleAdminTrack(button) {
        var panel = button.closest('.admin-panel');
        var name = button.getAttribute('data-track');
        var active = button.getAttribute('data-active') !== '1';
        button.disabled = true;
        adminToolsRequest('POST', '', { action: 'track_state', name: name, active: active ? 1 : 0 }, function (status, data) {
            button.disabled = false;
            if (status < 200 || status >= 300 || !data || !data.ok) {
                showToast(getAdminErrorMessage(data, status));
                return;
            }
            showToast(active ? 'Track activated.' : 'Track marked inactive.');
            if (panel) {
                loadAdminTracks(panel);
            }
        });
    }

    function renderAdminIp(panel, streams) {
        var html = '<div class="section-heading"><div><p class="eyebrow">ADMINISTRATION</p><h2>IP connections</h2></div></div>';
        if (!streams.length) {
            panel.innerHTML = html + '<div class="empty-state"><p>No IP connection records are available.</p></div>';
            return;
        }
        html += '<div class="admin-ip-streams">';
        for (var i = 0; i < streams.length; i++) {
            html += '<section class="admin-ip-stream"><h3>' + escapeHtml(streams[i].name) + '</h3><div class="admin-ip-list">';
            for (var j = 0; j < streams[i].entries.length; j++) {
                html += '<div><code>' + escapeHtml(streams[i].entries[j].ip) + '</code><span>' + escapeHtml(streams[i].entries[j].connections) + ' connection(s)</span></div>';
            }
            html += '</div></section>';
        }
        panel.innerHTML = html + '</div>';
    }

    function submitAdminForm(form) {
        var action = form.getAttribute('data-admin-submit');
        var payload = { action: action };
        var inputs = form.querySelectorAll('input, select, textarea');
        for (var i = 0; i < inputs.length; i++) {
            var input = inputs[i];
            if (!input.name) {
                continue;
            }
            if (/^week[0-3]$/.test(input.name)) {
                if (!payload.weeks) {
                    payload.weeks = [];
                }
                payload.weeks[parseInt(input.name.substring(4), 10)] = input.checked ? 1 : 0;
            } else if (input.type === 'checkbox') {
                payload[input.name] = input.checked ? 1 : 0;
            } else {
                payload[input.name] = input.value;
            }
        }
        if (action === 'update_user') {
            payload.shows = [];
            var showChecks = form.querySelectorAll('.admin-user-show-input');
            for (var sc = 0; sc < showChecks.length; sc++) {
                if (showChecks[sc].checked) {
                    payload.shows.push({
                        author: showChecks[sc].getAttribute('data-show-author') || '',
                        title: showChecks[sc].getAttribute('data-show-title') || ''
                    });
                }
            }
        }
        if (action === 'update_user' && payload.username === getUserName() && parseInt(payload.level, 10) !== 1) {
            showToast('You cannot remove your own Admin access.');
            return;
        }
        var button = form.querySelector('button[type="submit"]');
        var status = form.querySelector('.form-status');
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Saving…';
        }
        adminToolsRequest('POST', '', payload, function (code, data) {
            if (button) {
                button.disabled = false;
            }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                if (status) {
                    status.className = 'form-status is-error';
                    status.textContent = getAdminErrorMessage(data, code);
                }
                return;
            }
            if (status) {
                status.className = 'form-status is-success';
                status.textContent = 'Saved.';
            }
            if (action === 'update_user') {
                var flagRow = form.closest ? form.closest('.admin-user-row') : null;
                var flagImage = flagRow ? flagRow.querySelector('summary .admin-user-flag') : null;
                if (flagImage && /^[A-Za-z]{2}$/.test(payload.country || '')) {
                    var flagUrl = 'https://flagcdn.com/w40/' + payload.country.toLowerCase() + '.png';
                    if (flagImage.tagName === 'IMG') {
                        flagImage.src = flagUrl;
                    } else {
                        var newFlag = document.createElement('img');
                        newFlag.className = 'admin-user-flag';
                        newFlag.src = flagUrl;
                        newFlag.alt = payload.country;
                        flagImage.parentNode.replaceChild(newFlag, flagImage);
                    }
                }
            }
            if (action === 'update_user' && payload.username === getUserName()) {
                try {
                    localStorage.setItem('lradio_level', String(payload.level));
                } catch (error) {
                    showToast('Saved, but the account role could not be updated in this browser.');
                }
                updateNavigation(currentPage);
                if (parseInt(payload.level, 10) !== 1) {
                    loadAccountPage();
                }
            } else if (action === 'add_schedule' || action === 'update_schedule' || action === 'update_chat') {
                if (action === 'add_schedule' || action === 'update_schedule') {
                    scheduleCache = null;
                    delete feedCache[legacyUrl('data/air_base.txt')];
                }
                openAdminSection(action.indexOf('schedule') !== -1 ? 'schedule' : 'chat');
            }
        });
    }

    function deleteAdminRecord(action, index) {
        var prompt = action === 'delete_chat' ? 'Delete this chat message permanently?' : 'Delete this scheduled show?';
        if (!window.confirm(prompt)) {
            return;
        }
        adminToolsRequest('POST', '', { action: action, index: parseInt(index, 10) }, function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.ok) {
                showToast(getAdminErrorMessage(data, status));
                return;
            }
            if (action === 'delete_schedule') {
                scheduleCache = null;
                delete feedCache[legacyUrl('data/air_base.txt')];
            }
            openAdminSection(action === 'delete_chat' ? 'chat' : 'schedule');
        });
    }

    function bindCountryFlagPreview() {
        var select = document.getElementById('account-country');
        var preview = document.getElementById('country-flag-preview');
        var image = document.getElementById('country-flag-image');
        var fallback = document.getElementById('country-flag-fallback');
        if (!select || !preview || !image || !fallback) {
            return;
        }
        function updateFlag() {
            var code = select.value;
            preview.hidden = false;
            fallback.textContent = code ? countryFlag(code) : '';
            image.hidden = !code;
            image.onerror = function () {
                image.hidden = true;
                fallback.hidden = !code;
            };
            fallback.hidden = true;
            image.alt = code ? countryLabel(code, null) + ' flag' : '';
            if (code) {
                image.src = 'https://flagcdn.com/w80/' + code.toLowerCase() + '.png';
            } else {
                image.removeAttribute('src');
            }
        }
        select.addEventListener('change', updateFlag);
        updateFlag();
    }

    function countryFlag(code) {
        var first = String(code || '').toUpperCase().charCodeAt(0);
        var second = String(code || '').toUpperCase().charCodeAt(1);
        if (first < 65 || first > 90 || second < 65 || second > 90) {
            return '';
        }
        return String.fromCharCode(0xD83C, 0xDDE6 + first - 65, 0xD83C, 0xDDE6 + second - 65);
    }

    function countryLabel(code, names) {
        if (names) {
            try {
                var localizedName = names.of(code);
                if (localizedName && localizedName.toUpperCase() !== code) {
                    return localizedName;
                }
            } catch (error) {
                // Fall through to the bundled labels for browsers without region names.
            }
        }
        if (!fallbackCountryNames) {
            fallbackCountryNames = {
            AD: 'Andorra', AE: 'United Arab Emirates', AF: 'Afghanistan', AG: 'Antigua and Barbuda', AI: 'Anguilla',
            AL: 'Albania', AM: 'Armenia', AO: 'Angola', AQ: 'Antarctica', AR: 'Argentina', AS: 'American Samoa',
            AT: 'Austria', AU: 'Australia', AW: 'Aruba', AX: 'Åland Islands', AZ: 'Azerbaijan', BA: 'Bosnia and Herzegovina',
            BB: 'Barbados', BD: 'Bangladesh', BE: 'Belgium', BF: 'Burkina Faso', BG: 'Bulgaria', BH: 'Bahrain',
            BI: 'Burundi', BJ: 'Benin', BL: 'Saint Barthélemy', BM: 'Bermuda', BN: 'Brunei', BO: 'Bolivia',
            BQ: 'Caribbean Netherlands', BR: 'Brazil', BS: 'Bahamas', BT: 'Bhutan', BV: 'Bouvet Island', BW: 'Botswana',
            BY: 'Belarus', BZ: 'Belize', CA: 'Canada', CC: 'Cocos Islands', CD: 'DR Congo',
            CF: 'Central African Republic', CG: 'Republic of the Congo', CH: 'Switzerland', CI: 'Côte d’Ivoire',
            CK: 'Cook Islands', CL: 'Chile', CM: 'Cameroon', CN: 'China', CO: 'Colombia', CR: 'Costa Rica',
            CU: 'Cuba', CV: 'Cape Verde', CW: 'Curaçao', CX: 'Christmas Island', CY: 'Cyprus', CZ: 'Czechia',
            DE: 'Germany', DJ: 'Djibouti', DK: 'Denmark', DM: 'Dominica', DO: 'Dominican Republic', DZ: 'Algeria',
            EC: 'Ecuador', EE: 'Estonia', EG: 'Egypt', ER: 'Eritrea', ES: 'Spain', ET: 'Ethiopia', FI: 'Finland',
            FJ: 'Fiji', FK: 'Falkland Islands', FM: 'Micronesia', FO: 'Faroe Islands', FR: 'France', GA: 'Gabon',
            GB: 'United Kingdom', GD: 'Grenada', GE: 'Georgia', GF: 'French Guiana', GG: 'Guernsey', GH: 'Ghana',
            GI: 'Gibraltar', GL: 'Greenland', GM: 'Gambia', GN: 'Guinea', GP: 'Guadeloupe', GQ: 'Equatorial Guinea',
            GR: 'Greece', GT: 'Guatemala', GU: 'Guam', GW: 'Guinea-Bissau', GY: 'Guyana', HK: 'Hong Kong',
            HM: 'Heard Island and McDonald Islands', HN: 'Honduras', HR: 'Croatia', HT: 'Haiti', HU: 'Hungary',
            ID: 'Indonesia', IE: 'Ireland', IL: 'Israel', IM: 'Isle of Man', IN: 'India', IO: 'British Indian Ocean Territory',
            IQ: 'Iraq', IR: 'Iran', IS: 'Iceland', IT: 'Italy', JE: 'Jersey', JM: 'Jamaica', JO: 'Jordan',
            JP: 'Japan', KE: 'Kenya', KG: 'Kyrgyzstan', KH: 'Cambodia', KI: 'Kiribati', KM: 'Comoros',
            KN: 'Saint Kitts and Nevis', KP: 'North Korea', KR: 'South Korea', KW: 'Kuwait', KY: 'Cayman Islands',
            KZ: 'Kazakhstan', LA: 'Laos', LB: 'Lebanon', LC: 'Saint Lucia', LI: 'Liechtenstein', LK: 'Sri Lanka',
            LR: 'Liberia', LS: 'Lesotho', LT: 'Lithuania', LU: 'Luxembourg', LV: 'Latvia', LY: 'Libya', MA: 'Morocco',
            MC: 'Monaco', MD: 'Moldova', ME: 'Montenegro', MF: 'Saint Martin', MG: 'Madagascar', MH: 'Marshall Islands',
            MK: 'North Macedonia', ML: 'Mali', MM: 'Myanmar', MN: 'Mongolia', MO: 'Macao', MP: 'Northern Mariana Islands',
            MQ: 'Martinique', MR: 'Mauritania', MS: 'Montserrat', MT: 'Malta', MU: 'Mauritius', MV: 'Maldives',
            MW: 'Malawi', MX: 'Mexico', MY: 'Malaysia', MZ: 'Mozambique', NA: 'Namibia', NC: 'New Caledonia',
            NE: 'Niger', NF: 'Norfolk Island', NG: 'Nigeria', NI: 'Nicaragua', NL: 'Netherlands', NO: 'Norway',
            NP: 'Nepal', NR: 'Nauru', NU: 'Niue', NZ: 'New Zealand', OM: 'Oman', PA: 'Panama', PE: 'Peru',
            PF: 'French Polynesia', PG: 'Papua New Guinea', PH: 'Philippines', PK: 'Pakistan', PL: 'Poland',
            PM: 'Saint Pierre and Miquelon', PN: 'Pitcairn Islands', PR: 'Puerto Rico', PS: 'Palestine', PT: 'Portugal',
            PW: 'Palau', PY: 'Paraguay', QA: 'Qatar', RE: 'Réunion', RO: 'Romania', RS: 'Serbia', RU: 'Russia',
            RW: 'Rwanda', SA: 'Saudi Arabia', SB: 'Solomon Islands', SC: 'Seychelles', SD: 'Sudan', SE: 'Sweden',
            SG: 'Singapore', SH: 'Saint Helena', SI: 'Slovenia', SJ: 'Svalbard and Jan Mayen', SK: 'Slovakia',
            SL: 'Sierra Leone', SM: 'San Marino', SN: 'Senegal', SO: 'Somalia', SR: 'Suriname', SS: 'South Sudan',
            ST: 'São Tomé and Príncipe', SV: 'El Salvador', SX: 'Sint Maarten', SY: 'Syria', SZ: 'Eswatini',
            TC: 'Turks and Caicos Islands', TD: 'Chad', TF: 'French Southern Territories', TG: 'Togo', TH: 'Thailand',
            TJ: 'Tajikistan', TK: 'Tokelau', TL: 'Timor-Leste', TM: 'Turkmenistan', TN: 'Tunisia', TO: 'Tonga',
            TR: 'Türkiye', TT: 'Trinidad and Tobago', TV: 'Tuvalu', TW: 'Taiwan', TZ: 'Tanzania', UA: 'Ukraine',
            UG: 'Uganda', UM: 'U.S. Outlying Islands', US: 'United States', UY: 'Uruguay', UZ: 'Uzbekistan',
            VA: 'Vatican City', VC: 'Saint Vincent and the Grenadines', VE: 'Venezuela', VG: 'British Virgin Islands',
            VI: 'U.S. Virgin Islands', VN: 'Vietnam', VU: 'Vanuatu', WF: 'Wallis and Futuna', WS: 'Samoa',
            XK: 'Kosovo', YE: 'Yemen', YT: 'Mayotte', ZA: 'South Africa', ZM: 'Zambia', ZW: 'Zimbabwe'
            };
        }
        return fallbackCountryNames[code] || 'Unknown country';
    }

    function populateCountrySelect(select, selectedCountry) {
        if (!select) {
            return;
        }
        var countryCodes = ('AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW').split(' ');
        countryCodes.splice(countryCodes.indexOf('RW'), 0, 'RU');
        var names = null;
        if (window.Intl && window.Intl.DisplayNames) {
            try {
                names = new window.Intl.DisplayNames(['en'], { type: 'region' });
            } catch (error) {
                names = null;
            }
        }
        var aliases = {
            CYPRUS: 'CY',
            USA: 'US',
            UK: 'GB',
            'UNITED STATES': 'US',
            'UNITED KINGDOM': 'GB'
        };
        var selected = String(selectedCountry || '').toUpperCase();
        if (aliases[selected]) {
            selected = aliases[selected];
        }
        if (countryCodes.indexOf(selected) === -1) {
            selected = '';
            if (selectedCountry) {
                for (var countryIndex = 0; countryIndex < countryCodes.length; countryIndex++) {
                    if (countryLabel(countryCodes[countryIndex], names).toUpperCase() ===
                            String(selectedCountry).toUpperCase()) {
                        selected = countryCodes[countryIndex];
                        break;
                    }
                }
            }
        }
        var options = '<option value=""' + (selected ? '' : ' selected') + '>Select a country</option>';
        for (var i = 0; i < countryCodes.length; i++) {
            var code = countryCodes[i];
            options += '<option value="' + code + '"' + (code === selected ? ' selected' : '') +
                ' data-flag="' + countryFlag(code) + '">' + countryFlag(code) + ' ' +
                escapeHtml(countryLabel(code, names)) + '</option>';
        }
        select.innerHTML = options;
        select.setAttribute('data-initial-value', selected);
    }

    function bindAvatarCropControls() {
        var canvas = document.getElementById('avatar-crop-canvas');
        var zoom = document.getElementById('avatar-zoom');
        var fileInput = document.getElementById('avatar-file');
        if (!canvas || !zoom || !fileInput) {
            return;
        }
        fileInput.addEventListener('change', function () {
            prepareAvatarCrop(fileInput.files && fileInput.files.length ? fileInput.files[0] : null);
        });
        zoom.addEventListener('input', function () {
            var oldScale = avatarCropBaseScale * avatarCropScale;
            var focusX = oldScale ? (canvas.width / 2 - avatarCropX) / oldScale : 0;
            var focusY = oldScale ? (canvas.height / 2 - avatarCropY) / oldScale : 0;
            avatarCropScale = parseFloat(zoom.value) || 1;
            var newScale = avatarCropBaseScale * avatarCropScale;
            avatarCropX = canvas.width / 2 - focusX * newScale;
            avatarCropY = canvas.height / 2 - focusY * newScale;
            drawAvatarCrop();
        });
        canvas.addEventListener('pointerdown', function (event) {
            if (!avatarCropImage) {
                return;
            }
            avatarCropPointer = { x: event.clientX, y: event.clientY };
            if (canvas.setPointerCapture) {
                canvas.setPointerCapture(event.pointerId);
            }
            event.preventDefault();
        });
        canvas.addEventListener('pointermove', function (event) {
            if (!avatarCropPointer || !avatarCropImage) {
                return;
            }
            var bounds = canvas.getBoundingClientRect();
            var scaleX = canvas.width / Math.max(1, bounds.width);
            var scaleY = canvas.height / Math.max(1, bounds.height);
            avatarCropX += (event.clientX - avatarCropPointer.x) * scaleX;
            avatarCropY += (event.clientY - avatarCropPointer.y) * scaleY;
            avatarCropPointer = { x: event.clientX, y: event.clientY };
            drawAvatarCrop();
        });
        canvas.addEventListener('pointerup', function () {
            avatarCropPointer = null;
        });
        canvas.addEventListener('pointercancel', function () {
            avatarCropPointer = null;
        });
    }

    function prepareAvatarCrop(file) {
        var controls = document.getElementById('avatar-crop-controls');
        var status = document.getElementById('avatar-upload-status');
        if (!file || !controls) {
            return;
        }
        avatarCropImage = null;
        controls.hidden = true;
        if (!/^image\/(jpeg|png|gif)$/.test(file.type) || file.size > 10485760) {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'Choose a JPEG, PNG or GIF image smaller than 10 MB.';
            } else {
                showToast('Choose a JPEG, PNG or GIF image smaller than 10 MB.');
            }
            return;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Reading photo…';
        }
        var reader = new FileReader();
        reader.onload = function () {
            var image = new Image();
            image.onload = function () {
                if (image.width * image.height > 40000000 || image.width > 10000 || image.height > 10000) {
                    if (status) {
                        status.className = 'form-status is-error';
                        status.textContent = 'This image resolution is too large to process.';
                    }
                    return;
                }
                avatarCropImage = image;
                avatarCropBaseScale = Math.max(512 / image.width, 512 / image.height);
                avatarCropScale = 1;
                avatarCropX = (512 - image.width * avatarCropBaseScale) / 2;
                avatarCropY = (512 - image.height * avatarCropBaseScale) / 2;
                document.getElementById('avatar-zoom').value = '1';
                controls.hidden = false;
                if (status) {
                    status.className = 'form-status';
                    status.textContent = 'Drag the photo to position it, then adjust the zoom.';
                }
                drawAvatarCrop();
            };
            image.onerror = function () {
                if (status) {
                    status.className = 'form-status is-error';
                    status.textContent = 'The selected image could not be opened.';
                }
            };
            image.src = reader.result;
        };
        reader.onerror = function () {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'The selected image could not be read.';
            }
        };
        reader.readAsDataURL(file);
    }

    function drawAvatarCrop() {
        var canvas = document.getElementById('avatar-crop-canvas');
        if (!canvas || !avatarCropImage) {
            return;
        }
        var context = canvas.getContext('2d');
        var drawWidth = avatarCropImage.width * avatarCropBaseScale * avatarCropScale;
        var drawHeight = avatarCropImage.height * avatarCropBaseScale * avatarCropScale;
        avatarCropX = Math.min(0, Math.max(canvas.width - drawWidth, avatarCropX));
        avatarCropY = Math.min(0, Math.max(canvas.height - drawHeight, avatarCropY));
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.imageSmoothingEnabled = true;
        context.imageSmoothingQuality = 'high';
        context.drawImage(avatarCropImage, avatarCropX, avatarCropY, drawWidth, drawHeight);
    }

    function saveAvatarCrop() {
        var canvas = document.getElementById('avatar-crop-canvas');
        var status = document.getElementById('avatar-upload-status');
        var saveButton = document.querySelector('[data-action="save-avatar"]');
        if (!canvas || !avatarCropImage) {
            showToast('Choose a photo and position the crop first.');
            return;
        }
        if (!canvas.toBlob) {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'This browser cannot prepare a cropped image. Please use a modern browser.';
            }
            return;
        }
        if (saveButton) {
            saveButton.disabled = true;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Preparing cropped photo…';
        }
        canvas.toBlob(function (blob) {
            if (!blob) {
                if (saveButton) {
                    saveButton.disabled = false;
                }
                if (status) {
                    status.className = 'form-status is-error';
                    status.textContent = 'The cropped photo could not be prepared.';
                }
                return;
            }
            var formData = new FormData();
            formData.append('avatar', blob, 'avatar.jpg');
            request('POST', rootUrl('profile.php?action=avatar'), formData, {
                Authorization: 'Bearer ' + getToken()
            }, function (code, responseText) {
                var data = null;
                try {
                    data = JSON.parse(responseText);
                } catch (error) {
                    data = null;
                }
                if (saveButton) {
                    saveButton.disabled = false;
                }
                if (code === 401) {
                    clearLogin();
                    updateNavigation(currentPage);
                    renderPlaylistLogin(document.getElementById('route-content'), 'Your session expired. Please sign in again.');
                    return;
                }
                if (code < 200 || code >= 300 || !data || !data.ok) {
                    var uploadErrors = {
                        avatar_storage_unavailable: 'Avatar storage is unavailable. Please contact the site administrator.',
                        avatar_save_failed: 'The photo could not be written to storage. Please try again later.',
                        image_processing_unavailable: 'Image processing is unavailable on the server. Please contact the site administrator.',
                        avatar_too_large: 'The selected photo is larger than the server limit.',
                        image_dimensions_too_large: 'The image dimensions are too large to process.',
                        invalid_image: 'The selected file is not a valid image.',
                        unsupported_image_format: 'Use a JPEG, PNG or GIF image.'
                    };
                    if (status) {
                        status.className = 'form-status is-error';
                        status.textContent = data && uploadErrors[data.error] ? uploadErrors[data.error] :
                            (code === 0 ? 'Network error while uploading the photo. Check your connection.' :
                                'The photo could not be saved. Please try again.');
                    }
                    return;
                }
                var imageUrl = legacyUrl('img/users/' + encodeURIComponent(getUserName()) + '.jpg?v=' + new Date().getTime());
                try {
                    localStorage.setItem('lradio_avatar_version', String(new Date().getTime()));
                } catch (error) {
                    showToast('Photo saved, but this browser could not refresh the menu avatar cache.');
                }
                var preview = document.getElementById('profile-avatar-preview');
                var initial = document.getElementById('profile-avatar-initial');
                var current = document.querySelector('.profile-avatar-current');
                if (preview) {
                    preview.src = imageUrl;
                } else if (initial) {
                    document.getElementById('profile-avatar-display').innerHTML =
                        '<img id="profile-avatar-preview" class="profile-avatar-image" src="' +
                        escapeHtml(imageUrl) + '" alt="Profile avatar">';
                }
                if (current) {
                    current.innerHTML = '<img class="profile-avatar-image profile-avatar-editor-image" src="' +
                        escapeHtml(imageUrl) + '" alt="Current profile avatar">';
                }
                updateNavigation(currentPage);
                if (status) {
                    status.className = 'form-status is-success';
                    status.textContent = 'Profile photo saved.';
                }
            });
        }, 'image/jpeg', 0.84);
    }

    function saveAccountProfile(form) {
        var status = document.getElementById('account-profile-status');
        var currentPassword = form.elements.current_password.value;
        var newPassword = form.elements.new_password.value;
        var confirmPassword = form.elements.new_password_confirm.value;
        var countryField = form.elements.country;
        var payload = {};
        var username = form.elements.username.value.trim();
        var initialUsername = form.elements.username.defaultValue.trim();
        var email = form.elements.email.value.trim();
        var initialCountry = countryField.getAttribute('data-initial-value') || '';
        if (username !== initialUsername) {
            payload.username = username;
        }
        if (email !== form.elements.email.defaultValue.trim()) {
            payload.email = email;
        }
        if (countryField.value !== initialCountry) {
            payload.country = countryField.value;
        }
        if (newPassword && newPassword !== confirmPassword) {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'The new password and confirmation do not match.';
            }
            return;
        }
        if (newPassword && newPassword.length < 8) {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'The new password must be at least 8 characters.';
            }
            return;
        }
        if (newPassword && !currentPassword) {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'Enter your current password to change your password.';
            }
            return;
        }
        if (newPassword) {
            payload.current_password = currentPassword;
            payload.new_password = newPassword;
        }
        if (!Object.keys(payload).length) {
            if (status) {
                status.className = 'form-status';
                status.textContent = 'There are no account changes to save.';
            }
            return;
        }
        var otherChanges = {};
        for (var payloadKey in payload) {
            if (Object.prototype.hasOwnProperty.call(payload, payloadKey) && payloadKey !== 'username') {
                otherChanges[payloadKey] = payload[payloadKey];
            }
        }
        var isRenamingUsername = Object.prototype.hasOwnProperty.call(payload, 'username');
        if (isRenamingUsername) {
            payload = { username: username };
        }
        var button = form.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Saving account changes…';
        }
        requestJson('POST', rootUrl('profile.php'), JSON.stringify(payload), getToken(), function (code, data) {
            if (button) {
                button.disabled = false;
            }
            if (code === 401) {
                clearLogin();
                updateNavigation(currentPage);
                renderPlaylistLogin(document.getElementById('route-content'), 'Your session expired. Please sign in again.');
                return;
            }
            if (code < 200 || code >= 300 || !data || !data.ok) {
                var errors = {
                    current_password_incorrect: 'The current password is incorrect.',
                    current_password_required: 'Enter your current password to change your password.',
                    invalid_email: 'Enter a valid email address.',
                    email_taken: 'That email address is already associated with another account.',
                    invalid_country: 'Select a valid country.',
                    invalid_username: 'Use 3–30 letters, numbers or underscores for your username.',
                    username_taken: 'That username is already in use.',
                    avatar_rename_failed: 'Your avatar could not be moved. No account data was changed.',
                    account_rename_rollback_failed: 'The rename could not be fully rolled back. Contact support before trying again.',
                    invalid_password: 'The new password must be 8–128 characters and cannot contain | or line breaks.',
                    no_changes: 'There are no account changes to save.',
                    account_storage_unavailable: 'Account data could not be saved. Please try again later.'
                };
                if (status) {
                    status.className = 'form-status is-error';
                    status.textContent = data && errors[data.error] ? errors[data.error] :
                        'Account changes could not be saved. Please try again.';
                }
                return;
            }
            if (isRenamingUsername) {
                try {
                    localStorage.setItem('lradio_user', data.username);
                } catch (error) {
                    clearLogin();
                    updateNavigation(currentPage);
                    if (status) {
                        status.className = 'form-status is-error';
                        status.textContent = 'Your username changed, but this browser could not update the saved session. Please sign in again.';
                    }
                    return;
                }
                form.elements.username.value = data.username;
                form.elements.username.defaultValue = data.username;
                updateNavigation(currentPage);
                if (Object.keys(otherChanges).length) {
                    saveAccountProfile(form);
                    return;
                }
                loadAccountPage();
                return;
            }
            form.elements.current_password.value = '';
            form.elements.new_password.value = '';
            form.elements.new_password_confirm.value = '';
            document.getElementById('current-password-field').hidden = true;
            form.elements.email.defaultValue = form.elements.email.value;
            countryField.setAttribute('data-initial-value', countryField.value);
            if (status) {
                status.className = 'form-status is-success';
                status.textContent = 'Account details saved.';
            }
        });
    }

    function deleteAccount(form) {
        var status = document.getElementById('account-delete-status');
        var button = form.querySelector('button[type="submit"]');
        var currentPassword = form.elements.current_password.value;
        var confirmation = form.elements.confirmation.value.trim();
        if (confirmation !== 'DELETE') {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'Type DELETE exactly to confirm account removal.';
            }
            return;
        }
        if (!currentPassword) {
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = 'Enter your current password to continue.';
            }
            return;
        }
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Deleting your account…';
        }
        requestJson('POST', rootUrl('profile.php?action=delete'), JSON.stringify({
            current_password: currentPassword,
            confirmation: confirmation
        }), getToken(), function (code, data) {
            if (code >= 200 && code < 300 && data && data.deleted) {
                clearLogin();
                try {
                    localStorage.removeItem('lradio_avatar_version');
                } catch (error) { }
                updateNavigation('main');
                loadPage('index.php', 'main', true);
                showToast('Your account has been permanently deleted.');
                return;
            }
            if (button) {
                button.disabled = false;
            }
            if (code === 401) {
                clearLogin();
                updateNavigation(currentPage);
                renderPlaylistLogin(document.getElementById('route-content'), 'Your session expired. Please sign in again.');
                return;
            }
            var message = data && data.error === 'current_password_incorrect' ?
                'The current password is incorrect.' : 'Your account could not be deleted. Please try again.';
            if (status) {
                status.className = 'form-status is-error';
                status.textContent = message;
            }
        });
    }

    function googleSignInMarkup() {
        if (config.googleClientId) {
            return '<div class="auth-divider"><span>or</span></div><div class="google-signin-button" data-google-signin-button></div>';
        }
        return '<div class="auth-divider"><span>or</span></div><button class="google-signin-fallback" type="button" data-action="google-signin-unconfigured"><span class="google-signin-g" aria-hidden="true">G</span><span>Continue with Google</span></button>';
    }

    function showGoogleSignInStatus(message, isError) {
        var status = document.getElementById('login-status') ||
            document.getElementById('registration-status');
        if (status) {
            status.className = 'form-status' + (isError ? ' is-error' : '');
            status.textContent = message;
        }
    }

    function completeGoogleSignIn(response) {
        if (!response || !response.credential) {
            showGoogleSignInStatus('Google could not verify your account. Please try again.', true);
            return;
        }
        showGoogleSignInStatus('Signing in with Google…', false);
        requestJson('POST', rootUrl('google_auth.php'), JSON.stringify({
            credential: response.credential,
            nonce: googleNonce
        }), '', function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.token || !data.username) {
                var message = 'Google sign-in is temporarily unavailable. Please try again.';
                if (status === 401) {
                    message = 'Google could not verify your account. Please try again.';
                } else if (data && data.error === 'account_email_conflict') {
                    message = 'This email is linked to more than one LUGA RADIO account. Please sign in with your username and password.';
                } else if (data && data.error === 'account_storage_unavailable') {
                    message = 'Account storage is temporarily unavailable. Please try again later.';
                } else if (data && data.error === 'google_sign_in_not_configured') {
                    message = 'Google sign-in is not configured yet.';
                } else if (data && data.error === 'google_verification_unavailable') {
                    message = 'Could not contact Google to verify your sign-in. Please try again later.';
                } else if (data && data.error === 'secure_random_unavailable') {
                    message = 'Secure sign-in is unavailable on the server. Please contact support.';
                } else if (data && data.error === 'invalid_request') {
                    message = 'Google sign-in expired or could not be verified. Please try again.';
                } else if (status >= 500) {
                    message = 'The server could not complete Google sign-in (error ' + status + '). Please try again later.';
                }
                showGoogleSignInStatus(message, true);
                return;
            }
            if (!saveLogin(data, data.username)) {
                showGoogleSignInStatus('This browser could not store your sign-in. Enable local storage and try again.', true);
                return;
            }
            loadPage('index.php?page=playlists', 'playlists', true);
            showToast('Welcome, ' + data.username + '.');
        });
    }

    function initializeGoogleSignIn() {
        if (!config.googleClientId) {
            return;
        }
        var targets = document.querySelectorAll('[data-google-signin-button]');
        if (!targets.length) {
            return;
        }
        if (!window.google || !window.google.accounts || !window.google.accounts.id) {
            if (!googleScriptLoading) {
                googleScriptLoading = true;
                var script = document.createElement('script');
                script.src = 'https://accounts.google.com/gsi/client';
                script.async = true;
                script.defer = true;
                script.onload = function () {
                    googleScriptLoading = false;
                    initializeGoogleSignIn();
                };
                script.onerror = function () {
                    googleScriptLoading = false;
                    showGoogleSignInStatus('Google sign-in could not be loaded. Please try again later.', true);
                };
                document.head.appendChild(script);
            }
            return;
        }
        if (!googleInitialized) {
            if (!window.crypto || !window.crypto.getRandomValues) {
                showGoogleSignInStatus('Secure Google sign-in is unavailable in this browser.', true);
                return;
            }
            var nonceBytes = new Uint8Array(32);
            window.crypto.getRandomValues(nonceBytes);
            for (var nonceIndex = 0; nonceIndex < nonceBytes.length; nonceIndex++) {
                googleNonce += ('0' + nonceBytes[nonceIndex].toString(16)).slice(-2);
            }
            window.google.accounts.id.initialize({
                client_id: config.googleClientId,
                callback: completeGoogleSignIn,
                nonce: googleNonce
            });
            googleInitialized = true;
        }
        for (var i = 0; i < targets.length; i++) {
            if (!targets[i].hasChildNodes()) {
                window.google.accounts.id.renderButton(targets[i], {
                    type: 'standard',
                    theme: 'outline',
                    size: 'large',
                    text: 'continue_with',
                    shape: 'rectangular',
                    width: 280
                });
            }
        }
    }

    function togglePasswordRecovery(button) {
        var form = document.getElementById('password-recovery-form');
        if (!form) {
            return;
        }
        var open = form.hidden;
        form.hidden = !open;
        if (button) {
            button.textContent = open ? 'Hide password recovery' : 'Forgot your password?';
        }
        if (open) {
            var input = form.querySelector('input[name="query"]');
            if (input) {
                input.focus();
                var typed = document.querySelector('#playlist-login-form input[name="username"]');
                if (typed && typed.value.trim() !== '') {
                    input.value = typed.value.trim();
                }
            }
        }
    }

    function submitPasswordRecovery(form) {
        var status = document.getElementById('password-recovery-status');
        var button = form.querySelector('button[type="submit"]');
        var input = form.querySelector('input[name="query"]');
        var query = input ? input.value.trim() : '';
        if (!query) {
            if (status) {
                status.textContent = 'Enter your username or e-mail.';
            }
            return;
        }
        if (button) {
            button.disabled = true;
        }
        if (status) {
            status.textContent = 'Sending…';
        }
        // The recovery endpoint reads classic POST fields, hence the form encoding.
        requestJson('POST', rootUrl('get_password_secure.php'),
            'key=' + encodeURIComponent('QaZwSxEdC1209') + '&query=' + encodeURIComponent(query) + '&debug=1',
            null,
            function (code, data) {
                if (button) {
                    button.disabled = false;
                }
                if (!status) {
                    return;
                }
                if (code !== 200 || !data) {
                    status.textContent = 'The reminder could not be sent. Please try again later.';
                    return;
                }
                if (data.mail_sent) {
                    status.textContent = 'Sent. Check the inbox of the account address.';
                    return;
                }
                if (data.error === 'gmail_oauth_missing' || data.error === 'gmail_oauth_incomplete') {
                    status.textContent = 'E-mail delivery is not configured on the server.';
                    return;
                }
                if (data.error === 'token_failed' || data.error === 'send_failed' ||
                        data.error === 'smtp_credentials' || data.error === 'smtp_unavailable') {
                    status.textContent = 'The e-mail could not be delivered right now.';
                    return;
                }
                if (data.error === 'base_not_found' || data.error === 'base_read_error') {
                    status.textContent = 'The account database is unavailable on the server.';
                    return;
                }
                if (data.error) {
                    status.textContent = 'Reminder failed: ' + data.error + '.';
                    return;
                }
                var seen = data.debug ? ' (checked ' + (data.debug.checked || 0) + ' of ' + (data.debug.lines || 0) +
                    ' records, ' + (data.debug.file || '') + ')' : '';
                status.textContent = 'No account matches that name or address.' + seen;
            },
            { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' });
    }

    function renderPlaylistLogin(target, message) {
        target.innerHTML = '<section class="content-card auth-card"><div class="auth-art"><span>♫</span><p>YOUR MUSIC.<br>YOUR LUGA.</p></div><div class="auth-form"><p class="eyebrow">LUGA RADIO ACCOUNT</p><h2>Sign in to your playlists</h2><p>Use your existing LUGA RADIO account to save mixes and manage playlists.</p>' +
            (message ? '<div class="notice notice-error">' + escapeHtml(message) + '</div>' : '') +
            '<form id="playlist-login-form"><label>Username<input name="username" autocomplete="username" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><button class="primary-button" type="submit">Sign in <span>→</span></button><button class="auth-secondary-button" type="button" data-action="show-register-form">Register</button>' +
            googleSignInMarkup() + '<p class="form-status" id="login-status" role="status" aria-live="polite"></p></form>' +
            '<button class="muted-link auth-link-button" type="button" data-action="password-recovery">Forgot your password?</button>' +
            '<form id="password-recovery-form" class="password-recovery-form" hidden>' +
            '<label>Username or e-mail<input name="query" autocomplete="username" maxlength="254" required></label>' +
            '<button class="primary-button" type="submit">E-mail me the password <span>→</span></button>' +
            '<p class="form-status" id="password-recovery-status" role="status" aria-live="polite"></p></form></div></section>';
        initializeGoogleSignIn();
    }

    function renderRegistrationForm(target, message) {
        target.innerHTML = '<section class="content-card auth-card"><div class="auth-art"><span>♫</span><p>JOIN THE<br>LUGA COMMUNITY</p></div><div class="auth-form"><p class="eyebrow">LUGA RADIO ACCOUNT</p><h2>Create your account</h2><p>Register to save mixes and join the LUGA RADIO community.</p>' +
            (message ? '<div class="notice notice-error">' + escapeHtml(message) + '</div>' : '') +
            '<form id="registration-form"><label>Username<input name="username" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9_]+" required></label><label>Email<input name="email" type="email" autocomplete="email" maxlength="254" required></label><label>Password<input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="128" required><small>At least 8 characters.</small></label><label>Confirm password<input name="password_confirm" type="password" autocomplete="new-password" minlength="8" maxlength="128" required></label><button class="primary-button" type="submit">Register <span>→</span></button><button class="auth-secondary-button" type="button" data-action="show-sign-in-form">Back to Sign In</button>' +
            googleSignInMarkup() + '<p class="form-status" id="registration-status" role="status" aria-live="polite"></p></form></div></section>';
        initializeGoogleSignIn();
    }

    function renderPlaylistHeadingActions(playlists, selectedId) {
        var headingActions = document.getElementById('playlist-heading-actions');
        if (!headingActions) {
            return;
        }
        var options = '';
        var hasSelection = false;
        for (var i = 0; i < playlists.length; i++) {
            var list = playlists[i];
            var selected = list.id === selectedId;
            hasSelection = hasSelection || selected;
            options += '<option value="' + escapeHtml(list.id) + '"' + (selected ? ' selected' : '') + '>' + escapeHtml(list.name) + '</option>';
        }
        if (options && !hasSelection) {
            options = '<option value="" disabled selected>Choose playlist</option>' + options;
        }
        var controls = currentPage === 'playlist' ? 'route-content' : 'playlist-detail';
        headingActions.innerHTML = (options ? '<select id="playlist-select" aria-label="Choose playlist" aria-controls="' + controls + '">' + options + '</select>' : '') +
            '<button class="primary-button" type="button" data-action="show-create-playlist" aria-haspopup="dialog">+ New playlist</button>' +
            '<dialog id="create-playlist-dialog" class="playlist-dialog" aria-labelledby="create-playlist-title">' +
            '<form id="create-playlist-form" class="playlist-dialog-form"><h2 id="create-playlist-title">New playlist</h2>' +
            '<label>Playlist name<input name="name" maxlength="80" required autofocus></label>' +
            '<p class="form-status" role="status"></p><div class="playlist-dialog-actions">' +
            '<button class="auth-secondary-button" type="button" data-action="close-create-playlist">Cancel</button>' +
            '<button class="primary-button" type="submit">Create playlist</button></div></form></dialog>';
    }

    function renderPlaylistManager(target, playlists, defaultId, preferredId) {
        if (!playlists) {
            target.innerHTML = '<div class="content-card"><div class="loading-state"><span class="loading-spinner"></span><span>Loading your playlists…</span></div></div>';
            return;
        }
        var selected = playlists.find(function (list) { return list.id === preferredId; }) ||
            playlists.find(function (list) { return list.id === defaultId; }) ||
            playlists.find(function (list) { return list.is_default; }) || playlists[0];
        renderPlaylistHeadingActions(playlists, selected ? selected.id : '');
        target.innerHTML = '<div id="playlist-detail">' +
            (!playlists.length ? '<div class="content-card empty-state"><p>No playlists yet. Create one to start saving mixes.</p></div>' : '') +
            '</div>' + playlistMoveDialogMarkup();
        if (selected) {
            loadPlaylistDetail(selected.id, selected.name);
        }
    }

    function loadPlaylistDetail(id, name) {
        var detail = document.getElementById('playlist-detail');
        if (!detail) {
            return;
        }
        var thisRequest = ++playlistDetailRequest;
        var token = getToken();
        var selector = document.getElementById('playlist-select');
        if (selector) {
            selector.value = id;
        }
        detail.setAttribute('data-playlist-id', id);
        detail.setAttribute('data-playlist-name', name);
        playlistView = { id: id, name: name, tracks: [] };
        detail.innerHTML = '<div class="content-card"><div class="loading-state"><span class="loading-spinner"></span><span>Opening ' + escapeHtml(name) + '…</span></div></div>';
        requestJson('GET', apiRoute('playlists/get', 'id=' + encodeURIComponent(id)), null, token, function (status, data) {
            if (currentPage !== 'playlists' || document.getElementById('playlist-detail') !== detail ||
                    thisRequest !== playlistDetailRequest || getToken() !== token) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.tracks) {
                detail.innerHTML = '<div class="notice notice-error">Could not open this playlist.</div>';
                return;
            }
            name = data.playlist && !data.playlist.is_default && data.playlist.name ? data.playlist.name : name;
            detail.setAttribute('data-playlist-name', name);
            var tracks = data.tracks;
            var title = escapeHtml(name);
            var isMixShows = isMixShowsPlaylist(data.playlist);
            if (data.playlist && !isMixShows) {
                var renameAction = data.playlist.is_default ? 'rename-default-playlist' : 'rename-playlist';
                title = '<button class="playlist-name-button" type="button" data-action="' + renameAction + '" aria-haspopup="dialog" title="Rename playlist">' + title + '</button>';
            }
            var html = '<section class="content-card playlist-detail"><div class="section-heading"><div><p class="eyebrow">YOUR COLLECTION</p><h2>' + title + '</h2></div>';
            if (data.playlist && !data.playlist.is_default) {
                html += '<button class="text-action danger-action" type="button" data-action="delete-playlist" data-playlist="' + escapeHtml(id) + '">Delete playlist</button>';
            }
            html += '</div>';
            playlistView = { id: id, name: name, tracks: tracks, isMixShows: isMixShows };
            if (playlistPlayer.id === id) {
                playlistPlayer.name = name;
                playlistPlayer.isMixShows = playlistView.isMixShows;
                replacePlaylistPlayerTracks(tracks.slice());
            }
            if (!tracks.length) {
                html += '<div class="empty-state"><span class="empty-state-line"></span><p>This playlist is ready for its first mix. Search below to add one.</p></div>';
            } else {
                var isActive = playlistPlayer.active && playlistPlayer.id === id;
                html += '<div class="playlist-play-bar"><button class="primary-button" type="button" data-action="' + (isActive ? 'playlist-open-player' : 'playlist-play-all') + '">' + (isActive ? '♫ Open player' : '▶ Play playlist') + '</button><span class="muted-link">' + tracks.length + ' track' + (tracks.length === 1 ? '' : 's') + ' · hold a track for 1 second to reorder</span></div>';
                html += '<div class="track-list playlist-tracks" data-playlist="' + escapeHtml(id) + '">' + renderPlaylistRows(tracks, id, 'detail') + '</div>';
            }
            html += playlistSearchMarkup(id, isMixShows) + '</section>';
            detail.innerHTML = html;
            loadPlaylistArtwork(detail);
        });
    }

    var playlistListRequest = 0;
    var playlistDetailRequest = 0;
    var playlistPlayerTrackRequest = 0;
    var playlistView = { id: '', name: '', tracks: [] };
    var playlistPlayer = { id: '', name: '', tracks: [], isMixShows: false, index: -1, shuffle: false, played: [], history: [], audioSrc: '', active: false, errors: 0 };
    try {
        playlistPlayer.shuffle = localStorage.getItem('lradio_playlist_shuffle') === '1';
    } catch (storageError) {
        playlistPlayer.shuffle = false;
    }

    function isMixShowsPlaylist(playlist) {
        return !!(playlist && !playlist.is_default && typeof playlist.name === 'string' &&
            playlist.name.trim().toLowerCase() === 'mixshows');
    }

    function isPlaylistMusicTrack(track) {
        return /^(trance|house|chill|re)$/i.test(track.style || '');
    }

    function playlistTrackUrl(track) {
        var path = isPlaylistMusicTrack(track) ?
            'mp3_lradio/main/base/' + encodeURIComponent(track.style) + '/' + encodeURIComponent(track.name || '') :
            'mp3_lradio/main/podcast/' + encodeURIComponent(track.name || '');
        return 'https://lradio.in/' + path;
    }

    function playlistWaveUrl(track) {
        if (!isPlaylistMusicTrack(track)) {
            return getPodcastWaveformUrl(track.name || '');
        }
        return 'https://lradio.in/mp3_lradio/main/base/' + encodeURIComponent(track.style) + '/Waves/' + encodeURIComponent((track.name || '').replace(/\.mp3$/i, '')) + '.png';
    }

    function formatWaveTime(seconds) {
        seconds = Math.max(0, Math.floor(seconds || 0));
        var m = Math.floor(seconds / 60);
        var s = seconds % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    function updatePlaylistWave() {
        var wave = document.getElementById('playlist-wave');
        var audio = document.getElementById('radio-audio');
        if (!wave || !audio) {
            return;
        }
        var matchesTrack = playlistPlayer.audioSrc && playlistPlayer.audioSrc === audio.src;
        var duration = matchesTrack && isFinite(audio.duration) ? audio.duration : 0;
        var currentTime = matchesTrack ? audio.currentTime : 0;
        var ratio = duration > 0 ? Math.min(1, currentTime / duration) : 0;
        if (!playlistWaveDragging) {
            wave.querySelector('.playlist-wave-progress').style.width = (ratio * 100) + '%';
        }
        document.getElementById('playlist-wave-current').textContent = formatWaveTime(currentTime);
        document.getElementById('playlist-wave-total').textContent = duration > 0 ? formatWaveTime(duration) : '--:--';
    }

    function seekPlaylistWave(event) {
        var wave = document.getElementById('playlist-wave');
        var audio = document.getElementById('radio-audio');
        if (!wave || !audio || !playlistPlayer.audioSrc || playlistPlayer.audioSrc !== audio.src ||
                !isFinite(audio.duration) || audio.duration <= 0) {
            return;
        }
        var rect = wave.getBoundingClientRect();
        var ratio = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        wave.querySelector('.playlist-wave-progress').style.width = (ratio * 100) + '%';
        audio.currentTime = ratio * audio.duration;
    }

    var playlistWaveDragging = false;

    document.addEventListener('pointerdown', function (event) {
        var wave = event.target && event.target.closest ? event.target.closest('#playlist-wave') : null;
        if (!wave) {
            return;
        }
        playlistWaveDragging = true;
        seekPlaylistWave(event);
        event.preventDefault();
    });
    document.addEventListener('pointermove', function (event) {
        if (playlistWaveDragging) {
            seekPlaylistWave(event);
        }
    });
    document.addEventListener('pointerup', function () {
        playlistWaveDragging = false;
    });

    function trackStyleBadge(style) {
        style = style || 'Mix';
        return '<span class="style-badge style-' + escapeHtml(String(style).toLowerCase().replace(/[^a-z0-9]/g, '')) + '">' + escapeHtml(style) + '</span>';
    }

    function findPlaylistIndex(tracks, externalId) {
        for (var i = 0; i < tracks.length; i++) {
            if (tracks[i].external_id === externalId) {
                return i;
            }
        }
        return -1;
    }

    function trackActionsToggleMarkup(menuId, label) {
        return '<button class="icon-action track-actions-toggle" type="button" data-action="track-actions-menu" aria-expanded="false" aria-controls="' +
            menuId + '" aria-label="Track actions for ' + escapeHtml(label) + '">⋯</button>';
    }

    function playlistMoveIconMarkup() {
        return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h13M3 10h10M3 15h6m4 3h8m-4-4 4 4-4 4"/></svg>';
    }

    function playlistExtraActionsMarkup(track, label, isMixShows) {
        if (!track.name) {
            return '';
        }
        var music = isPlaylistMusicTrack(track);
        return (!isMixShows && track.external_id ? '<button class="icon-action" type="button" data-action="playlist-move-row" data-external="' +
                escapeHtml(track.external_id) + '" aria-haspopup="dialog" title="Move to another playlist" aria-label="Move to another playlist">' +
                playlistMoveIconMarkup() + '</button>' : '') +
            shareButtonMarkup(music ? trackPath(track.name) : episodePath(label), label, 'icon-action');
    }

    function renderPlaylistRows(tracks, id, mode) {
        var html = '';
        var isMixShows = mode === 'player' ? playlistPlayer.isMixShows : playlistView.isMixShows;
        for (var i = 0; i < tracks.length; i++) {
            var track = tracks[i];
            var label = (track.name || 'Saved track').replace(/\.mp3$/i, '');
            var menuId = 'playlist-actions-' + mode + '-' + i;
            var isCurrent = mode === 'player' && playlistPlayer.id === id && i === playlistPlayer.index;
            html += '<article class="track-row playlist-track-row' + (isCurrent ? ' is-current' : '') + '" data-external="' + escapeHtml(track.external_id) + '">' +
                '<span class="drag-handle" aria-hidden="true">⋮⋮</span>' +
                '<div class="track-index">' + ('0' + (i + 1)).slice(-2) + '</div>' +
                '<div class="track-artwork-thumb"><img data-playlist-artwork="' + escapeHtml(track.name || '') + '" src="' + escapeHtml(rootUrl('assets/img/lugaradio_white.jpg')) + '" alt="" loading="lazy" draggable="false"></div>' +
                '<div class="track-meta"><strong><button class="playlist-track-title" type="button">' + escapeHtml(label) + '</button></strong>' + trackStyleBadge(track.style) + '</div>' +
                '<div class="track-row-actions track-list-actions">' + trackActionsToggleMarkup(menuId, label) +
                '<div class="track-action-list" id="' + menuId + '" role="group" aria-label="Track actions">' +
                '<button class="icon-action" type="button" data-action="playlist-play" data-external="' + escapeHtml(track.external_id) + '" title="Play" aria-label="Play ' + escapeHtml(label) + '">▶</button>' +
                playlistExtraActionsMarkup(track, label, isMixShows) +
                '<button class="icon-action" type="button" data-action="remove-playlist-track" data-playlist="' + escapeHtml(id) + '" data-external="' + escapeHtml(track.external_id) + '" title="Remove from playlist" aria-label="Remove from playlist">×</button>' +
                '</div></div></article>';
        }
        return html;
    }

    function loadPlaylistArtwork(container) {
        var images = container.querySelectorAll('[data-playlist-artwork]');
        for (var i = 0; i < images.length; i++) {
            (function (image) {
                var name = image.getAttribute('data-playlist-artwork');
                if (!name) {
                    return;
                }
                resolveTrackArtwork(parseTrackName(name), function (source) {
                    if (document.documentElement.contains(image)) {
                        setArtworkSource(image, source);
                    }
                });
            }(images[i]));
        }
    }

    function playlistPlayerUrl(id) {
        return 'index.php?page=playlist&id=' + encodeURIComponent(id);
    }

    function playlistSearchMarkup(id, isMixShows) {
        var label = isMixShows ? 'Find a mixshow to add' : 'Find a mix to add';
        return '<div class="playlist-search" data-playlist-id="' + escapeHtml(id) + '"' +
            (isMixShows ? ' data-catalog="mixes"' : '') + '>' +
            '<label class="search-field"><span aria-hidden="true">⌕</span><input type="search" id="catalog-search" aria-label="' + label + '" placeholder="' + label + '"></label>' +
            '<div id="catalog-results"></div></div>';
    }

    function startPlaylistPlayer(externalId, preview) {
        var tracks = playlistView.tracks;
        if (!tracks.length) {
            showToast('This playlist has no tracks yet.');
            return;
        }
        var samePlaylist = playlistPlayer.id === playlistView.id;
        var onPlayerPage = currentPage === 'playlist' && samePlaylist;
        var previousTrack = samePlaylist ? playlistPlayer.tracks[playlistPlayer.index] : null;
        if (!samePlaylist || !playlistPlayer.active) {
            playlistPlayer.played = [];
            playlistPlayer.history = [];
        }
        playlistPlayer.id = playlistView.id;
        playlistPlayer.name = playlistView.name;
        playlistPlayer.isMixShows = playlistView.isMixShows;
        playlistPlayer.tracks = tracks.slice();
        var start = Math.max(0, externalId ? findPlaylistIndex(tracks, externalId) : (playlistPlayer.shuffle ? pickRandomPlaylistIndex(-1) : 0));
        var audio = document.getElementById('radio-audio');
        var playing = audio && !audio.paused && !audio.ended;
        var sameSource = previousTrack && previousTrack.external_id === tracks[start].external_id &&
            audio && playlistPlayer.audioSrc && playlistPlayer.audioSrc === audio.src;
        if (!preview || (playing && !sameSource)) {
            playPlaylistIndex(start);
        } else {
            playlistPlayer.index = start;
            if (!sameSource) {
                playlistPlayer.active = false;
                playlistPlayer.audioSrc = '';
            }
            updatePlaylistPlayerView();
        }
        if (!onPlayerPage) {
            loadPage(playlistPlayerUrl(playlistPlayer.id), 'playlist', true);
        } else if (preview) {
            window.scrollTo(0, 0);
        }
    }

    function loadPlaylistPlayerPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        var token = getToken();
        if (!token) {
            renderPlaylistLogin(target, '');
            return;
        }
        var id = new URLSearchParams(window.location.search).get('id') || playlistPlayer.id;
        var headingActions = document.getElementById('playlist-heading-actions');
        if (headingActions) {
            readPlaylistCollection(token, function (status, data) {
                if (currentPage !== 'playlist' || getToken() !== token ||
                        document.getElementById('playlist-heading-actions') !== headingActions) {
                    return;
                }
                var selectedId = new URLSearchParams(window.location.search).get('id') || playlistPlayer.id;
                renderPlaylistHeadingActions(data ? data.playlists : [], selectedId);
            });
        }
        if (!id) {
            target.innerHTML = '<div class="content-card empty-state"><p>Open a playlist and press Play to start listening.</p><a class="primary-link" data-page="playlists" href="index.php?page=playlists">My playlists →</a></div>';
            return;
        }
        if (playlistPlayer.id === id && playlistPlayer.tracks.length) {
            playlistView = { id: id, name: playlistPlayer.name, tracks: playlistPlayer.tracks, isMixShows: playlistPlayer.isMixShows };
            renderPlaylistPlayer();
            return;
        }
        target.innerHTML = '<div class="loading-state"><span class="loading-spinner"></span><span>Opening playlist…</span></div>';
        requestJson('GET', apiRoute('playlists/get', 'id=' + encodeURIComponent(id)), null, token, function (status, data) {
            if (currentPage !== 'playlist') {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.tracks) {
                target.innerHTML = '<div class="notice notice-error">Could not open this playlist.</div><a class="primary-link" data-page="playlists" href="index.php?page=playlists">← My playlists</a>';
                return;
            }
            var name = data.playlist && data.playlist.name ? data.playlist.name : 'Playlist';
            function openPlayer(displayName) {
                if (currentPage !== 'playlist' || document.getElementById('route-content') !== target || getToken() !== token) {
                    return;
                }
                playlistPlayer.id = id;
                playlistPlayer.name = displayName || name;
                playlistPlayer.isMixShows = isMixShowsPlaylist(data.playlist);
                playlistPlayer.tracks = data.tracks.slice();
                playlistPlayer.index = data.tracks.length ? 0 : -1;
                playlistPlayer.played = [];
                playlistPlayer.history = [];
                playlistPlayer.audioSrc = '';
                playlistPlayer.active = false;
                playlistView = { id: id, name: playlistPlayer.name, tracks: playlistPlayer.tracks, isMixShows: playlistPlayer.isMixShows };
                renderPlaylistPlayer();
            }
            if (data.playlist && data.playlist.is_default) {
                readDefaultPlaylistName(token, openPlayer);
            } else {
                openPlayer('');
            }
        });
    }

    function renderPlaylistPlayer() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        if (!playlistPlayer.tracks.length) {
            target.innerHTML = '<section class="content-card playlist-player"><div class="empty-state"><p>This playlist has no tracks yet. Search below to add one.</p></div>' +
                playlistSearchMarkup(playlistPlayer.id, playlistPlayer.isMixShows) + '</section>';
            return;
        }
        target.innerHTML = '<section class="content-card playlist-player">' +
            '<div class="section-heading"><div><p class="eyebrow">PLAYLIST</p><h2>' + escapeHtml(playlistPlayer.name) + '</h2></div></div>' +
            '<div class="playlist-now"><img class="playlist-now-cover" id="playlist-now-cover" src="' + escapeHtml(rootUrl('assets/img/lugaradio_white.jpg')) + '" alt="">' +
            '<div class="playlist-now-info"><p class="eyebrow">NOW PLAYING</p><h3 id="playlist-now-title">—</h3><p id="playlist-now-style"></p>' +
            '<div class="playlist-controls"><button class="icon-action" type="button" data-action="playlist-prev" aria-label="Previous track">⏮</button>' +
            '<button class="icon-action playlist-toggle-play" type="button" data-action="playlist-toggle" id="playlist-toggle-play" aria-label="Play or pause">Ⅱ</button>' +
            '<button class="icon-action" type="button" data-action="playlist-next" aria-label="Next track">⏭</button>' +
            '<button class="icon-action playlist-shuffle" type="button" data-action="playlist-shuffle" id="playlist-shuffle" aria-pressed="false"></button>' +
            '<a class="icon-action playlist-download" id="playlist-download" href="#" download target="_blank" rel="noopener" title="Download track" aria-label="Download track"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg></a>' +
            (playlistPlayer.isMixShows ? '' : '<button class="icon-action" id="playlist-move-track" type="button" data-action="playlist-move-track" aria-haspopup="dialog" aria-label="Move track to another playlist" title="Move track to another playlist">' + playlistMoveIconMarkup() + '</button>') +
            '</div></div></div>' +
            '<div class="playlist-wave" id="playlist-wave" role="slider" aria-label="Seek in track"><img class="playlist-wave-image" id="playlist-wave-image" alt="" draggable="false"><div class="playlist-wave-progress"></div></div>' +
            '<div class="playlist-wave-times"><span id="playlist-wave-current">0:00</span><span id="playlist-wave-total">--:--</span></div>' +
            '<div class="track-list playlist-tracks" data-playlist="' + escapeHtml(playlistPlayer.id) + '">' + renderPlaylistRows(playlistPlayer.tracks, playlistPlayer.id, 'player') + '</div>' +
            playlistSearchMarkup(playlistPlayer.id, playlistPlayer.isMixShows) + '</section>' + playlistMoveDialogMarkup();
        loadPlaylistArtwork(target);
        updatePlaylistPlayerView();
    }

    function playlistMoveDialogMarkup() {
        return '<dialog id="playlist-move-dialog" class="playlist-dialog" aria-labelledby="playlist-move-title"><form id="playlist-move-form" class="playlist-dialog-form">' +
            '<h2 id="playlist-move-title">Move track</h2><p id="playlist-move-track-name"></p>' +
            '<fieldset class="playlist-move-destinations" name="destinations"><legend>Choose a destination playlist</legend><div class="playlist-move-options"></div></fieldset>' +
            '<p class="form-status" role="status"></p>' +
            '<button class="auth-secondary-button playlist-move-cancel" type="button" data-action="close-playlist-move">Cancel</button></form></dialog>';
    }

    function replacePlaylistPlayerTracks(tracks) {
        var previousIndex = playlistPlayer.index;
        var current = playlistPlayer.tracks[previousIndex];
        playlistPlayer.tracks = tracks;
        var currentIndex = current ? findPlaylistIndex(tracks, current.external_id) : -1;
        if (currentIndex >= 0) {
            playlistPlayer.index = currentIndex;
            return;
        }
        playlistPlayer.index = tracks.length ? (previousIndex >= 0 && previousIndex < tracks.length ? previousIndex : 0) : -1;
        if (!current) {
            return;
        }
        var audio = document.getElementById('radio-audio');
        var wasPlaying = audio && playlistPlayer.audioSrc && audio.src === playlistPlayer.audioSrc && !audio.paused && !audio.ended;
        playlistPlayer.active = false;
        playlistPlayer.audioSrc = '';
        if (wasPlaying) {
            var next = tracks[playlistPlayer.index];
            if (next && next.name) {
                playPlaylistIndex(playlistPlayer.index);
            } else {
                audio.pause();
            }
        }
    }

    function refreshPlaylistPlayerTracks(id, token) {
        if (playlistPlayer.id !== id || getToken() !== token) {
            return;
        }
        var refresh = ++playlistPlayerTrackRequest;
        requestJson('GET', apiRoute('playlists/get', 'id=' + encodeURIComponent(id) + '&_=' + Date.now()), null, token, function (status, data) {
            if (refresh !== playlistPlayerTrackRequest || playlistPlayer.id !== id || getToken() !== token) {
                return;
            }
            if (status !== 200 || !data || !Array.isArray(data.tracks)) {
                showToast('Could not refresh the playlist.');
                return;
            }
            replacePlaylistPlayerTracks(data.tracks);
            if (playlistView.id === id) {
                playlistView.tracks = data.tracks;
            }
            if (currentPage !== 'playlist') {
                return;
            }
            var list = document.querySelector('.playlist-player .playlist-tracks');
            if (!list || !data.tracks.length) {
                renderPlaylistPlayer();
                return;
            }
            list.innerHTML = renderPlaylistRows(data.tracks, id, 'player');
            loadPlaylistArtwork(list);
            updatePlaylistPlayerView();
        });
    }

    var playlistMoveOpening = 0;

    function openPlaylistMoveDialog(source, track) {
        var dialog = document.getElementById('playlist-move-dialog');
        var form = document.getElementById('playlist-move-form');
        var token = getToken();
        if (source.isMixShows || !dialog || dialog.open || !track || !track.name || !track.external_id || !token || form.dataset.saving === '1') {
            return;
        }
        var opening = ++playlistMoveOpening;
        var sourceId = source.id;
        var destinationsField = form.elements.destinations;
        var options = destinationsField.querySelector('.playlist-move-options');
        var message = form.querySelector('.form-status');
        form.dataset.sourceId = sourceId;
        form.dataset.trackId = track.external_id;
        document.getElementById('playlist-move-track-name').textContent = track.name.replace(/\.mp3$/i, '');
        options.replaceChildren();
        destinationsField.hidden = destinationsField.disabled = true;
        message.textContent = 'Loading playlists…';
        dialog.showModal();
        function isCurrent() {
            return dialog.open && dialog.isConnected && getToken() === token && opening === playlistMoveOpening;
        }
        requestJson('GET', apiRoute('playlists'), null, token, function (status, data) {
            if (!isCurrent()) {
                return;
            }
            if (status !== 200 || !data || !Array.isArray(data.playlists)) {
                message.textContent = 'Could not load playlists. Close this window and try again.';
                return;
            }
            var destinations = data.playlists.filter(function (list) {
                return list.id !== sourceId && !isMixShowsPlaylist(list);
            });
            if (!destinations.length) {
                message.textContent = 'Moving tracks is unavailable. Create at least one more playlist for tracks in My Playlists.';
                return;
            }
            function showDestinations(defaultName) {
                if (!isCurrent()) {
                    return;
                }
                for (var i = 0; i < destinations.length; i++) {
                    var list = destinations[i];
                    var button = document.createElement('button');
                    button.className = 'playlist-move-option';
                    button.type = 'submit';
                    button.name = 'destination';
                    button.value = list.id;
                    button.textContent = list.is_default && defaultName ? defaultName : list.name;
                    options.appendChild(button);
                }
                destinationsField.hidden = destinationsField.disabled = false;
                options.firstElementChild.focus();
                message.textContent = '';
            }
            if (destinations.some(function (list) { return list.is_default; })) {
                readDefaultPlaylistName(token, showDestinations);
            } else {
                showDestinations('');
            }
        });
    }

    function movePlaylistTrack(form, option) {
        var destinationsField = form.elements.destinations;
        var sourceId = form.dataset.sourceId;
        var trackId = form.dataset.trackId;
        var token = getToken();
        var message = form.querySelector('.form-status');
        if (!option || option.name !== 'destination' || !option.value || option.value === sourceId ||
                !trackId || !token || destinationsField.disabled) {
            return;
        }
        var destinationId = option.value;
        var destinationName = option.textContent;
        form.dataset.saving = '1';
        destinationsField.disabled = true;
        message.textContent = 'Moving track…';

        function complete(error, tracks) {
            form.dataset.saving = '0';
            destinationsField.disabled = false;
            if (getToken() !== token) {
                return;
            }
            if (error) {
                message.textContent = error;
                if (!form.isConnected || !form.parentNode.open) {
                    showToast(error);
                } else {
                    option.focus();
                }
                return;
            }
            if (form.isConnected) {
                form.parentNode.close();
            }
            finishPlaylistMove(sourceId, trackId, destinationId, destinationName, tracks);
            showToast('Track moved to ' + destinationName + '.');
        }

        requestJson('POST', apiRoute('playlists/add_track', 'id=' + encodeURIComponent(destinationId)),
            JSON.stringify({ external_id: trackId }), token, function (status, data) {
                if (!data || !((status >= 200 && status < 300 && data.ok) ||
                        (status === 409 && data.error === 'already_in_playlist'))) {
                    complete('Could not save the track to the destination playlist.');
                    return;
                }
                requestJson('GET', apiRoute('playlists/get', 'id=' + encodeURIComponent(destinationId) + '&_=' + Date.now()),
                    null, token, function (tracksStatus, destination) {
                        if (tracksStatus !== 200 || !destination || !Array.isArray(destination.tracks) ||
                                findPlaylistIndex(destination.tracks, trackId) < 0) {
                            complete('Could not verify the track in the destination playlist.');
                            return;
                        }
                        var sourceQuery = 'id=' + encodeURIComponent(sourceId);
                        requestJson('DELETE', apiRoute('playlists/remove_track', sourceQuery + '&external_id=' + encodeURIComponent(trackId)),
                            null, token, function () {
                                requestJson('GET', apiRoute('playlists/get', sourceQuery + '&_=' + Date.now()),
                                    null, token, function (sourceStatus, source) {
                                        var gone = sourceStatus === 200 && source && Array.isArray(source.tracks) &&
                                            findPlaylistIndex(source.tracks, trackId) < 0;
                                        complete(gone ? '' : 'Saved to the destination. Try again to remove it from this playlist.', destination.tracks);
                                    });
                            });
                    });
            });
    }

    function finishPlaylistMove(sourceId, trackId, destinationId, destinationName, destinationTracks) {
        function isOtherTrack(track) { return track.external_id !== trackId; }
        if (playlistView.id === sourceId) {
            playlistView.tracks = playlistView.tracks.filter(isOtherTrack);
            if (currentPage === 'playlists') {
                loadPlaylistDetail(sourceId, playlistView.name);
            }
        }
        if (playlistPlayer.id !== sourceId) {
            return;
        }
        var current = playlistPlayer.tracks[playlistPlayer.index];
        if (current && current.external_id === trackId) {
            playlistPlayer.id = destinationId;
            playlistPlayer.name = destinationName;
            playlistPlayer.isMixShows = false;
            playlistPlayer.tracks = destinationTracks;
            playlistPlayer.index = findPlaylistIndex(destinationTracks, trackId);
            playlistPlayer.played = playlistPlayer.played.indexOf(trackId) < 0 ? [] : [trackId];
            playlistPlayer.history = [];
            if (currentPage === 'playlist') {
                window.history.replaceState(window.history.state, '', playlistPlayerUrl(destinationId));
                var selector = document.getElementById('playlist-select');
                if (selector) {
                    selector.value = destinationId;
                }
            }
        } else {
            playlistPlayer.tracks = playlistPlayer.tracks.filter(isOtherTrack);
            playlistPlayer.index = current ? findPlaylistIndex(playlistPlayer.tracks, current.external_id) : -1;
        }
        if (currentPage === 'playlist') {
            playlistView = { id: playlistPlayer.id, name: playlistPlayer.name, tracks: playlistPlayer.tracks, isMixShows: playlistPlayer.isMixShows };
            renderPlaylistPlayer();
        }
    }

    function updatePlaylistPlayerView() {
        var cover = document.getElementById('playlist-now-cover');
        if (!cover) {
            return;
        }
        var track = playlistPlayer.tracks[playlistPlayer.index];
        var moveButton = document.getElementById('playlist-move-track');
        if (moveButton) {
            moveButton.disabled = !track || !track.name || !track.external_id;
        }
        var titleElement = document.getElementById('playlist-now-title');
        var styleElement = document.getElementById('playlist-now-style');
        if (track) {
            titleElement.textContent = (track.name || 'Saved track').replace(/\.mp3$/i, '');
            styleElement.innerHTML = trackStyleBadge(track.style);
            var downloadLink = document.getElementById('playlist-download');
            if (downloadLink) {
                downloadLink.setAttribute('href', playlistTrackUrl(track));
                downloadLink.setAttribute('download', track.name || 'track.mp3');
            }
            var waveImage = document.getElementById('playlist-wave-image');
            var waveBox = document.getElementById('playlist-wave');
            if (waveImage && waveBox && waveImage.getAttribute('data-track') !== track.external_id) {
                waveImage.setAttribute('data-track', track.external_id);
                var waveUrl = playlistWaveUrl(track);
                waveBox.classList.toggle('no-image', !waveUrl);
                waveImage.onerror = function () {
                    waveBox.classList.add('no-image');
                };
                waveImage.onload = function () {
                    waveBox.classList.remove('no-image');
                };
                if (waveUrl) {
                    waveImage.src = waveUrl;
                } else {
                    waveImage.removeAttribute('src');
                }
                waveBox.querySelector('.playlist-wave-progress').style.width = '0%';
            }
            if (cover.getAttribute('data-track') !== track.external_id) {
                cover.setAttribute('data-track', track.external_id);
                resolveTrackArtwork(parseTrackName(track.name || ''), function (source) {
                    if (document.documentElement.contains(cover) && cover.getAttribute('data-track') === track.external_id) {
                        setArtworkSource(cover, source);
                    }
                });
            }
        }
        var rows = document.querySelectorAll('.playlist-player .playlist-track-row');
        for (var i = 0; i < rows.length; i++) {
            rows[i].classList.toggle('is-current', !!track && rows[i].getAttribute('data-external') === track.external_id);
        }
        var shuffleButton = document.getElementById('playlist-shuffle');
        if (shuffleButton) {
            var shuffleLabel = playlistPlayer.shuffle ? 'Random order' : 'In sequence';
            shuffleButton.innerHTML = playlistPlayer.shuffle ?
                '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 3h5v5"/><path d="M4 20 21 3"/><path d="M21 16v5h-5"/><path d="m15 15 6 6"/><path d="M4 4l5 5"/></svg>' :
                '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 2l4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg>';
            shuffleButton.setAttribute('title', shuffleLabel);
            shuffleButton.setAttribute('aria-label', shuffleLabel);
            shuffleButton.setAttribute('aria-pressed', playlistPlayer.shuffle ? 'true' : 'false');
        }
        updatePlaylistWave();
        updatePlaylistPlayButton();
    }

    function updatePlaylistPlayButton() {
        var button = document.getElementById('playlist-toggle-play');
        var audio = document.getElementById('radio-audio');
        if (button && audio) {
            var playing = !audio.paused && playlistPlayer.audioSrc === audio.src;
            button.textContent = playing ? 'Ⅱ' : '▶';
            button.setAttribute('aria-label', playing ? 'Pause' : 'Play');
        }
    }

    function playPlaylistIndex(index) {
        var track = playlistPlayer.tracks[index];
        if (!track || !track.name || !window.LRadioPlayer) {
            showToast('This track is not available.');
            return;
        }
        playlistPlayer.index = index;
        playlistPlayer.active = true;
        if (playlistPlayer.played.indexOf(track.external_id) < 0) {
            playlistPlayer.played.push(track.external_id);
        }
        window.LRadioPlayer.playUrl(playlistTrackUrl(track), (track.name || '').replace(/\.mp3$/i, ''));
        var audio = document.getElementById('radio-audio');
        playlistPlayer.audioSrc = audio ? audio.src : '';
        updatePlaylistPlayerView();
    }

    function pickRandomPlaylistIndex(currentIndex) {
        var tracks = playlistPlayer.tracks;
        var candidates = [];
        var i;
        for (i = 0; i < tracks.length; i++) {
            if (i !== currentIndex && tracks[i].name && playlistPlayer.played.indexOf(tracks[i].external_id) < 0) {
                candidates.push(i);
            }
        }
        if (!candidates.length) {
            // Every track has been played: start a new random round
            playlistPlayer.played = tracks[currentIndex] ? [tracks[currentIndex].external_id] : [];
            for (i = 0; i < tracks.length; i++) {
                if (i !== currentIndex && tracks[i].name) {
                    candidates.push(i);
                }
            }
        }
        if (!candidates.length) {
            return currentIndex;
        }
        return candidates[Math.floor(Math.random() * candidates.length)];
    }

    function playNextInPlaylist() {
        var count = playlistPlayer.tracks.length;
        if (!count) {
            return;
        }
        var current = playlistPlayer.tracks[playlistPlayer.index];
        if (current) {
            playlistPlayer.history.push(current.external_id);
        }
        var next;
        if (playlistPlayer.shuffle) {
            next = pickRandomPlaylistIndex(playlistPlayer.index);
        } else {
            next = (playlistPlayer.index + 1) % count;
        }
        playPlaylistIndex(next);
    }

    function playPreviousInPlaylist() {
        var audio = document.getElementById('radio-audio');
        if (audio && audio.currentTime > 3 && playlistPlayer.audioSrc === audio.src) {
            audio.currentTime = 0;
            return;
        }
        var count = playlistPlayer.tracks.length;
        if (!count) {
            return;
        }
        var previous = playlistPlayer.history.pop();
        var index = typeof previous === 'string' ? findPlaylistIndex(playlistPlayer.tracks, previous) : -1;
        if (index < 0) {
            index = (playlistPlayer.index - 1 + count) % count;
        }
        playPlaylistIndex(index);
    }

    function togglePlaylistPlayback() {
        var audio = document.getElementById('radio-audio');
        if (!audio) {
            return;
        }
        if (!playlistPlayer.audioSrc || playlistPlayer.audioSrc !== audio.src) {
            playPlaylistIndex(playlistPlayer.index > -1 ? playlistPlayer.index : 0);
        } else if (audio.paused) {
            var attempt = audio.play();
            if (attempt && attempt.catch) {
                attempt.catch(function () {});
            }
        } else {
            audio.pause();
        }
    }

    function togglePlaylistShuffle() {
        playlistPlayer.shuffle = !playlistPlayer.shuffle;
        playlistPlayer.played = [];
        var current = playlistPlayer.tracks[playlistPlayer.index];
        if (current) {
            playlistPlayer.played.push(current.external_id);
        }
        try {
            localStorage.setItem('lradio_playlist_shuffle', playlistPlayer.shuffle ? '1' : '0');
        } catch (storageError) {
            playlistPlayer.shuffle = !!playlistPlayer.shuffle;
        }
        updatePlaylistPlayerView();
    }

    function handlePlaylistAudioEnded() {
        var audio = document.getElementById('radio-audio');
        if (playlistPlayer.active && audio && playlistPlayer.audioSrc === audio.src) {
            playNextInPlaylist();
        }
    }

    function handlePlaylistAudioError() {
        var audio = document.getElementById('radio-audio');
        if (!playlistPlayer.active || !audio || playlistPlayer.audioSrc !== audio.src) {
            return;
        }
        playlistPlayer.errors++;
        if (playlistPlayer.errors < playlistPlayer.tracks.length) {
            playNextInPlaylist();
        } else {
            showToast('The tracks of this playlist could not be played.');
        }
    }

    var playlistDrag = null;
    var playlistClickSuppressedRow = null;

    function endPlaylistDrag(cancelled) {
        if (!playlistDrag) {
            return;
        }
        var drag = playlistDrag;
        playlistDrag = null;
        clearTimeout(drag.timer);
        if (cancelled || drag.active || Date.now() >= drag.startAfter) {
            playlistClickSuppressedRow = drag.row;
        }
        drag.row.classList.remove('is-dragging');
        if (drag.row.parentNode !== drag.list || !drag.list.isConnected || drag.row.nextSibling === drag.originalNext) {
            return;
        }
        if (cancelled) {
            drag.list.insertBefore(drag.row, drag.originalNext && drag.originalNext.parentNode === drag.list ? drag.originalNext : null);
            return;
        }
        var rows = drag.list.querySelectorAll('.playlist-track-row');
        var order = [];
        for (var i = 0; i < rows.length; i++) {
            order.push(rows[i].getAttribute('data-external'));
            rows[i].querySelector('.track-index').textContent = ('0' + (i + 1)).slice(-2);
        }
        var id = drag.list.getAttribute('data-playlist');
        var previous = playlistView.id === id ? playlistView.tracks.map(function (track) { return track.external_id; }) : order;
        applyPlaylistOrder(id, order);
        requestJson('PUT', apiRoute('playlists/reorder', 'id=' + encodeURIComponent(id)), JSON.stringify({ order: order }), getToken(), function (status) {
            if (status >= 200 && status < 300) {
                showToast('Order saved.');
            } else {
                applyPlaylistOrder(id, previous);
                if (drag.list.parentNode) {
                    var tracks = playlistView.id === id ? playlistView.tracks : playlistPlayer.tracks;
                    var mode = drag.list.closest && drag.list.closest('.playlist-player') ? 'player' : 'detail';
                    drag.list.innerHTML = renderPlaylistRows(tracks, id, mode);
                    loadPlaylistArtwork(drag.list);
                }
                showToast('Could not save the new order.');
            }
        });
    }

    function applyPlaylistOrder(id, order) {
        var sortBy = function (tracks) {
            var byId = {};
            var sorted = [];
            var i;
            for (i = 0; i < tracks.length; i++) {
                byId[tracks[i].external_id] = tracks[i];
            }
            for (i = 0; i < order.length; i++) {
                if (byId[order[i]]) {
                    sorted.push(byId[order[i]]);
                    delete byId[order[i]];
                }
            }
            for (var rest in byId) {
                if (Object.prototype.hasOwnProperty.call(byId, rest)) {
                    sorted.push(byId[rest]);
                }
            }
            return sorted;
        };
        if (playlistView.id === id) {
            playlistView.tracks = sortBy(playlistView.tracks);
        }
        if (playlistPlayer.id === id) {
            var currentId = playlistPlayer.tracks[playlistPlayer.index] ? playlistPlayer.tracks[playlistPlayer.index].external_id : '';
            playlistPlayer.tracks = sortBy(playlistPlayer.tracks);
            playlistPlayer.index = findPlaylistIndex(playlistPlayer.tracks, currentId);
        }
    }

    function playlistTrackRow(target) {
        return target && target.closest &&
            !target.closest('.track-list-actions, a, button:not(.playlist-track-title), input, select, textarea, [data-action]') ?
            target.closest('.playlist-track-row') : null;
    }

    function startPlaylistDrag(target, point, touch) {
        if (playlistDrag) {
            return;
        }
        playlistClickSuppressedRow = null;
        var row = playlistTrackRow(target);
        if (!row || !row.parentNode) {
            return;
        }
        var holdDelay = 1000;
        var drag = {
            row: row, list: row.parentNode, originalNext: row.nextSibling,
            touch: touch, id: touch ? point.identifier : point.pointerId,
            startX: point.clientX, startY: point.clientY,
            startAfter: Date.now() + holdDelay,
            active: false
        };
        playlistDrag = drag;
        drag.timer = setTimeout(function () {
            if (playlistDrag === drag && row.isConnected) {
                drag.active = true;
                row.classList.add('is-dragging');
            }
        }, holdDelay);
    }

    function movePlaylistDrag(event, point) {
        var drag = playlistDrag;
        if (!drag.active) {
            if (Math.max(Math.abs(point.clientX - drag.startX), Math.abs(point.clientY - drag.startY)) < 5) {
                return;
            }
            if (Date.now() < drag.startAfter) {
                endPlaylistDrag(true);
                return;
            }
            drag.active = true;
            drag.row.classList.add('is-dragging');
        }
        event.preventDefault();
        var over = document.elementFromPoint(point.clientX, point.clientY);
        var target = over && over.closest ? over.closest('.playlist-track-row') : null;
        if (!target || target === drag.row || target.parentNode !== drag.list) {
            return;
        }
        var rect = target.getBoundingClientRect();
        var reference = point.clientY > rect.top + rect.height / 2 ? target.nextSibling : target;
        if (reference !== drag.row && reference !== drag.row.nextSibling) {
            drag.list.insertBefore(drag.row, reference);
        }
    }

    function playlistDragTouch(event) {
        if (playlistDrag && playlistDrag.touch) {
            for (var i = 0; i < event.changedTouches.length; i++) {
                if (event.changedTouches[i].identifier === playlistDrag.id) {
                    return event.changedTouches[i];
                }
            }
        }
        return null;
    }

    document.addEventListener('pointerdown', function (event) {
        if (event.pointerType !== 'touch' && event.button === 0 && event.isPrimary) {
            startPlaylistDrag(event.target, event, false);
        }
    });

    document.addEventListener('pointermove', function (event) {
        if (playlistDrag && !playlistDrag.touch && event.pointerId === playlistDrag.id) {
            movePlaylistDrag(event, event);
        }
    });

    document.addEventListener('touchstart', function (event) {
        if (event.touches.length > 1) {
            if (playlistDrag && playlistDrag.touch) {
                endPlaylistDrag(true);
            }
        } else {
            startPlaylistDrag(event.target, event.changedTouches[0], true);
        }
    }, { passive: true });

    document.addEventListener('touchmove', function (event) {
        var touch = playlistDragTouch(event);
        if (touch) {
            movePlaylistDrag(event, touch);
        }
    }, { passive: false });

    ['pointerup', 'pointercancel', 'touchend', 'touchcancel'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            if (playlistDrag && (type.indexOf('touch') === 0 ? playlistDragTouch(event) :
                    !playlistDrag.touch && event.pointerId === playlistDrag.id)) {
                endPlaylistDrag(type === 'pointercancel' || type === 'touchcancel');
            }
        });
    });

    document.addEventListener('contextmenu', function (event) {
        if (playlistDrag && playlistDrag.touch && playlistDrag.row.contains(event.target)) {
            event.preventDefault();
        }
    });

    function searchCatalog(input) {
        if (!input.isConnected) {
            return;
        }
        var search = input.closest('.playlist-search');
        var target = search.querySelector('#catalog-results');
        var query = input.value.trim();
        if (!query) {
            target.innerHTML = '';
            return;
        }
        target.innerHTML = '<div class="loading-state compact"><span class="loading-spinner"></span><span>Searching catalog…</span></div>';
        var catalog = search.getAttribute('data-catalog');
        var params = 'q=' + encodeURIComponent(query) + '&limit=12';
        if (catalog) {
            params += '&catalog=' + encodeURIComponent(catalog);
        }
        requestJson('GET', apiRoute('catalog/search', params), null, getToken(), function (status, data) {
            if (!input.isConnected || input.value.trim() !== query) {
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.results) {
                target.innerHTML = '<p class="form-status">Search is temporarily unavailable.</p>';
                return;
            }
            if (!data.results.length) {
                target.innerHTML = '<p class="form-status">No matching mixes found.</p>';
                return;
            }
            var html = '';
            for (var i = 0; i < data.results.length; i++) {
                var item = data.results[i];
                html += '<div class="catalog-result"><span><strong>' + escapeHtml(item.name) + '</strong><small>' + escapeHtml(item.style || 'Mix') + '</small></span><button class="catalog-add-button" type="button" data-action="playlist-add" data-external="' + escapeHtml(item.external_id) + '" data-name="' + escapeHtml(item.name) + '" data-catalog="' + escapeHtml(item.catalog || '') + '"><span aria-hidden="true">+</span> Add</button></div>';
            }
            target.innerHTML = html;
        });
    }

    function clearLogin() {
        try {
            localStorage.removeItem('lradio_token');
            localStorage.removeItem('lradio_user');
            localStorage.removeItem('lradio_level');
        } catch (error) {
            return;
        }
    }

    function loadChatPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        var username = localStorage.getItem('lradio_user') || '';
        target.innerHTML = '<section class="content-card chat-card"><div class="section-heading"><div><p class="eyebrow">LUGA RADIO COMMUNITY</p><h2>Live Chat</h2></div></div>' +
            '<div class="chat-messages" id="chat-messages"><div class="loading-state"><span class="loading-spinner"></span><span>Loading the latest messages…</span></div></div>' +
            (!getToken() ? '<div class="chat-signin"><p>Please log in or register to send a message.</p><a class="primary-link" data-page="playlists" href="index.php?page=playlists">Log in or register →</a></div>' : '<form id="chat-form" class="chat-composer"><div class="chat-smiley-bar" data-chat-media></div><div class="chat-composer-row"><span class="chat-user">' + escapeHtml(username) + '</span><div class="chat-editor" contenteditable="true" role="textbox" aria-multiline="false" aria-label="Message" data-placeholder="Share what you are listening to…"></div><input name="message" type="hidden"><button class="primary-button" type="submit">Send</button></div></form>') +
            '</section>';
        fillChatMediaBars(target);
        refreshChat();
        chatTimer = setInterval(function () {
            if (currentPage === 'chat') {
                refreshChat();
            }
        }, 15000);
    }

    function refreshChat() {
        var target = document.getElementById('chat-messages');
        if (!target || chatRefreshPending) {
            return;
        }
        chatRefreshPending = true;
        loadChatMessages(function (error, text) {
            chatRefreshPending = false;
            if (currentPage !== 'chat' && currentPage !== 'main') {
                return;
            }
            if (error) {
                lastChatRenderTarget = null;
                lastChatRenderSignature = null;
                target.innerHTML = '<div class="notice notice-error">Chat messages could not be loaded.</div>';
                return;
            }
            var messageLimit = currentPage === 'main' ? 5 : 40;
            var lines = text.replace(/\r/g, '').split('\n').filter(function (line) { return line.trim() !== ''; }).slice(-messageLimit).reverse();
            var signature = lines.join('\n');
            if (target === lastChatRenderTarget && signature === lastChatRenderSignature && !target.querySelector('.loading-state')) {
                return;
            }
            lastChatRenderTarget = target;
            lastChatRenderSignature = signature;
            if (!lines.length) {
                target.innerHTML = '<div class="empty-state"><p>No chat messages yet. Start the conversation.</p></div>';
                return;
            }
            var html = '';
            for (var i = 0; i < lines.length; i++) {
                var parts = lines[i].split('^');
                if (parts.length < 3) {
                    continue;
                }
                var author = parts.shift().trim();
                var time = parts.shift().trim();
                var message = parts.join('^').trim();
                html += '<article class="chat-message is-replyable" data-action="reply-chat" data-chat-author="' +
                    escapeHtml(author) + '" role="button" tabindex="0" aria-label="Ответить пользователю ' +
                    escapeHtml(author) + '">' + renderChatAvatar(author) +
                    '<div class="chat-message-body"><div><strong>' + escapeHtml(author) +
                    '</strong><time>' + escapeHtml(time) + '</time></div><p>' +
                    formatChatMessage(message) + '</p></div></article>';
            }
            target.innerHTML = html || '<div class="empty-state"><p>No readable chat messages.</p></div>';
            var avatars = target.querySelectorAll('.chat-avatar');
            for (var avatarIndex = 0; avatarIndex < avatars.length; avatarIndex++) {
                avatars[avatarIndex].onerror = handleChatAvatarError;
            }
            bindChatSmileyImageFallbacks(target);
        });
    }

    function renderChatAvatar(author) {
        var encodedAuthor = encodeURIComponent(author);
        var avatarUrl = legacyUrl('img/users/' + encodedAuthor + '.jpg');
        var localAvatarUrl = rootUrl('OLD/img/users/' + encodedAuthor + '.jpg');
        var defaultAvatarUrl = legacyUrl('img/users/nophoto.png');
        var localDefaultAvatarUrl = rootUrl('OLD/img/users/nophoto.png');
        return '<img class="chat-avatar" src="' + escapeHtml(avatarUrl) +
            '" data-fallback="' + escapeHtml(localAvatarUrl) +
            '" data-default="' + escapeHtml(defaultAvatarUrl) +
            '" data-final-fallback="' + escapeHtml(localDefaultAvatarUrl) +
            '" alt="" loading="lazy">';
    }

    function handleChatAvatarError() {
        var nextUrl = this.getAttribute('data-fallback') ||
            this.getAttribute('data-default') ||
            this.getAttribute('data-final-fallback');
        if (nextUrl) {
            if (this.hasAttribute('data-fallback')) {
                this.removeAttribute('data-fallback');
            } else if (this.hasAttribute('data-default')) {
                this.removeAttribute('data-default');
            } else {
                this.removeAttribute('data-final-fallback');
            }
            this.src = nextUrl;
            return;
        }
        this.onerror = null;
        this.style.visibility = 'hidden';
    }

    function formatChatMessage(message) {
        // GIF links are shown inline; the rest of the text keeps smileys and <b> support.
        var parts = String(message).split(/(https?:\/\/[^\s]+\.gif)/i);
        var html = '';
        for (var i = 0; i < parts.length; i++) {
            if (i % 2 === 1) {
                html += '<a class="chat-gif-link" href="' + escapeHtml(parts[i]) +
                    '" target="_blank" rel="noopener noreferrer"><img class="chat-gif" src="' +
                    escapeHtml(parts[i]) + '" alt="GIF" loading="lazy"></a>';
            } else {
                html += formatChatText(parts[i]);
            }
        }
        return html;
    }

    function formatChatText(message) {
        var html = escapeHtml(message)
            .replace(/&lt;b&gt;/gi, '<strong>')
            .replace(/&lt;\/b&gt;/gi, '</strong>');
        var smilies = getChatSmilies();
        var pattern = [];
        for (var i = 0; i < smilies.length; i++) {
            pattern.push(smilies[i].token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
        }
        var lookup = {};
        for (var smileIndex = 0; smileIndex < smilies.length; smileIndex++) {
            lookup[smilies[smileIndex].token] = smilies[smileIndex].name;
        }
        return html.replace(new RegExp(pattern.join('|'), 'g'), function (token) {
            var imageName = lookup[token];
            var imageUrl = legacyUrl('chat/images/' + imageName + '.gif');
            var fallbackUrl = rootUrl('OLD/chat/images/' + imageName + '.gif');
            return '<img class="chat-smilie" src="' + escapeHtml(imageUrl) +
                '" data-fallback="' + escapeHtml(fallbackUrl) +
                '" alt="' + escapeHtml(token) + '" title="' + escapeHtml(token) + '">';
        });
    }

    function getChatSmilies() {
        return [
            { token: ':lipsrsealed:', name: 'lipsrsealed' },
            { token: ':embarassed:', name: 'embarassed' },
            { token: ':tongue:', name: 'tongue' },
            { token: ':cheesy:', name: 'cheesy' },
            { token: ':cool:', name: 'cool' },
            { token: ':grin:', name: 'grin' },
            { token: ':angry:', name: 'angry' },
            { token: ':kiss:', name: 'kiss' },
            { token: ':cry:', name: 'cry' },
            { token: ':-/', name: 'undecided' },
            { token: '::)', name: 'rolleyes' },
            { token: ';)', name: 'wink' },
            { token: ':(', name: 'sad' },
            { token: ':o', name: 'shocked' },
            { token: ':)', name: 'smiley' }
        ];
    }

    function getChatEmojis() {
        return ('😀 😃 😄 😁 😆 😅 😂 🙂 😉 😊 😍 🥰 😘 😎 🤩 🥳 😏 😮 😴 🤤 😢 😭 😤 😡 🤯 🤔 🙃 🤗 🤭 🤫 😬 🥺 😳 ' +
            '👍 👎 👏 🙌 🤝 ✌️ 🤘 👊 🫶 💪 🙏 ❤️ 🧡 💛 💚 💙 💜 🖤 🤍 💔 🔥 ✨ ⭐ 💫 🎉 ' +
            '🎧 🎵 🎶 🎤 🎹 📻 🕺 💃 🎛️ 🔊 🎚️ 🔇 💿 📀 🪩').split(' ');
    }

    function renderChatSmileyBar() {
        var emojis = getChatEmojis();
        var html = '<div class="chat-media-toggles" role="toolbar" aria-label="Emoji and GIF">' +
            '<button class="chat-media-toggle" type="button" data-action="chat-media-toggle" data-pane="emoji" aria-expanded="false" aria-label="Show emoji" title="Emoji">🙂</button>' +
            '<button class="chat-media-toggle" type="button" data-action="chat-media-toggle" data-pane="gif" aria-expanded="false" aria-label="Show GIF search" title="GIF">GIF</button></div>' +
            '<div class="chat-emoji-grid chat-media-pane" data-chat-pane="emoji" hidden>';
        for (var i = 0; i < emojis.length; i++) {
            html += '<button class="chat-emoji-button" type="button" data-action="insert-chat-emoji" data-emoji="' +
                escapeHtml(emojis[i]) + '" aria-label="Insert ' + escapeHtml(emojis[i]) + '">' +
                escapeHtml(emojis[i]) + '</button>';
        }
        html += '</div><div class="chat-gif-pane chat-media-pane" data-chat-pane="gif" hidden>' +
            '<div class="chat-gif-search"><input class="chat-gif-query" type="search" maxlength="60" ' +
            'placeholder="Search GIFs…" aria-label="Search GIFs" autocomplete="off">' +
            '<button class="chat-gif-go" type="button" data-action="chat-gif-search">Find</button></div>' +
            '<div class="chat-gif-results" data-chat-gif-results><p class="chat-gif-hint">Type a word — or press Find for trending.</p></div>' +
            '</div>';
        return html;
    }

    // Fills every empty [data-chat-media] placeholder (home chat, chat page, comments).
    function fillChatMediaBars(root) {
        var bars = (root || document).querySelectorAll('[data-chat-media]');
        for (var i = 0; i < bars.length; i++) {
            var bar = bars[i];
            if (!bar.childNodes.length) {
                bar.innerHTML = renderChatSmileyBar();
            }
            if (!bar.getAttribute('data-chat-media-bound')) {
                bar.setAttribute('data-chat-media-bound', '1');
                bar.addEventListener('keydown', function (event) {
                    var target = event.target;
                    if (event.key === 'Enter' && target && target.className === 'chat-gif-query') {
                        event.preventDefault();
                        var go = this.querySelector('.chat-gif-go');
                        if (go) {
                            searchChatGifs(go);
                        }
                    }
                });
            }
        }
        bindChatSmileyImageFallbacks(root || document);
    }

    function insertChatEmoji(button) {
        var form = button.form;
        var editor = form && form.querySelector('.chat-editor');
        var emoji = button.getAttribute('data-emoji') || '';
        if (!editor || !emoji) {
            return;
        }
        insertPlainTextAtCaret(editor, emoji);
        syncChatMessageValue(form);
        editor.focus();
    }

    // Panes stay collapsed; a toggle opens its own pane and closes the other one.
    function toggleChatMediaPane(button) {
        var bar = button.closest ? button.closest('[data-chat-media]') : null;
        if (!bar) {
            return;
        }
        var pane = button.getAttribute('data-pane') || 'emoji';
        var open = button.getAttribute('aria-expanded') !== 'true';
        var toggles = bar.querySelectorAll('.chat-media-toggle');
        for (var i = 0; i < toggles.length; i++) {
            var isCurrent = toggles[i] === button;
            var expanded = isCurrent && open;
            toggles[i].setAttribute('aria-expanded', expanded ? 'true' : 'false');
            toggles[i].classList.toggle('is-active', expanded);
        }
        var panes = bar.querySelectorAll('[data-chat-pane]');
        for (var j = 0; j < panes.length; j++) {
            panes[j].hidden = !(open && panes[j].getAttribute('data-chat-pane') === pane);
        }
        bar.classList.toggle('is-open', open);
        if (open && pane === 'gif') {
            var input = bar.querySelector('.chat-gif-query');
            if (input) {
                input.focus();
            }
        }
    }

    function closeChatMediaPanes(bar) {
        if (!bar) {
            return;
        }
        var toggles = bar.querySelectorAll('.chat-media-toggle');
        for (var i = 0; i < toggles.length; i++) {
            toggles[i].setAttribute('aria-expanded', 'false');
            toggles[i].classList.remove('is-active');
        }
        var panes = bar.querySelectorAll('[data-chat-pane]');
        for (var j = 0; j < panes.length; j++) {
            panes[j].hidden = true;
        }
        bar.classList.remove('is-open');
    }

    function searchChatGifs(button) {
        var bar = button.closest ? button.closest('[data-chat-media]') : null;
        if (!bar) {
            return;
        }
        var input = bar.querySelector('.chat-gif-query');
        var results = bar.querySelector('[data-chat-gif-results]');
        if (!results) {
            return;
        }
        var query = input ? input.value.trim() : '';
        results.innerHTML = '<p class="chat-gif-hint">Loading…</p>';
        requestJson('GET', rootUrl('gif_search.php?q=' + encodeURIComponent(query)), null, null, function (status, data) {
            if (!document.documentElement.contains(results)) {
                return;
            }
            if (status !== 200 || !data || !data.ok) {
                var message = status === 429
                    ? 'Too many searches — wait a moment.' : 'GIF search is unavailable right now.';
                if (data && data.detail) {
                    message += ' [' + data.detail + ']';
                }
                results.innerHTML = '<p class="chat-gif-hint">' + escapeHtml(message) + '</p>';
                return;
            }
            var items = data.items || [];
            if (!items.length) {
                results.innerHTML = '<p class="chat-gif-hint">Nothing found for “' + escapeHtml(query) + '”.</p>';
                return;
            }
            var html = '';
            for (var i = 0; i < items.length; i++) {
                html += '<button class="chat-gif-item" type="button" data-action="insert-chat-gif" data-gif-url="' +
                    escapeHtml(items[i].url) + '" title="' + escapeHtml(items[i].title || 'GIF') + '"><img src="' +
                    escapeHtml(items[i].preview) + '" alt="" loading="lazy"></button>';
            }
            results.innerHTML = html;
        });
    }

    function insertChatGif(button) {
        var form = button.closest ? button.closest('form') : null;
        var editor = form && form.querySelector('.chat-editor');
        var url = button.getAttribute('data-gif-url') || '';
        if (!editor || !url) {
            return;
        }
        insertPlainTextAtCaret(editor, (editor.textContent.trim() ? ' ' : '') + url);
        syncChatMessageValue(form);
        editor.focus();
        closeChatMediaPanes(button.closest ? button.closest('[data-chat-media]') : null);
    }

    function bindChatSmileyImageFallbacks(container) {
        if (!container) {
            return;
        }
        var images = container.querySelectorAll('.chat-smilie');
        for (var i = 0; i < images.length; i++) {
            images[i].onerror = handleChatSmileyImageError;
        }
    }

    function handleChatSmileyImageError() {
        var fallbackUrl = this.getAttribute('data-fallback');
        if (fallbackUrl) {
            this.removeAttribute('data-fallback');
            this.src = fallbackUrl;
            return;
        }
        this.onerror = null;
        this.style.display = 'none';
    }

    function insertChatSmiley(button) {
        var form = button.form;
        var editor = form && form.querySelector('.chat-editor');
        var token = button.getAttribute('data-smiley') || '';
        if (!editor || !token) {
            return;
        }
        insertChatSmileyNode(editor, token);
        syncChatMessageValue(form);
    }

    function insertChatReply(message) {
        var author = message.getAttribute('data-chat-author') || '';
        var form = document.getElementById('chat-form');
        var editor = form && form.querySelector('.chat-editor');
        if (!editor || !author) {
            return;
        }
        var mention = document.createElement('strong');
        mention.setAttribute('data-chat-mention', 'true');
        mention.textContent = author;
        editor.appendChild(mention);
        editor.appendChild(document.createTextNode(', '));
        editor.focus();
        syncChatMessageValue(form);
    }

    function insertChatSmileyNode(editor, token) {
        var smilies = getChatSmilies();
        var smiley = null;
        for (var i = 0; i < smilies.length; i++) {
            if (smilies[i].token === token) {
                smiley = smilies[i];
                break;
            }
        }
        if (!smiley) {
            return;
        }
        var image = document.createElement('img');
        image.className = 'chat-editor-smilie';
        image.setAttribute('data-chat-token', smiley.token);
        image.setAttribute('alt', smiley.token);
        image.setAttribute('contenteditable', 'false');
        image.src = legacyUrl('chat/images/' + smiley.name + '.gif');
        image.setAttribute('data-fallback', rootUrl('OLD/chat/images/' + smiley.name + '.gif'));
        image.onerror = handleChatSmileyImageError;

        var selection = window.getSelection();
        var range = selection && selection.rangeCount ? selection.getRangeAt(0) : null;
        if (!range || !editor.contains(range.commonAncestorContainer)) {
            range = document.createRange();
            range.selectNodeContents(editor);
            range.collapse(false);
        } else {
            range.deleteContents();
        }
        range.insertNode(image);
        range.setStartAfter(image);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
        editor.focus();
    }

    function serializeChatEditor(editor) {
        function serializeNode(node) {
            if (node.nodeType === 3) {
                return node.nodeValue;
            }
            if (node.nodeType !== 1) {
                return '';
            }
            if (node.tagName === 'IMG') {
                return node.getAttribute('data-chat-token') || '';
            }
            if (node.tagName === 'BR') {
                return ' ';
            }
            var content = '';
            for (var i = 0; i < node.childNodes.length; i++) {
                content += serializeNode(node.childNodes[i]);
            }
            if (node.tagName === 'STRONG' && node.getAttribute('data-chat-mention') === 'true') {
                return '<b>' + escapeHtml(content) + '</b>';
            }
            if (node.tagName === 'DIV' || node.tagName === 'P') {
                return content + ' ';
            }
            return content;
        }

        var result = '';
        for (var i = 0; i < editor.childNodes.length; i++) {
            result += serializeNode(editor.childNodes[i]);
        }
        return result.replace(/\s+/g, ' ').trim();
    }

    function syncChatMessageValue(form) {
        var editor = form && form.querySelector('.chat-editor');
        var input = form && form.querySelector('input[name="message"]');
        if (editor && input) {
            input.value = serializeChatEditor(editor);
        }
    }

    function insertPlainTextAtCaret(editor, text) {
        var selection = window.getSelection();
        var range = selection && selection.rangeCount ? selection.getRangeAt(0) : null;
        if (!range || !editor.contains(range.commonAncestorContainer)) {
            range = document.createRange();
            range.selectNodeContents(editor);
            range.collapse(false);
        } else {
            range.deleteContents();
        }
        var textNode = document.createTextNode(text);
        range.insertNode(textNode);
        range.setStartAfter(textNode);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
    }

    function handleChatEditorPaste(event) {
        event.preventDefault();
        var text = event.clipboardData ? event.clipboardData.getData('text/plain') : '';
        var editor = event.currentTarget;
        insertPlainTextAtCaret(editor, text.replace(/[\r\n]+/g, ' '));
        syncChatMessageValue(findChatEditorForm(editor));
    }

    function findChatEditorForm(editor) {
        var node = editor;
        while (node && node !== document) {
            if (node.tagName && node.tagName.toLowerCase() === 'form') {
                return node;
            }
            node = node.parentNode;
        }
        return null;
    }

    function loadChatMessages(callback) {
        var urls = [
            legacyUrl('data/mesage.db'),
            rootUrl('OLD/data/mesage.db')
        ];
        var urlIndex = 0;

        function tryNextUrl(lastError) {
            if (urlIndex >= urls.length) {
                callback(lastError || new Error('Chat messages could not be loaded.'));
                return;
            }

            var url = urls[urlIndex++];
            var xhr = new XMLHttpRequest();
            var completed = false;
            var timeout = setTimeout(function () {
                xhr.abort();
                complete(new Error('Chat message request timed out.'));
            }, 8000);

            function complete(error, text) {
                if (completed) {
                    return;
                }
                completed = true;
                clearTimeout(timeout);
                if (error) {
                    tryNextUrl(error);
                } else {
                    callback(null, text);
                }
            }

            xhr.open('GET', url + (url.indexOf('?') === -1 ? '?' : '&') + '_=' + new Date().getTime(), true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) {
                    return;
                }
                if (xhr.status >= 200 && xhr.status < 300) {
                    complete(null, xhr.responseText);
                } else {
                    complete(new Error(xhr.status ? 'Request failed (' + xhr.status + ')' : 'Network request failed'));
                }
            };
            xhr.onerror = function () {
                complete(new Error('Network request failed'));
            };
            xhr.send(null);
        }

        tryNextUrl(null);
    }

    function loadListenersPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        var listenersLevel = getUserLevel();
        if (!getToken() || (listenersLevel !== 1 && listenersLevel !== 2)) {
            target.innerHTML = '<div class="notice notice-error">This section is restricted to Admin accounts.</div>';
            return;
        }
        target.innerHTML = '<div class="loading-state"><span class="loading-spinner"></span><span>Loading listener statistics…</span></div>';
        requestJson('GET', rootUrl('admin_stats.php?days=14'), null, getToken(), function (status, data) {
            if (currentPage !== 'listeners') {
                return;
            }
            if (status === 401 || status === 403) {
                target.innerHTML = '<div class="notice notice-error">Your access could not be verified. Please sign in again.</div>';
                return;
            }
            if (status < 200 || status >= 300 || !data || !data.daily) {
                target.innerHTML = '<div class="notice notice-error">Private statistics are temporarily unavailable.</div>';
                return;
            }
            renderAdminStats(target, data);
        });
    }

    function renderAdminStats(target, data) {
        var totals = data.totals || {};
        var currentListeners = (typeof data.current_listeners === 'number') ? data.current_listeners : '—';
        var streams = data.streams || {};
        var streamValue = function (value) {
            return typeof value === 'number' ? value : '—';
        };
        var max = 1;
        for (var i = 0; i < data.daily.length; i++) {
            max = Math.max(max, parseInt(data.daily[i].active_installs, 10) || 0);
        }
        var bars = '';
        for (var j = 0; j < data.daily.length; j++) {
            var day = data.daily[j];
            var available = day.available === true;
            var value = parseInt(day.active_installs, 10) || 0;
            var height = Math.max(3, Math.round((value / max) * 100));
            bars += '<div class="stat-bar-column' + (available ? '' : ' is-missing') + '" title="' + escapeHtml(day.date) + ': ' + (available ? value + ' active installs' : 'no data file') + '"><span>' + (available ? value : '—') + '</span><i style="height:' + (available ? height : 0) + '%"></i><small>' + escapeHtml(day.date.slice(5)) + '</small></div>';
        }
        target.innerHTML = '<details class="stats-group" open><summary><strong>Broadcast channels</strong><small>Live · updates every 15 s</small></summary><div class="stats-group-body">' +
            '<div class="stats-cards"><article class="stat-card"><span>Current listeners</span><strong data-live="total">' + currentListeners + '</strong></article>' +
            '<article class="stat-card"><span>192 kbps</span><strong data-live="192">' + streamValue(streams['192']) + '</strong></article>' +
            '<article class="stat-card"><span>128 kbps</span><strong data-live="128">' + streamValue(streams['128']) + '</strong></article></div></div></details>' +
            '<details class="stats-group"><summary><strong>App activity · last ' + data.days + ' days</strong><small>Aggregated app data</small></summary><div class="stats-group-body">' +
            '<div class="stats-cards"><article class="stat-card"><span>Unique installs</span><strong>' + (parseInt(totals.unique_installs, 10) || 0) + '</strong></article>' +
            '<article class="stat-card"><span>Avg daily installs</span><strong>' + (parseFloat(totals.avg_daily_installs) || 0) + '</strong></article>' +
            '<article class="stat-card"><span>Install-days</span><strong>' + (parseInt(totals.active_installs, 10) || 0) + '</strong></article><article class="stat-card"><span>Sessions</span><strong>' + (parseInt(totals.sessions, 10) || 0) + '</strong></article><article class="stat-card"><span>App opens</span><strong>' + (parseInt(totals.opens, 10) || 0) + '</strong></article><article class="stat-card"><span>Listening time</span><strong>' + escapeHtml(formatTime(totals.total_time_sec)) + '</strong></article>' +
            '<article class="stat-card"><span>Avg session</span><strong>' + escapeHtml(formatTime(totals.avg_session_sec)) + '</strong></article></div>' +
            '<section class="content-card analytics-card"><div class="analytics-chart">' + bars + '</div><p class="analytics-footnote">Data files available for ' + (parseInt(data.available_days, 10) || 0) + ' of ' + data.days + ' days.</p></section>' +
            '<div class="notice">Individual install identifiers and user records are not sent to this page.</div></div></details>';
        renderListenersChart(target, data.listeners_history || [], listenersChartHours, currentListeners, streams);
        var historySection = target.querySelector('.listeners-history');
        var detailSection = document.createElement('section');
        detailSection.className = 'content-card analytics-card listeners-detail';
        historySection.parentNode.insertBefore(detailSection, historySection.nextSibling);
        renderListenerDetails(detailSection, data.listeners_detail);
        startListenersRefresh(target);
    }

    var listenersChartHours = 24;
    var listenersRefreshTimer = null;

    function formatOnlineTime(seconds) {
        seconds = parseInt(seconds, 10) || 0;
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        return Math.floor(seconds / 3600) + ':' + pad(Math.floor((seconds % 3600) / 60)) + ':' + pad(seconds % 60);
    }

    function renderListenerDetails(section, detail) {
        var html = '<div class="section-heading"><div><p class="eyebrow">LIVE · UPDATES EVERY 15 SECONDS</p><h2>Connected listeners</h2></div></div>';
        if (!detail) {
            section.innerHTML = html + '<p class="analytics-footnote">Listener details are unavailable right now.</p>';
            return;
        }
        html += '<div class="listeners-detail-grid">';
        var keys = ['192', '128'];
        for (var k = 0; k < keys.length; k++) {
            var entries = detail[keys[k]];
            html += '<div class="listeners-detail-stream"><h3>' + keys[k] + ' kbps' + (entries ? ' · ' + entries.length : '') + '</h3>';
            if (!entries) {
                html += '<p class="analytics-footnote">Stream data unavailable.</p></div>';
                continue;
            }
            if (!entries.length) {
                html += '<p class="analytics-footnote">No listeners connected.</p></div>';
                continue;
            }
            html += '<div class="listeners-detail-scroll"><table><thead><tr><th>IP</th><th>Player</th><th>Online</th></tr></thead><tbody>';
            for (var e = 0; e < entries.length; e++) {
                html += '<tr><td><code>' + escapeHtml(entries[e].ip) + '</code></td><td title="' + escapeHtml(entries[e].agent) + '">' + escapeHtml(entries[e].agent || '—') + '</td><td>' + formatOnlineTime(entries[e].seconds) + '</td></tr>';
            }
            html += '</tbody></table></div></div>';
        }
        section.innerHTML = html + '</div>';
    }

    function startListenersRefresh(target) {
        clearInterval(listenersRefreshTimer);
        listenersRefreshTimer = setInterval(function () {
            if (!document.body.contains(target)) {
                clearInterval(listenersRefreshTimer);
                listenersRefreshTimer = null;
                return;
            }
            if (document.hidden || target.offsetParent === null) {
                return;
            }
            requestJson('GET', rootUrl('admin_stats.php?days=7&live=1'), null, getToken(), function (status, data) {
                if (status < 200 || status >= 300 || !data || !data.ok || !document.body.contains(target)) {
                    return;
                }
                var streams = data.streams || {};
                var values = { total: data.current_listeners, '192': streams['192'], '128': streams['128'] };
                var cells = target.querySelectorAll('[data-live]');
                for (var i = 0; i < cells.length; i++) {
                    var value = values[cells[i].getAttribute('data-live')];
                    cells[i].textContent = typeof value === 'number' ? value : '—';
                }
                renderListenersChart(target, data.listeners_history || [], listenersChartHours, data.current_listeners, streams);
                var detailSection = target.querySelector('.listeners-detail');
                if (detailSection) {
                    renderListenerDetails(detailSection, data.listeners_detail);
                }
            });
        }, 15000);
    }

    function renderListenersChart(target, history, hours, currentListeners, streams) {
        var section = target.querySelector('.listeners-history');
        if (!section) {
            section = document.createElement('section');
            section.className = 'content-card analytics-card listeners-history';
            var cards = target.querySelector('.stats-cards');
            cards.parentNode.insertBefore(section, cards.nextSibling);
            section.addEventListener('click', function (event) {
                var button = event.target.closest ? event.target.closest('[data-hours]') : null;
                if (button) {
                    var latest = section.listenersData;
                    listenersChartHours = parseInt(button.getAttribute('data-hours'), 10);
                    renderListenersChart(target, latest.history, listenersChartHours, latest.currentListeners, latest.streams);
                }
            });
        }
        section.listenersData = { history: history, currentListeners: currentListeners, streams: streams };
        var since = Math.floor(Date.now() / 1000) - hours * 3600;
        var points = [];
        for (var i = 0; i < history.length; i++) {
            if (history[i][0] >= since) {
                points.push(history[i]);
            }
        }
        var peak = 0;
        var sum = 0;
        for (var p = 0; p < points.length; p++) {
            peak = Math.max(peak, points[p][1]);
            sum += points[p][1];
        }
        var avg = points.length ? Math.round(sum / points.length) : '—';
        var buttons = '';
        var ranges = [24, 12, 6, 2, 1];
        var lastPoint = history.length ? history[history.length - 1][0] : 0;
        var updated = lastPoint ? ('0' + new Date(lastPoint * 1000).getHours()).slice(-2) + ':' + ('0' + new Date(lastPoint * 1000).getMinutes()).slice(-2) + ':' + ('0' + new Date(lastPoint * 1000).getSeconds()).slice(-2) : '—';
        for (var r = 0; r < ranges.length; r++) {
            buttons += '<button type="button" class="' + (ranges[r] === hours ? 'primary-button' : 'range-button') + '" data-hours="' + ranges[r] + '">' + ranges[r] + 'h</button> ';
        }
        var fmt = function (v) { return typeof v === 'number' ? v : '—'; };
        var legend = '<div class="listeners-legend"><span><i style="background:#f97316"></i>Total ' + fmt(currentListeners) + '</span><span><i style="background:#38bdf8"></i>192 kbps ' + fmt(streams['192']) + '</span><span><i style="background:#a3e635"></i>128 kbps ' + fmt(streams['128']) + '</span></div>';
        var chart;
        if (points.length < 2) {
            chart = '<p class="analytics-footnote">Not enough samples yet. Data is collected every 15 seconds while this page is open.</p>';
        } else {
            var w = 800, h = 200;
            var top = Math.max(4, Math.ceil(peak / 4) * 4);
            var span = hours * 3600;
            var grid = '';
            var yLabels = '';
            for (var g = 0; g <= 4; g++) {
                var gy = (g / 4) * h;
                grid += '<line x1="0" x2="' + w + '" y1="' + gy + '" y2="' + gy + '" stroke="rgba(255,255,255,0.12)" stroke-width="1" vector-effect="non-scaling-stroke"/>';
                yLabels += '<span style="top:' + (g * 25) + '%">' + Math.round(top - (g / 4) * top) + '</span>';
            }
            var xLabels = '';
            for (var t = 0; t <= 6; t++) {
                var tx = (t / 6) * w;
                grid += '<line y1="0" y2="' + h + '" x1="' + tx + '" x2="' + tx + '" stroke="rgba(255,255,255,0.08)" stroke-width="1" vector-effect="non-scaling-stroke"/>';
                var stamp = new Date((since + (t / 6) * span) * 1000);
                xLabels += '<span>' + ('0' + stamp.getHours()).slice(-2) + ':' + ('0' + stamp.getMinutes()).slice(-2) + '</span>';
            }
            var series = [[1, '#f97316'], [2, '#38bdf8'], [3, '#a3e635']];
            var paths = '';
            for (var sIdx = 0; sIdx < series.length; sIdx++) {
                var path = '';
                var pen = 'M';
                for (var k = 0; k < points.length; k++) {
                    if (k > 0 && points[k][0] - points[k - 1][0] > 900) {
                        pen = 'M';
                    }
                    var val = points[k][series[sIdx][0]];
                    if (typeof val !== 'number') {
                        pen = 'M';
                        continue;
                    }
                    path += pen + (((points[k][0] - since) / span) * w).toFixed(1) + ' ' + (h - (val / top) * h).toFixed(1);
                    pen = 'L';
                }
                paths += '<path d="' + path + '" fill="none" stroke="' + series[sIdx][1] + '" stroke-width="2" vector-effect="non-scaling-stroke"/>';
            }
            chart = '<div class="listeners-plot"><div class="listeners-y">' + yLabels + '</div><svg class="listeners-svg" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none" role="img" aria-label="Listeners over the last ' + hours + ' hours">' + grid + paths + '</svg></div><div class="listeners-x">' + xLabels + '</div>';
        }
        section.innerHTML = '<div class="section-heading"><div><p class="eyebrow">LISTENERS</p><h2>Last ' + hours + ' h · avg ' + avg + ' · peak ' + (points.length ? peak : '—') + '</h2></div><div class="listeners-ranges">' + buttons + '</div></div>' + legend + chart + '<p class="analytics-footnote">Sampled every 15 s · last point ' + updated + '</p>';
    }
    function renderOrdersPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        target.innerHTML = '<section class="content-card legacy-form-card"><div class="section-heading"><div><p class="eyebrow">YOUR REQUEST</p><h2>Track Orders</h2></div></div><p class="section-copy">Request a track for a future LUGA RADIO broadcast. The existing request form is securely embedded from the legacy site.</p><iframe class="legacy-frame" title="LUGA RADIO track request form" src="' + legacyUrl('zakaz.php') + '" loading="lazy"></iframe></section>';
    }

    function renderAboutPage() {
        var target = document.getElementById('route-content');
        if (!target) {
            return;
        }
        target.innerHTML = '<section class="about-hero content-card"><div class="about-logo"><img src="' + rootUrl('assets/img/lugaradio_header_low.png') + '" onerror="this.onerror=null;this.src=\'' + rootUrl('assets/img/mainlogo_m.png') + '\';" alt="Luga Radio"></div><div class="about-copy"><p class="eyebrow">DANCE RADIO STATION · CYPRUS</p><h2>Feel the rhythm.<br>Wherever you are.</h2><p>Founded in 2005 and broadcasting from Cyprus, LUGA RADIO is an online station dedicated to Trance and Progressive music. We stream around the clock with fresh releases, timeless dance tracks and exclusive radio shows.</p><div class="about-links"><button class="about-contact-trigger" type="button" data-action="about-contact">Contact the station</button><a href="' + legacyUrl('privacy.php') + '">Privacy policy</a></div>' +
            '<form id="about-contact-form" class="contact-form" hidden><label>Your name<input name="name" type="text" maxlength="100" autocomplete="name" required></label><label>Your email<input name="email" type="email" maxlength="254" autocomplete="email" required></label><label>Subject<input name="subject" type="text" maxlength="150" required></label><label>Message<textarea name="message" rows="6" maxlength="5000" required></textarea></label><div class="contact-honeypot" aria-hidden="true"><label>Leave this field empty<input name="website" type="text" tabindex="-1" autocomplete="off"></label></div><button class="primary-button" type="submit">Send message</button><p class="about-contact-email">Contact email: <a href="mailto:lugaradiocyprus@gmail.com">lugaradiocyprus@gmail.com</a></p><p class="form-status" role="status" aria-live="polite"></p></form></div></section><div class="about-values"><article class="content-card"><span>01</span><h3>Always on</h3><p>Live dance radio from Cyprus, around the clock.</p></article><article class="content-card"><span>02</span><h3>Made for music</h3><p>Trance, progressive, guest mixes and new discoveries.</p></article><article class="content-card"><span>03</span><h3>One community</h3><p>Listeners, DJs and music lovers sharing the frequency.</p></article></div>';
    }

    function showAboutContactForm() {
        var form = document.getElementById('about-contact-form');
        if (!form) {
            return;
        }
        form.hidden = false;
        form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        var token = getToken();
        if (token) {
            requestJson('GET', rootUrl('profile.php'), null, token, function (status, data) {
                if (!document.documentElement.contains(form) || token !== getToken()) {
                    return;
                }
                var emailField = form.elements.email;
                if (status >= 200 && status < 300 && data && data.username && typeof data.email === 'string') {
                    var nameField = form.elements.name;
                    if (!nameField.value.trim()) {
                        nameField.value = data.username;
                    }
                    if (!emailField.value.trim() && data.email) {
                        emailField.value = data.email;
                    }
                    return;
                }
                if (status === 401) {
                    clearLogin();
                    updateNavigation(currentPage);
                }
                var statusMessage = form.querySelector('.form-status');
                if (statusMessage) {
                    statusMessage.className = 'form-status is-error';
                    statusMessage.textContent = status === 401 ?
                        'Your session expired. Enter your email address manually.' :
                        'Your account email could not be loaded. Enter it manually.';
                }
            });
        }
        var nameField = form.elements.name;
        if (nameField) {
            nameField.focus();
        }
    }

    function submitAboutContact(form) {
        var status = form.querySelector('.form-status');
        var button = form.querySelector('button[type="submit"]');
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }
        if (status) {
            status.className = 'form-status';
            status.textContent = 'Sending…';
        }
        if (button) {
            button.disabled = true;
        }
        requestJson('POST', rootUrl('contact.php'), JSON.stringify({
            name: form.elements.name.value.trim(),
            email: form.elements.email.value.trim(),
            subject: form.elements.subject.value.trim(),
            message: form.elements.message.value.trim(),
            website: form.elements.website.value.trim()
        }), '', function (code, data) {
            if (button) {
                button.disabled = false;
            }
            if (code >= 200 && code < 300 && data && data.ok) {
                form.reset();
                if (status) {
                    status.className = 'form-status is-success';
                    status.textContent = 'Your message has been sent.';
                }
                return;
            }
            if (status) {
                status.className = 'form-status is-error';
                var failureMessage = data && data.message ? data.message : 'The message could not be sent. Please try again later.';
                if (data && data.code) {
                    if (data.code === 'email_not_configured') {
                        var missingSettings = data.details && data.details.missing;
                        failureMessage = 'Email service configuration is unavailable. Please contact the site administrator.';
                        if (missingSettings && missingSettings.length) {
                            failureMessage += ' Missing settings: ' + missingSettings.join(', ') + '.';
                        }
                    } else if (data.code === 'oauth_invalid_grant') {
                        failureMessage = 'Gmail rejected the saved authorization (invalid_grant). Reconnect the configured Gmail account; no password change is needed.';
                    } else if (data.code.indexOf('oauth') === 0) {
                        failureMessage = 'Gmail authentication failed (' + data.code + '). Please contact the site administrator.';
                    } else if (data.code.indexOf('gmail_') === 0) {
                        failureMessage = 'Gmail could not send the message (' + data.code + '). Please contact the site administrator.';
                    }
                }
                status.textContent = failureMessage;
            }
        });
    }

    function dislikeIconMarkup() {
        return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 15H5.5a2 2 0 0 1-2-2.3l1.2-7A2 2 0 0 1 6.7 4H17v11l-4 6a2.2 2.2 0 0 1-3-1.6z"/><path d="M17 4h3v11h-3"/></svg>';
    }

    function normalizeTrackKey(name) {
        return String(name || '').replace(/\.mp3$/i, '').replace(/\s+/g, ' ').trim().toLowerCase();
    }

    function dislikeTrack(track, button) {
        if (!track) {
            return;
        }
        var token = getToken();
        if (!token) {
            showToast('Sign in or register to dislike tracks.');
            return;
        }
        if (button) {
            button.disabled = true;
        }
        requestJson('POST', rootUrl('track_dislike.php'), JSON.stringify({ track: track }), token, function (status, data) {
            if (button) {
                button.disabled = false;
            }
            if (status === 401) {
                clearLogin();
                updateNavigation(currentPage);
                showToast('Your session expired. Please sign in again.');
            } else if (status === 429 && data && data.retry_after) {
                var minutes = Math.ceil(data.retry_after / 60);
                showToast('You can dislike again in ' + (minutes >= 60 ? Math.ceil(minutes / 60) + ' h' : minutes + ' min') + '.');
            } else if (status >= 200 && status < 300 && data && data.ok) {
                if (button) {
                    button.classList.add('is-disliked');
                }
                // A dislike lowers the same score the likes build up, so refresh every score shown for this track.
                var newLikes = parseInt(data.likes, 10) || 0;
                var likeButtons = document.querySelectorAll('.like-button[data-track]');
                for (var likeIndex = 0; likeIndex < likeButtons.length; likeIndex++) {
                    if (likeButtons[likeIndex].getAttribute('data-track') === track ||
                            normalizeTrackKey(likeButtons[likeIndex].getAttribute('data-track')) === normalizeTrackKey(track)) {
                        var likeCount = likeButtons[likeIndex].querySelector('.like-count');
                        if (likeCount) {
                            likeCount.textContent = newLikes;
                        }
                    }
                }
                top40Cache = null;
                if (currentPage === 'top40') {
                    loadTop40Page();
                }
                showToast('Your dislike was recorded.');
            } else {
                showToast('This track could not be disliked right now.');
            }
        });
    }

    function likeTrack(track) {
        if (!track) {
            return;
        }
        request('GET', legacyUrl('track_like.php?track=' + encodeURIComponent(track) + '&delta=1'), null, null, function (status, text) {
            var result;
            try { result = JSON.parse(text); } catch (error) { result = null; }
            if (status >= 200 && status < 300 && result && result.ok) {
                showToast('Thanks for supporting this track.');
                top40Cache = null;
                if (currentPage === 'top40') {
                    loadTop40Page();
                }
            } else {
                showToast('This track could not be liked right now.');
            }
        });
    }

    function addTrackToPlaylist(track, preferredPlaylistName) {
        var token = getToken();
        var expectedUser = getUserName();
        if (!token) {
            showToast('Sign in or register to add tracks to your playlist.');
            if (currentPage !== 'playlists') {
                loadPage(rootUrl('index.php?page=playlists'), 'playlists', true);
            } else {
                loadPlaylistsPage();
            }
            return;
        }
        verifyPlaylistSession(token, function (identityError, actualUser) {
            if (identityError) {
                clearLogin();
                updateNavigation(currentPage);
                showToast('Your saved sign-in could not be verified. Please sign in again.');
                return;
            }
            if (expectedUser && expectedUser.toLowerCase() !== actualUser.toLowerCase()) {
                clearLogin();
                updateNavigation(currentPage);
                showToast('The active session belongs to ' + actualUser + ', not ' + expectedUser + '. Please sign in again.');
                return;
            }
            getTrackCategory(track.catalogName || track.name || track, function (category) {
                resolveCatalogTrack(track, token, function (error, catalogTrack) {
                    if (error) {
                        showToast('This mix could not be matched to the music catalog.');
                        return;
                    }
                    var playlistName = preferredPlaylistName ||
                        (category === 'MIXSHOW' || catalogTrack.catalog === 'mixes' ? 'MixShows' : '');
                    resolvePlaylistId(token, playlistName, function (playlistError, playlistId) {
                        if (playlistError) {
                            showToast('Could not open the ' + (playlistName || 'default') + ' playlist.');
                            return;
                        }
                        submitTrack(catalogTrack, token, actualUser, playlistId, playlistName);
                    });
                });
            });
        });

        function submitTrack(catalogTrack, sessionToken, userName, playlistId, playlistName) {
            var body = JSON.stringify({
                external_id: catalogTrack.external_id,
                name: catalogTrack.name
            });
            requestJson('POST', apiRoute('playlists/add_track', 'id=' + encodeURIComponent(playlistId)),
                body, sessionToken, function (status, data) {
                if (status >= 200 && status < 300 && data && data.ok) {
                    confirmTrackSaved(catalogTrack, playlistId, sessionToken, function (error) {
                        if (error) {
                            showToast('The server accepted the mix, but it could not be verified in ' +
                                userName + '\'s ' + (playlistName || 'default') + ' playlist.');
                            return;
                        }
                        showToast('Added to ' + userName + '\'s ' + (playlistName || 'default') + ' playlist.');
                        if (currentPage === 'playlists') {
                            loadPlaylistsPage(playlistView.id);
                        } else if (currentPage === 'playlist') {
                            refreshPlaylistPlayerTracks(playlistId, sessionToken);
                        }
                    });
                } else if (status === 409) {
                    showToast('This mix is already in ' + userName + '\'s ' +
                        (playlistName || 'default') + ' playlist.');
                    if (currentPage === 'playlists') {
                        loadPlaylistsPage(playlistView.id);
                    }
                } else if (status === 404 && data && data.error === 'track_not_found_in_catalog') {
                    showToast('This track is not available in the music catalog yet.');
                } else {
                    showToast('Could not add this item. Please try again.');
                }
            });
        }
    }

    function proposeCover(track, triggerElement) {
        if (!track) {
            return;
        }
        
        var token = getToken();
        if (!token) {
            console.log('No token - user not signed in');
            showToast('Sign in to propose a cover.');
            if (currentPage !== 'playlists') {
                loadPage(rootUrl('index.php?page=playlists'), 'playlists', true);
            } else {
                loadPlaylistsPage();
            }
            return;
        }
        
        // Log token presence for debugging
        console.log('User is signed in, token length:', token.length);

        // Show menu
        var menu = document.createElement('div');
        menu.className = 'cover-proposal-menu';
        menu.innerHTML = 
            '<button type="button" class="cover-proposal-menu-item" data-action="propose-cover-from-disk">' +
            '<span class="proposal-menu-icon">💾</span>' +
            '<span class="proposal-menu-text">Upload from disk</span></button>' +
            '<button type="button" class="cover-proposal-menu-item" data-action="propose-cover-from-clipboard">' +
            '<span class="proposal-menu-icon">📋</span>' +
            '<span class="proposal-menu-text">Paste from clipboard</span></button>';
        
        menu.style.position = 'fixed';
        menu.style.zIndex = '10000';
        document.body.appendChild(menu);
        
        // Position menu near the trigger element
        if (triggerElement) {
            var rect = triggerElement.getBoundingClientRect();
            menu.style.top = (rect.bottom + 8) + 'px';
            menu.style.left = Math.max(8, rect.left - 100) + 'px';
        } else {
            menu.style.top = '50%';
            menu.style.left = '50%';
            menu.style.transform = 'translate(-50%, -50%)';
        }
        
        var diskBtn = menu.querySelector('[data-action="propose-cover-from-disk"]');
        var clipboardBtn = menu.querySelector('[data-action="propose-cover-from-clipboard"]');
        
        var closeMenu = function () {
            if (document.body.contains(menu)) {
                menu.remove();
            }
            document.removeEventListener('click', clickClose);
            document.removeEventListener('keydown', escapeClose);
        };
        
        var clickClose = function (e) {
            if (!menu.contains(e.target)) {
                closeMenu();
            }
        };
        
        var escapeClose = function (e) {
            if (e.key === 'Escape') {
                closeMenu();
            }
        };
        
        diskBtn.addEventListener('click', function () {
            closeMenu();
            openProposeFilePicker(track, token);
        });
        
        clipboardBtn.addEventListener('click', function () {
            closeMenu();
            readImageFromClipboard(track, token);
        });
        
        // Close menu when clicking outside or pressing Escape
        document.addEventListener('click', clickClose);
        document.addEventListener('keydown', escapeClose);
    }

    function openProposeFilePicker(track, token) {
        console.log('openProposeFilePicker called for track:', track);
        var input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/jpeg,image/png,image/gif';
        input.addEventListener('change', function () {
            var file = input.files && input.files.length ? input.files[0] : null;
            if (!file) {
                console.log('No file selected');
                return;
            }

            console.log('File selected:', file.name, 'Size:', file.size, 'Type:', file.type);
            
            var fileType = file.type || 'image/jpeg';
            if (!/^image\/(jpeg|png|gif)$/.test(fileType) || file.size > 5242880) {
                console.error('Invalid file type or size too large');
                showToast('Use a JPEG, PNG or GIF under 5 MB.');
                return;
            }

            // For disk uploads, also resize to standard size
            console.log('Reading file for resizing...');
            var reader = new FileReader();
            reader.onload = function (e) {
                var blob = new Blob([e.target.result], { type: fileType });
                console.log('File loaded as blob, size:', blob.size, 'bytes');
                
                // Resize to standard cover size (600x600)
                resizeImageToStandard(blob, fileType, function(resizedBlob) {
                    console.log('File resized, uploading...');
                    uploadCoverProposal(track, token, resizedBlob, fileType);
                });
            };
            reader.onerror = function () {
                console.error('FileReader error');
                showToast('Could not read the file.');
            };
            reader.readAsArrayBuffer(file);
        });
        input.click();
    }

    function readImageFromClipboard(track, token) {
        // Try using the modern Clipboard API
        if (navigator.clipboard && navigator.clipboard.read) {
            navigator.clipboard.read().then(function (items) {
                for (var i = 0; i < items.length; i++) {
                    var item = items[i];
                    if (item.types.indexOf('image/png') >= 0) {
                        item.getType('image/png').then(function (blob) {
                            showImageEditor(blob, 'image/png', track, token);
                        }).catch(function () {
                            showToast('Could not read image from clipboard.');
                        });
                        return;
                    }
                    if (item.types.indexOf('image/jpeg') >= 0) {
                        item.getType('image/jpeg').then(function (blob) {
                            showImageEditor(blob, 'image/jpeg', track, token);
                        }).catch(function () {
                            showToast('Could not read image from clipboard.');
                        });
                        return;
                    }
                }
                showToast('No image found in clipboard. Please paste an image first.');
            }).catch(function () {
                showToast('Could not read from clipboard. Your browser may not support this feature.');
            });
        } else {
            showToast('Your browser does not support clipboard access.');
        }
    }

    function resizeImageToStandard(blob, mimeType, callback) {
        // Resize image to standard album cover size (600x600px) with good quality
        var STANDARD_SIZE = 600;
        var JPEG_QUALITY = 0.92;  // Good quality JPEG
        
        console.log('resizeImageToStandard called:', {
            original_blob_size: blob.size,
            blob_type: mimeType
        });
        
        var reader = new FileReader();
        reader.onload = function (e) {
            var img = new Image();
            img.onload = function () {
                console.log('Original image dimensions:', img.width, 'x', img.height);
                
                // Create canvas for resizing
                var resizeCanvas = document.createElement('canvas');
                resizeCanvas.width = STANDARD_SIZE;
                resizeCanvas.height = STANDARD_SIZE;
                
                var ctx = resizeCanvas.getContext('2d');
                
                // Fill with white background (for transparency support)
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, STANDARD_SIZE, STANDARD_SIZE);
                
                // Calculate dimensions to maintain aspect ratio and fill the square
                var scale = Math.max(STANDARD_SIZE / img.width, STANDARD_SIZE / img.height);
                var scaledWidth = img.width * scale;
                var scaledHeight = img.height * scale;
                
                // Center the image
                var x = (STANDARD_SIZE - scaledWidth) / 2;
                var y = (STANDARD_SIZE - scaledHeight) / 2;
                
                // Use high-quality interpolation
                ctx.imageSmoothingEnabled = true;
                ctx.imageSmoothingQuality = 'high';
                
                // Draw the image
                ctx.drawImage(img, x, y, scaledWidth, scaledHeight);
                
                // Convert canvas to blob with optimized quality
                var quality = mimeType === 'image/png' ? undefined : JPEG_QUALITY;
                resizeCanvas.toBlob(function (resizedBlob) {
                    if (!resizedBlob) {
                        console.error('Failed to resize image');
                        callback(blob);  // Fall back to original
                        return;
                    }
                    
                    console.log('Image resized successfully:', {
                        standard_size: STANDARD_SIZE + 'x' + STANDARD_SIZE,
                        original_size: blob.size + ' bytes',
                        resized_size: resizedBlob.size + ' bytes',
                        compression_ratio: ((1 - resizedBlob.size / blob.size) * 100).toFixed(1) + '%',
                        output_type: mimeType
                    });
                    
                    callback(resizedBlob);
                }, mimeType, quality);
            };
            img.onerror = function () {
                console.error('Failed to load image for resizing');
                callback(blob);  // Fall back to original
            };
            img.src = e.target.result;
        };
        reader.onerror = function () {
            console.error('Failed to read blob for resizing');
            callback(blob);  // Fall back to original
        };
        reader.readAsDataURL(blob);
    }

    function showImageEditor(blob, mimeType, track, token) {
        // Create modal overlay
        var overlay = document.createElement('div');
        overlay.className = 'image-editor-overlay';
        
        var modal = document.createElement('div');
        modal.className = 'image-editor-modal';
        modal.innerHTML = 
            '<div class="image-editor-header">' +
            '<h2>Edit Cover Image</h2>' +
            '<button type="button" class="image-editor-close" aria-label="Close">✕</button>' +
            '</div>' +
            '<div class="image-editor-container">' +
            '<div class="image-editor-preview"><canvas id="image-editor-canvas"></canvas><div class="image-editor-hint">Drag to move</div></div>' +
            '<div class="image-editor-controls">' +
            '<div class="editor-control-group">' +
            '<label for="editor-rotation">Rotation:</label>' +
            '<div class="rotation-buttons">' +
            '<button type="button" class="editor-btn" data-rotation="-90">↺ -90°</button>' +
            '<button type="button" class="editor-btn" data-rotation="90">↻ +90°</button>' +
            '</div>' +
            '</div>' +
            '<div class="editor-control-group">' +
            '<label for="editor-scale">Scale:</label>' +
            '<input type="range" id="editor-scale" min="0.5" max="3" step="0.1" value="1">' +
            '<span class="scale-value">100%</span>' +
            '</div>' +
            '<div class="editor-control-group">' +
            '<label>Position:</label>' +
            '<div class="position-buttons">' +
            '<button type="button" class="editor-btn" data-action="center">↺ Center Image</button>' +
            '</div>' +
            '</div>' +
            '<div class="editor-control-group">' +
            '<label>Crop to square:</label>' +
            '<button type="button" class="editor-btn editor-crop-btn" data-action="crop">📐 Crop to Square</button>' +
            '</div>' +
            '</div>' +
            '</div>' +
            '<div class="image-editor-actions">' +
            '<button type="button" class="editor-cancel-btn">Cancel</button>' +
            '<button type="button" class="editor-submit-btn">Upload</button>' +
            '</div>';
        
        overlay.appendChild(modal);
        document.body.appendChild(overlay);
        
        var canvas = modal.querySelector('#image-editor-canvas');
        var ctx = canvas.getContext('2d');
        var previewDiv = modal.querySelector('.image-editor-preview');
        var closeBtn = modal.querySelector('.image-editor-close');
        var cancelBtn = modal.querySelector('.editor-cancel-btn');
        var submitBtn = modal.querySelector('.editor-submit-btn');
        var scaleInput = modal.querySelector('#editor-scale');
        var scaleValue = modal.querySelector('.scale-value');
        var rotationBtns = modal.querySelectorAll('[data-rotation]');
        var cropBtn = modal.querySelector('[data-action="crop"]');
        var centerBtn = modal.querySelector('[data-action="center"]');
        
        // Set initial canvas size
        canvas.width = 400;
        canvas.height = 400;
        
        var imageState = {
            blob: blob,
            mimeType: mimeType,
            rotation: 0,
            scale: 1,
            cropToSquare: false,
            originalImage: null,
            offsetX: 0,
            offsetY: 0
        };
        
        var isDragging = false;
        var dragStartX = 0;
        var dragStartY = 0;
        var dragStartOffsetX = 0;
        var dragStartOffsetY = 0;
        
        // Load image
        var reader = new FileReader();
        reader.onload = function (e) {
            console.log('Image loaded from blob, size:', blob.size, 'type:', mimeType);
            var img = new Image();
            img.onload = function () {
                console.log('Image dimensions:', img.width, 'x', img.height);
                imageState.originalImage = img;
                drawImage();
            };
            img.onerror = function () {
                console.error('Failed to load image');
                showToast('Could not load the image. Please try another file.');
            };
            img.src = e.target.result;
        };
        reader.onerror = function () {
            console.error('Failed to read blob');
            showToast('Could not read the image file.');
        };
        reader.readAsDataURL(blob);
        
        var MAX_PREVIEW = 600;

        // Canvas size is fixed by the output shape (square crop or the rotated image aspect);
        // the Scale slider changes the image inside the canvas, not the canvas itself, so the
        // zoom is actually visible while the canvas keeps its CSS-fitted size.
        function previewCanvasSize(img) {
            var rotated = Math.abs(imageState.rotation % 180) === 90;
            var width = rotated ? img.height : img.width;
            var height = rotated ? img.width : img.height;
            if (imageState.cropToSquare) {
                return { width: MAX_PREVIEW, height: MAX_PREVIEW, rotated: rotated, imageWidth: width, imageHeight: height };
            }
            var fit = MAX_PREVIEW / Math.max(width, height);
            return {
                width: Math.max(100, Math.round(width * fit)),
                height: Math.max(100, Math.round(height * fit)),
                rotated: rotated,
                imageWidth: width,
                imageHeight: height
            };
        }

        function drawImage() {
            var img = imageState.originalImage;
            if (!img) {
                console.warn('No image to draw');
                return;
            }

            var layout = previewCanvasSize(img);
            var canvasW = layout.width;
            var canvasH = layout.height;
            if (canvas.width !== canvasW || canvas.height !== canvasH) {
                canvas.width = canvasW;
                canvas.height = canvasH;
            }

            var baseScale = imageState.cropToSquare
                ? Math.max(canvasW / layout.imageWidth, canvasH / layout.imageHeight)
                : Math.min(canvasW / layout.imageWidth, canvasH / layout.imageHeight);
            var scale = baseScale * imageState.scale;
            var width = img.width * scale;
            var height = img.height * scale;
            var footWidth = layout.rotated ? height : width;
            var footHeight = layout.rotated ? width : height;
            var limitX = Math.abs(footWidth - canvasW) / 2;
            var limitY = Math.abs(footHeight - canvasH) / 2;
            imageState.offsetX = Math.min(limitX, Math.max(-limitX, imageState.offsetX));
            imageState.offsetY = Math.min(limitY, Math.max(-limitY, imageState.offsetY));

            console.log('Drawing image on canvas:', canvasW, 'x', canvasH, 'scale:', imageState.scale);

            // Fill with black background
            ctx.fillStyle = '#000';
            ctx.fillRect(0, 0, canvasW, canvasH);

            // Draw image
            ctx.save();
            ctx.translate(canvasW / 2 + imageState.offsetX, canvasH / 2 + imageState.offsetY);
            ctx.rotate((imageState.rotation * Math.PI) / 180);
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(img, -width / 2, -height / 2, width, height);
            ctx.restore();
        }
        
        function closeEditor() {
            overlay.remove();
        }
        
        // Mouse drag handling
        canvas.addEventListener('mousedown', function (e) {
            isDragging = true;
            dragStartX = e.clientX;
            dragStartY = e.clientY;
            dragStartOffsetX = imageState.offsetX;
            dragStartOffsetY = imageState.offsetY;
            previewDiv.classList.add('is-dragging');
        });
        
        document.addEventListener('mousemove', function (e) {
            if (!isDragging) return;
            
            var rect = canvas.getBoundingClientRect();
            var ratio = rect.width ? canvas.width / rect.width : 1;
            var deltaX = (e.clientX - dragStartX) * ratio;
            var deltaY = (e.clientY - dragStartY) * ratio;
            
            imageState.offsetX = dragStartOffsetX + deltaX;
            imageState.offsetY = dragStartOffsetY + deltaY;
            drawImage();
        });
        
        document.addEventListener('mouseup', function () {
            isDragging = false;
            previewDiv.classList.remove('is-dragging');
        });
        
        // Touch drag handling (for mobile)
        canvas.addEventListener('touchstart', function (e) {
            if (e.touches.length === 1) {
                isDragging = true;
                dragStartX = e.touches[0].clientX;
                dragStartY = e.touches[0].clientY;
                dragStartOffsetX = imageState.offsetX;
                dragStartOffsetY = imageState.offsetY;
                previewDiv.classList.add('is-dragging');
            }
        });
        
        document.addEventListener('touchmove', function (e) {
            if (!isDragging || e.touches.length !== 1) return;
            
            var rect = canvas.getBoundingClientRect();
            var ratio = rect.width ? canvas.width / rect.width : 1;
            var deltaX = (e.touches[0].clientX - dragStartX) * ratio;
            var deltaY = (e.touches[0].clientY - dragStartY) * ratio;
            
            imageState.offsetX = dragStartOffsetX + deltaX;
            imageState.offsetY = dragStartOffsetY + deltaY;
            drawImage();
        });
        
        document.addEventListener('touchend', function () {
            isDragging = false;
            previewDiv.classList.remove('is-dragging');
        });
        
        closeBtn.addEventListener('click', closeEditor);
        cancelBtn.addEventListener('click', closeEditor);
        
        scaleInput.addEventListener('input', function () {
            imageState.scale = parseFloat(this.value);
            scaleValue.textContent = Math.round(imageState.scale * 100) + '%';
            drawImage();
        });
        
        rotationBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var rotation = parseInt(this.getAttribute('data-rotation'));
                imageState.rotation = (imageState.rotation + rotation) % 360;
                drawImage();
            });
        });
        
        centerBtn.addEventListener('click', function () {
            imageState.offsetX = 0;
            imageState.offsetY = 0;
            drawImage();
        });
        
        cropBtn.addEventListener('click', function () {
            imageState.cropToSquare = !imageState.cropToSquare;
            cropBtn.classList.toggle('is-active', imageState.cropToSquare);
            drawImage();
        });
        
        submitBtn.addEventListener('click', function () {
            var mime = imageState.mimeType || 'image/jpeg';
            var quality = mime === 'image/png' ? undefined : 0.95;
            
            canvas.toBlob(function (resultBlob) {
                if (!resultBlob) {
                    console.error('canvas.toBlob failed: returned null');
                    showToast('Failed to process the image. Please try again.');
                    return;
                }
                console.log('Generated blob from canvas:', resultBlob.size, 'bytes, type:', resultBlob.type);
                
                // Resize to standard cover size (600x600) for consistent quality
                resizeImageToStandard(resultBlob, mime, function(resizedBlob) {
                    console.log('Resized blob:', resizedBlob.size, 'bytes, type:', resizedBlob.type);
                    closeEditor();
                    uploadCoverProposal(track, token, resizedBlob, mime);
                });
            }, mime, quality);
        });
        
        // Close on overlay click
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                closeEditor();
            }
        });
    }

    function readBlobAsArrayBuffer(blob, mimeType, callback) {
        var reader = new FileReader();
        reader.onload = function () {
            callback(reader.result, mimeType);
        };
        reader.onerror = function () {
            callback(null, null);
        };
        reader.readAsArrayBuffer(blob);
    }

    function uploadCoverProposal(track, token, imageData, mimeType) {
        console.log('uploadCoverProposal called:', {
            track: track,
            track_length: track ? track.length : 0,
            track_encoded: track ? encodeURIComponent(track) : 'NO_TRACK',
            token: token ? token.substring(0, 50) + '... (length: ' + token.length + ')' : 'EMPTY!',
        });
        
        if (!token) {
            console.error('No token provided to uploadCoverProposal!');
            showToast('You must be signed in to propose a cover. Please sign in and try again.');
            return;
        }
        
        var formData = new FormData();
        formData.append('track', track);
        
        var blob;
        var filename = 'cover.' + (mimeType === 'image/png' ? 'png' : mimeType === 'image/gif' ? 'gif' : 'jpg');
        
        // Handle both Blob and ArrayBuffer
        if (imageData instanceof Blob) {
            blob = imageData;
        } else if (imageData instanceof ArrayBuffer) {
            blob = new Blob([new Uint8Array(imageData)], { type: mimeType || 'image/jpeg' });
        } else {
            console.error('Invalid image data type:', typeof imageData);
            showToast('Invalid image data.');
            return;
        }
        
        console.log('uploadCoverProposal: Preparing to upload', {
            track: track,
            blob_size: blob.size,
            blob_type: blob.type,
            filename: filename,
            mime_type: mimeType
        });
        
        formData.append('cover', blob, filename);

        if (blob.size > 5242880) {
            showToast('Image is too large. Use a JPEG, PNG or GIF under 5 MB.');
            return;
        }

        showToast('Uploading cover proposal…');
        console.log('Sending POST request with Authorization header containing token');
        console.log('Form data contains track:', track);
        request('POST', rootUrl('track_cover_propose.php'), formData, {
            'Authorization': 'Bearer ' + token
        }, function (code, responseText) {
            var data = null;
            try { data = JSON.parse(responseText); } catch (error) { data = null; }
            
            console.log('Response code:', code, 'Response:', responseText);
            console.log('Response data:', data);
            
            if (code < 200 || code >= 300 || !data || !data.ok) {
                var error = data && data.error ? data.error : 'storage_unavailable';
                console.error('Upload error:', error, 'Full response:', data);
                console.error('Track that failed:', data && data.track ? data.track : 'NOT_RETURNED');
                
                if (error === 'authentication_required') {
                    // Session expired or invalid token
                    console.error('Authentication failed - session may have expired');
                    clearLogin();
                    showToast('Your session has expired. Please sign in again to propose a cover.');
                    // Redirect to login if on playlists page
                    if (currentPage === 'playlists') {
                        loadPlaylistsPage();
                    }
                } else if (error === 'track_not_found') {
                    console.error('Track not found on server! Track name: "' + track + '"');
                    console.error('This track may not be in the catalog. Check the track name: ' + track);
                    showToast('Track not found in catalog. The track name may be incorrect.');
                } else if (error === 'track_proposal_limit' || error === 'user_proposal_limit') {
                    showToast('Too many proposals. Please wait before submitting another.');
                } else if (error === 'storage_unavailable') {
                    showToast('Server storage is unavailable. Please try again later.');
                } else if (error === 'cover_upload_failed') {
                    showToast('Failed to upload the cover file. Please try again.');
                } else if (error === 'cover_type_invalid') {
                    showToast('Invalid image format. Please use JPEG, PNG or GIF.');
                } else {
                    showToast('The cover proposal could not be submitted. Please try again.');
                }
                return;
            }
            
            showToast('Thank you! Your cover proposal has been submitted for review by administrators.');
        });
    }

    function resolvePlaylistId(token, playlistName, callback) {
        requestJson('GET', apiRoute('playlists'), null, token, function (status, data) {
            if (status < 200 || status >= 300 || !data || !data.playlists) {
                callback(new Error('Could not load playlists.'));
                return;
            }

            if (!playlistName) {
                var defaultId = data.default_id || '';
                if (!defaultId) {
                    for (var i = 0; i < data.playlists.length; i++) {
                        if (data.playlists[i].is_default) {
                            defaultId = data.playlists[i].id;
                            break;
                        }
                    }
                }
                callback(defaultId ? null : new Error('Default playlist is missing.'), defaultId);
                return;
            }

            var normalizedName = playlistName.trim().toLowerCase();
            for (var playlistIndex = 0; playlistIndex < data.playlists.length; playlistIndex++) {
                if (String(data.playlists[playlistIndex].name || '').trim().toLowerCase() === normalizedName) {
                    callback(null, data.playlists[playlistIndex].id);
                    return;
                }
            }

            requestJson('POST', apiRoute('playlists/create'),
                JSON.stringify({ name: playlistName }), token, function (createStatus, createData) {
                    if (createStatus >= 200 && createStatus < 300 && createData && createData.id) {
                        callback(null, createData.id);
                        return;
                    }
                    if (createStatus !== 409) {
                        callback(new Error('Could not create the ' + playlistName + ' playlist.'));
                        return;
                    }
                    requestJson('GET', apiRoute('playlists'), null, token, function (refreshStatus, refreshedData) {
                        if (refreshStatus >= 200 && refreshStatus < 300 &&
                                refreshedData && refreshedData.playlists) {
                            for (var refreshedIndex = 0; refreshedIndex < refreshedData.playlists.length; refreshedIndex++) {
                                if (String(refreshedData.playlists[refreshedIndex].name || '')
                                        .trim().toLowerCase() === normalizedName) {
                                    callback(null, refreshedData.playlists[refreshedIndex].id);
                                    return;
                                }
                            }
                        }
                        callback(new Error('Could not find the ' + playlistName + ' playlist.'));
                    });
                });
        });
    }

    function confirmTrackSaved(catalogTrack, playlistId, token, callback) {
        requestJson('GET', apiRoute('playlists/get', 'id=' + encodeURIComponent(playlistId)),
            null, token, function (tracksStatus, tracksData) {
                if (tracksStatus < 200 || tracksStatus >= 300 || !tracksData || !tracksData.tracks) {
                    callback(new Error('Could not verify the saved mix.'));
                    return;
                }
                var order = [catalogTrack.external_id];
                var found = false;
                for (var trackIndex = 0; trackIndex < tracksData.tracks.length; trackIndex++) {
                    var savedTrack = tracksData.tracks[trackIndex];
                    if (savedTrack.external_id === catalogTrack.external_id) {
                        found = true;
                    } else {
                        order.push(savedTrack.external_id);
                    }
                }
                if (!found) {
                    callback(new Error('Saved mix is missing from the playlist.'));
                    return;
                }
                requestJson('PUT', apiRoute('playlists/reorder', 'id=' + encodeURIComponent(playlistId)),
                    JSON.stringify({ order: order }), token, function (reorderStatus, reorderData) {
                        if (reorderStatus < 200 || reorderStatus >= 300 || !reorderData || !reorderData.ok) {
                            callback(new Error('Could not move the saved mix to the top.'));
                            return;
                        }
                        callback(null, playlistId);
                    });
            });
    }

    function normalizeCatalogName(value) {
        return String(value || '')
            .replace(/\.mp3$/i, '')
            .replace(/\s+/g, ' ')
            .replace(/\s*-\s*/g, '-')
            .trim()
            .toLowerCase();
    }

    function resolveCatalogTrack(track, token, callback) {
        var requestedName = normalizeCatalogName(track);
        var artistName = requestedName.split('-')[0].trim();
        var query = artistName.length > 1 ? artistName : requestedName;
        if (!requestedName || !query) {
            callback(new Error('Track name is empty.'));
            return;
        }

        requestJson('GET', apiRoute('catalog/search', 'q=' + encodeURIComponent(query) + '&limit=100'),
            null, token, function (status, data) {
                if (status < 200 || status >= 300 || !data || !data.results) {
                    callback(new Error('Could not search the music catalog.'));
                    return;
                }
                for (var i = 0; i < data.results.length; i++) {
                    if (normalizeCatalogName(data.results[i].name) === requestedName) {
                        if (data.results[i].external_id) {
                            callback(null, {
                                external_id: data.results[i].external_id,
                                name: data.results[i].name
                            });
                        } else {
                            callback(new Error('Catalog entry has no identifier.'));
                        }
                        return;
                    }
                }
                callback(new Error('Track was not found in the music catalog.'));
            });
    }

    function showToast(message) {
        var toast = document.getElementById('site-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'site-toast';
            toast.className = 'site-toast';
            toast.setAttribute('role', 'status');
            document.body.appendChild(toast);
        }
        toast.textContent = message;
        toast.className = 'site-toast is-visible';
        clearTimeout(toast._hideTimer);
        toast._hideTimer = setTimeout(function () {
            toast.className = 'site-toast';
        }, 3200);
    }

    function playAudio(url, title) {
        if (!window.LRadioPlayer || !url) {
            showToast('The audio player is not available.');
            return;
        }
        window.LRadioPlayer.playUrl(url, title || 'LUGA RADIO Mix');
        showToast('Now playing: ' + (title || 'LUGA RADIO Mix'));
    }

    function renderPodcastWaveformMarkup(podcast) {
        var seed = 0;
        var bars = '';
        var i;
        for (i = 0; i < podcast.url.length; i++) {
            seed = (seed * 31 + podcast.url.charCodeAt(i)) >>> 0;
        }
        for (i = 0; i < 96; i++) {
            seed = (seed * 1664525 + 1013904223) >>> 0;
            bars += '<span style="height:' + (12 + seed % 89) + '%"></span>';
        }
        return '<div class="podcast-wave-bars" aria-hidden="true">' + bars + '</div>' +
            (podcast.waveform ? '<img class="podcast-wave-image" src="' + escapeHtml(podcast.waveform) +
                '" alt="">' : '');
    }

    function renderPodcastPlayerMarkup(podcast) {
        return '<div class="podcast-player-heading"><img class="podcast-player-cover" src="' +
            escapeHtml(podcast.cover) + '" alt="" onerror="this.onerror=null;this.src=\'' +
            rootUrl('img/shows/noshow2.jpg') + '\'"><div class="podcast-player-title"><p class="eyebrow">NOW PLAYING</p><h2>' +
            escapeHtml(podcast.title) + '</h2><p>' + escapeHtml(podcast.artist) + '</p></div><div class="podcast-player-actions">' +
            (podcast.guest ? '' : '<button class="podcast-action-button" type="button" data-action="like-track" data-track="' +
            escapeHtml(podcast.track) + '" aria-label="Like mix" title="Like mix">♡</button><button class="podcast-action-button" type="button" data-action="add-track" data-track="' +
            escapeHtml(podcast.track) + '" data-playlist-name="MixShows" aria-label="Add mix to MixShows playlist" title="Add to MixShows">＋</button>') +
            (podcast.track ? shareButtonMarkup(podcast.sharePath || episodePath(podcast.track), podcast.title, 'podcast-action-button') : '') +
            (podcast.guest ? '' : '<a class="podcast-action-button podcast-download" href="' +
            escapeHtml(podcast.url) + '" download="' + escapeHtml(podcast.track || podcast.title) +
            '" aria-label="Download mix" title="Download mix"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg></a>') +
            '<button class="podcast-player-toggle" type="button" data-action="toggle-podcast-playback" aria-label="Pause mix" aria-pressed="true">Ⅱ</button></div></div>' +
            '<div class="podcast-player-timeline"><div class="podcast-waveform">' + renderPodcastWaveformMarkup(podcast) +
            '<span class="podcast-wave-progress" aria-hidden="true"></span><input class="podcast-seek" type="range" min="0" max="1000" step="1" value="0" aria-label="Seek through mix" disabled></div>' +
            '<div class="podcast-player-times"><span class="podcast-current-time">0:00</span><span class="podcast-duration">--:--</span></div></div>';
    }

    function updatePodcastPlayer() {
        var player = document.getElementById('podcast-inline-player');
        var audio = document.getElementById('radio-audio');
        if (!player || !activePodcast || !audio) {
            return;
        }
        var matchesPodcast = window.LRadioPlayer && !window.LRadioPlayer.isRadioSource() &&
            audio.src === new URL(activePodcast.url, window.location.href).href;
        var duration = matchesPodcast ? audio.duration : NaN;
        var hasDuration = isFinite(duration) && duration > 0;
        var currentSeconds = matchesPodcast ? audio.currentTime : 0;
        var progress = hasDuration ? Math.max(0, Math.min(1, currentSeconds / duration)) : 0;
        var seek = player.querySelector('.podcast-seek');
        var waveform = player.querySelector('.podcast-waveform');
        var waveformProgress = player.querySelector('.podcast-wave-progress');
        var currentTime = player.querySelector('.podcast-current-time');
        var durationLabel = player.querySelector('.podcast-duration');
        var toggle = player.querySelector('.podcast-player-toggle');
        if (seek) {
            seek.disabled = !hasDuration;
            seek.value = String(Math.round(progress * 1000));
        }
        if (waveform) {
            waveform.style.setProperty('--playback-progress', (progress * 100) + '%');
        }
        if (waveformProgress) {
            waveformProgress.style.width = (progress * 100) + '%';
        }
        if (currentTime) {
            currentTime.textContent = formatAudioClock(currentSeconds);
        }
        if (durationLabel) {
            durationLabel.textContent = hasDuration ? formatAudioClock(duration) : '--:--';
        }
        if (toggle) {
            var isPlaying = matchesPodcast && !audio.paused;
            toggle.textContent = isPlaying ? 'Ⅱ' : '▶';
            toggle.setAttribute('aria-label', isPlaying ? 'Pause mix' : 'Play mix');
            toggle.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');
        }
    }

    function formatAudioClock(seconds) {
        var value = isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
        var minutes = Math.floor(value / 60);
        var remainingSeconds = value % 60;
        return minutes + ':' + (remainingSeconds < 10 ? '0' : '') + remainingSeconds;
    }

    function wirePodcastWaveform(player) {
        var waveformImage = player.querySelector('.podcast-wave-image');
        if (waveformImage) {
            waveformImage.onload = function () {
                waveformImage.parentNode.classList.add('has-image');
            };
            waveformImage.onerror = function () {
                if (!waveformImage.parentNode.querySelector('.podcast-wave-bars')) {
                    waveformImage.insertAdjacentHTML('beforebegin',
                        renderPodcastWaveformMarkup({ url: waveformImage.src, waveform: '' }));
                }
                waveformImage.hidden = true;
                waveformImage.parentNode.classList.remove('has-image');
            };
            if (waveformImage.complete) {
                if (waveformImage.naturalWidth > 0) {
                    waveformImage.parentNode.classList.add('has-image');
                } else {
                    waveformImage.hidden = true;
                }
            }
        }
    }

    function playPodcast(element) {
        var url = element.getAttribute('data-url');
        var audio = document.getElementById('radio-audio');
        var player = document.getElementById('podcast-inline-player');
        if (!url || !player) {
            showToast('The podcast player is not available.');
            return;
        }
        var samePodcast = activePodcast && activePodcast.url === url &&
            window.LRadioPlayer && !window.LRadioPlayer.isRadioSource();
        activePodcast = {
            url: url,
            title: element.getAttribute('data-title') || 'LUGA RADIO Mix',
            artist: element.getAttribute('data-artist') || 'LUGA RADIO',
            cover: element.getAttribute('data-cover') || rootUrl('assets/img/lugaradio_white.jpg'),
            track: element.getAttribute('data-track') || '',
            waveform: element.getAttribute('data-waveform') || ''
        };
        if (element.hasAttribute('data-track-play')) {
            activePodcast.waveform = playlistWaveUrl({ name: activePodcast.track, style: element.getAttribute('data-style') || '' });
            activePodcast.sharePath = trackPath(activePodcast.track);
        }
        player.innerHTML = renderPodcastPlayerMarkup(activePodcast);
        wirePodcastWaveform(player);
        player.hidden = false;
        if (trackMarkerRenderer) {
            trackMarkerRenderer();
        }
        updatePodcastPlayer();
        var playerPosition = player.getBoundingClientRect();
        if (playerPosition.top < 0 || playerPosition.bottom > window.innerHeight) {
            player.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (audio && samePodcast) {
            if (audio.paused) {
                var resume = audio.play();
                if (resume && typeof resume.then === 'function') {
                    resume.then(null, function () {
                        showToast('The mix could not be played. Please try again.');
                    });
                }
            } else {
                audio.pause();
            }
            updatePodcastPlayer();
            return;
        }
        playAudio(url, activePodcast.title);
        updatePodcastPlayer();
    }

    function togglePodcastPlayback() {
        var audio = document.getElementById('radio-audio');
        if (!audio || !activePodcast || !window.LRadioPlayer) {
            showToast('Select a mix first.');
            return;
        }
        if (window.LRadioPlayer.isRadioSource() ||
                audio.currentSrc !== new URL(activePodcast.url, window.location.href).href) {
            playAudio(activePodcast.url, activePodcast.title);
            return;
        }
        if (audio.paused) {
            var resume = audio.play();
            if (resume && typeof resume.then === 'function') {
                resume.then(null, function () {
                    showToast('The mix could not be played. Please try again.');
                });
            }
        } else {
            audio.pause();
        }
        updatePodcastPlayer();
    }

    function submitLogin(form) {
        var username = form.elements.username.value.trim();
        var password = form.elements.password.value;
        var status = document.getElementById('login-status');
        if (status) {
            status.textContent = 'Signing in…';
        }
        requestJson('POST', apiRoute('auth/login'), JSON.stringify({ username: username, password: password }), '', function (code, data) {
            if (code >= 200 && code < 300 && data && data.token) {
                if (!saveLogin(data, username)) {
                    if (status) {
                        status.textContent = 'This browser could not store your sign-in. Enable local storage and try again.';
                    }
                    return;
                }
                loadPage('index.php?page=main', 'main', true);
                showToast('Welcome back, ' + username + '.');
            } else {
                if (status) {
                    status.textContent = code === 401 ? 'The username or password was not recognized.' : 'Sign-in is temporarily unavailable.';
                }
            }
        });
    }

    function submitRegistration(form) {
        var username = form.elements.username.value.trim();
        var email = form.elements.email.value.trim();
        var password = form.elements.password.value;
        var passwordConfirm = form.elements.password_confirm.value;
        var status = document.getElementById('registration-status');

        if (password !== passwordConfirm) {
            if (status) {
                status.textContent = 'The passwords do not match.';
            }
            return;
        }
        if (status) {
            status.textContent = 'Creating your account…';
        }

        requestJson('POST', rootUrl('register.php'), JSON.stringify({
            username: username,
            email: email,
            password: password
        }), '', function (code, data) {
            if (code !== 201 || !data || !data.ok) {
                var message = 'Registration is temporarily unavailable. Please try again.';
                if (data && data.error === 'username_taken') {
                    message = 'That username is already in use.';
                } else if (data && data.error === 'email_taken') {
                    message = 'An account with that email already exists.';
                } else if (data && data.error === 'invalid_username') {
                    message = 'Use 3–30 letters, numbers or underscores for your username.';
                } else if (data && data.error === 'invalid_email') {
                    message = 'Enter a valid email address.';
                } else if (data && data.error === 'invalid_password') {
                    message = 'Choose a password with at least 8 characters.';
                }
                if (status) {
                    status.textContent = message;
                }
                return;
            }

            requestJson('POST', apiRoute('auth/login'), JSON.stringify({
                username: username,
                password: password
            }), '', function (loginCode, loginData) {
                if (loginCode >= 200 && loginCode < 300 && loginData && loginData.token &&
                        saveLogin(loginData, username)) {
                    showToast('Your account has been created.');
                    loadPage('index.php?page=account', 'account', true);
                } else {
                    renderPlaylistLogin(document.getElementById('route-content'),
                        'Your account was created. Please sign in to continue.');
                }
            });
        });
    }

    function openPlaylistNameDialog(mode) {
        var dialog = document.getElementById('create-playlist-dialog');
        var form = document.getElementById('create-playlist-form');
        var submitButton = form.querySelector('button[type="submit"]');
        if (!submitButton.disabled) {
            var renaming = mode !== 'create';
            form.dataset.mode = mode;
            form.dataset.playlistId = renaming ? playlistView.id : '';
            form.dataset.originalName = renaming ? playlistView.name : '';
            document.getElementById('create-playlist-title').textContent = renaming ? 'Rename playlist' : 'New playlist';
            form.elements.name.value = form.dataset.originalName;
            form.querySelector('.form-status').textContent = '';
            submitButton.textContent = renaming ? 'Save name' : 'Create playlist';
        }
        dialog.showModal();
    }

    function savePlaylistName(form) {
        var name = form.elements.name.value.trim();
        var submitButton = form.querySelector('button[type="submit"]');
        var message = form.querySelector('.form-status');
        if (submitButton.disabled) {
            return;
        }
        if (!name) {
            message.textContent = 'Enter a playlist name.';
            form.elements.name.focus();
            return;
        }
        var token = getToken();
        var page = currentPage;
        var renameDefault = form.dataset.mode === 'rename-default';
        var renamePlaylist = form.dataset.mode === 'rename';
        var renaming = renameDefault || renamePlaylist;
        var playlistId = form.dataset.playlistId;
        if (renaming && name === form.dataset.originalName) {
            form.parentNode.close();
            return;
        }
        if (renamePlaylist && /^(default|mixshows)$/i.test(name)) {
            message.textContent = 'The names default and MixShows are reserved.';
            form.elements.name.focus();
            return;
        }
        if (renamePlaylist && /[|\x00-\x1f\x7f]/.test(name)) {
            message.textContent = 'The name cannot contain a vertical bar or control characters.';
            form.elements.name.focus();
            return;
        }
        var url = renameDefault ? defaultPlaylistNameUrl() : apiRoute(renamePlaylist ? 'playlists/rename' : 'playlists/create',
            renamePlaylist ? 'id=' + encodeURIComponent(playlistId) : '');
        submitButton.disabled = true;
        message.textContent = '';
        requestJson('POST', url, JSON.stringify({ name: name }), token, function (status, data) {
            submitButton.disabled = false;
            if (currentPage !== page || document.getElementById('create-playlist-form') !== form || getToken() !== token) {
                return;
            }
            if (status >= 200 && status < 300 && data && (renaming ? data.ok : data.id)) {
                document.getElementById('create-playlist-dialog').close();
                showToast(renaming ? 'Playlist renamed.' : 'Playlist created.');
                if (page === 'playlist' && !renaming) {
                    loadPage(rootUrl('index.php?page=playlists&id=' + encodeURIComponent(data.id)), 'playlists', true);
                } else {
                    loadPlaylistsPage(renaming ? playlistId : data.id);
                }
            } else {
                message.textContent = status === 409 && !renameDefault ? 'A playlist with that name already exists.' :
                    (renaming ? 'Could not save the playlist name.' : 'Could not create the playlist.');
            }
        });
    }

    function sendChat(form) {
        syncChatMessageValue(form);
        var message = form.elements.message.value.trim();
        var username = localStorage.getItem('lradio_user') || '';
        if (!message) {
            return;
        }
        if (message.length > 300) {
            showToast('Chat messages must be 300 characters or fewer.');
            return;
        }
        if (!getToken() || !username) {
            showToast('Please log in or register to send a message.');
            configureHomeChat();
            return;
        }
        var now = new Date();
        var time = ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2) + ':' + ('0' + now.getSeconds()).slice(-2);
        var url = legacyUrl('add_message.php?user=' + encodeURIComponent(username) + '&time=' + encodeURIComponent(time) + '&msg=' + encodeURIComponent(message));
        var button = form.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
        }
        request('GET', url, null, null, function (status) {
            if (button) {
                button.disabled = false;
            }
            if (status >= 200 && status < 300) {
                form.reset();
                var editor = form.querySelector('.chat-editor');
                if (editor) {
                    editor.innerHTML = '';
                }
                syncChatMessageValue(form);
                refreshChat();
            } else {
                showToast('The message could not be sent. Please wait a moment and try again.');
            }
        });
    }

    function closeTrackActionMenu(restoreFocus) {
        var open = document.querySelector('.track-actions-toggle[aria-expanded="true"]');
        if (!open) {
            return false;
        }
        open.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            open.focus();
        }
        return true;
    }

    function handleAction(element) {
        var action = element.getAttribute('data-action');
        if (action === 'track-actions-menu') {
            var wasOpen = element.getAttribute('aria-expanded') === 'true';
            closeTrackActionMenu(false);
            if (!wasOpen) {
                element.setAttribute('aria-expanded', 'true');
            }
        } else if (action === 'battle-vote') {
            voteBattle(element);
        } else if (action === 'track-battle-vote') {
            voteTrackBattle(element);
        } else if (action === 'detail-back') {
            var detailBackUrl = new URL(element.getAttribute('href') || rootUrl('index.php?page=podcasts'), window.location.href);
            var detailBackPage = detailBackUrl.searchParams.get('page') || 'main';
            loadPage(detailBackUrl.href, detailBackPage, true);
        } else if (action === 'track-back') {
            var historyState = window.history.state;
            if (historyState && historyState.returnUrl) {
                window.history.back();
            } else {
                loadPage(element.getAttribute('href') || rootUrl('index.php'), 'main', true);
            }
        } else if (action === 'battle-history-page') {
            var historyRoot = document.getElementById('route-content');
            loadBattleHistory(historyRoot, parseInt(element.getAttribute('data-page-number'), 10) || 1);
        } else if (action === 'nomination-select') {
            selectNominationTrack(element);
        } else if (action === 'nomination-discover') {
            var discoveryForm = element.closest('[data-nomination-form]');
            if (discoveryForm) {
                var discoveryInput = discoveryForm.querySelector('#battle-nomination-search');
                discoveryInput.value = '';
                searchNominationTracks(discoveryInput, true);
            }
        } else if (action === 'nomination-change') {
            var nominationForm = element.closest('[data-nomination-form]');
            if (nominationForm) {
                nominationForm._nominationSelected = null;
                nominationForm.querySelector('[data-nomination-selected]').hidden = true;
                nominationForm.querySelector('[data-nomination-submit]').disabled = true;
                nominationForm.querySelector('#battle-nomination-search').focus();
            }
        } else if (action === 'nomination-submit') {
            var submitForm = element.closest('[data-nomination-form]');
            if (submitForm) {
                submitTrackNomination(submitForm);
            }
        } else if (action === 'copy-battle-link') {
            copyText(element.getAttribute('data-url'), function (copied) {
                showToast(copied ? 'Battle link copied.' : 'Copy this link: ' + element.getAttribute('data-url'));
            });
        } else if (action === 'instagram-battle-story') {
            createInstagramBattleStory(element);
        } else if (action === 'admin-battle-edit') {
            editAdminBattle(element);
        } else if (action === 'admin-battle-generate') {
            generateAdminBattle();
        } else if (action === 'admin-battle-cancel') {
            updateAdminBattle(element, 'battle_cancel', 'Cancel this battle? Voting will close immediately.');
        } else if (action === 'admin-battle-activate') {
            updateAdminBattle(element, 'battle_activate', 'Activate this battle now?');
        } else if (action === 'admin-battle-delete') {
            updateAdminBattle(element, 'battle_delete', 'Permanently delete this battle and its votes? Any Top 40 bonus already credited will remain.');
        } else if (action === 'admin-battle-reset') {
            openAdminSection('track_battles');
        } else if (action === 'admin-nomination-approve') {
            updateAdminNomination(element, 'nomination_approve');
        } else if (action === 'admin-nomination-status') {
            updateAdminNomination(element, 'nomination_status', element.getAttribute('data-status'));
        } else if (action === 'admin-nomination-delete') {
            deleteAdminNomination(element);
        } else if (action === 'admin-nomination-use') {
            prefillBattleFromNomination(element);
        } else if (action === 'about-contact') {
            showAboutContactForm();
        } else if (action === 'google-signin-unconfigured') {
            showGoogleSignInStatus('Google sign-in is not configured yet. Set GOOGLE_CLIENT_ID on the server to enable it.', true);
        } else if (action === 'show-register-form') {
            renderRegistrationForm(document.getElementById('route-content'), '');
        } else if (action === 'show-sign-in-form') {
            renderPlaylistLogin(document.getElementById('route-content'), '');
        } else if (action === 'like-track') {
            likeTrack(element.getAttribute('data-track'));
        } else if (action === 'dislike-track') {
            dislikeTrack(element.getAttribute('data-track'), element);
        } else if (action === 'dislike-current') {
            if (currentTrack) {
                dislikeTrack(currentTrack.catalogName || currentTrack.name, element);
            } else {
                showToast('Track information is not available yet.');
            }
        } else if (action === 'like-episode') {
            likeEpisode(element);
        } else if (action === 'add-track') {
            addTrackToPlaylist(element.getAttribute('data-track'), element.getAttribute('data-playlist-name') || '');
        } else if (action === 'propose-cover') {
            proposeCover(element.getAttribute('data-track'), element);
        } else if (action === 'like-current') {
            if (currentTrack) {
                likeTrack(currentTrack.catalogName || currentTrack.name);
            } else {
                showToast('Track information is not available yet.');
            }
        } else if (action === 'add-current') {
            if (currentTrack) {
                addTrackToPlaylist(currentTrack.catalogName || currentTrack.name);
            } else {
                showToast('Track information is not available yet.');
            }
        } else if (action === 'propose-cover-current') {
            if (currentTrack) {
                proposeCover(currentTrack.catalogName || currentTrack.name, element);
            } else {
                showToast('Track information is not available yet.');
            }
        } else if (action === 'share') {
            shareItem(element.getAttribute('data-share-url'), element.getAttribute('data-share-title') || 'LUGA RADIO',
                element.getAttribute('data-share-text') || '', element.getAttribute('data-share-image') || '',
                { kind: element.getAttribute('data-share-kind') || '', id: element.getAttribute('data-share-id') || '',
                    rank: element.getAttribute('data-share-rank') || '', artist: element.getAttribute('data-share-artist') || '',
                    schedule: (element.getAttribute('data-share-schedule') || '').split('|').filter(function (line) { return line !== ''; }) });
        } else if (action === 'share-current') {
            if (currentTrack) {
                var currentName = currentTrack.catalogName || currentTrack.name;
                shareItem(absoluteUrl(trackPath(currentName)), currentName.replace(/\.mp3$/i, ''),
                    'Listen to ' + currentName.replace(/\.mp3$/i, '') + ' on LUGA RADIO');
            } else {
                showToast('Track information is not available yet.');
            }
        } else if (action === 'comments-current') {
            if (currentTrack) {
                var commentsName = currentTrack.catalogName || currentTrack.name;
                var isMix = currentTrack.category === 'MIXSHOW';
                loadPage(isMix ? episodePath(commentsName) : trackPath(commentsName), isMix ? 'episode' : 'track', true);
            } else {
                showToast('Track information is not available yet.');
            }
        } else if (action === 'play-audio') {
            playAudio(element.getAttribute('data-url'), element.getAttribute('data-title'));
        } else if (action === 'play-chart-audio') {
            playChartAudio(element);
        } else if (action === 'play-podcast') {
            if (element.hasAttribute('data-nomination-preview')) {
                var previewForm = element.closest('[data-nomination-form]');
                if (previewForm) {
                    previewForm._nominationPreviewUrl = element.getAttribute('data-url') || '';
                    previewForm.querySelector('#battle-nomination-results').hidden = true;
                    previewForm.querySelector('#battle-nomination-search').setAttribute('aria-expanded', 'false');
                }
            }
            playPodcast(element);
        } else if (action === 'toggle-podcast-playback') {
            togglePodcastPlayback();
        } else if (action === 'schedule-day') {
            selectedScheduleDay = parseInt(element.getAttribute('data-day'), 10);
            loadSchedulePage();
        } else if (action === 'schedule-zone') {
            setScheduleZone(element.getAttribute('data-zone'));
        } else if (action === 'show-ics') {
            downloadShowEvent(element);
        } else if (action === 'schedule-ics-day') {
            downloadDayEvents(element);
        } else if (action === 'show-create-playlist') {
            openPlaylistNameDialog('create');
        } else if (action === 'rename-default-playlist') {
            openPlaylistNameDialog('rename-default');
        } else if (action === 'rename-playlist') {
            openPlaylistNameDialog('rename');
        } else if (action === 'close-create-playlist') {
            document.getElementById('create-playlist-dialog').close();
        } else if (action === 'playlist-add') {
            if (element.getAttribute('data-catalog') === 'mixes') {
                addTrackToPlaylist(element.getAttribute('data-name'), 'MixShows');
                return;
            }
            if (element.disabled) {
                return;
            }
            var search = element.closest('.playlist-search');
            var currentDetail = document.getElementById('playlist-detail');
            var playlistId = search ? search.getAttribute('data-playlist-id') : '';
            if (!playlistId) {
                showToast('Open a playlist first, then add a mix.');
            } else {
                var token = getToken();
                element.disabled = true;
                requestJson('POST', apiRoute('playlists/add_track', 'id=' + encodeURIComponent(playlistId)), JSON.stringify({ external_id: element.getAttribute('data-external') }), token, function (status) {
                    if (getToken() !== token) {
                        return;
                    }
                    if (status >= 200 && status < 300) {
                        showToast('Mix added to playlist.');
                        element.textContent = 'Added';
                        if (currentDetail && document.getElementById('playlist-detail') === currentDetail &&
                                currentDetail.getAttribute('data-playlist-id') === playlistId) {
                            loadPlaylistDetail(playlistId, currentDetail.getAttribute('data-playlist-name'));
                        } else {
                            refreshPlaylistPlayerTracks(playlistId, token);
                        }
                    } else {
                        element.disabled = false;
                        showToast(status === 409 ? 'This mix is already in the playlist.' : 'Could not add this mix.');
                    }
                });
            }
        } else if (action === 'remove-playlist-track') {
            removePlaylistTrack(element);
        } else if (action === 'playlist-play-all') {
            startPlaylistPlayer('');
        } else if (action === 'playlist-play') {
            startPlaylistPlayer(element.getAttribute('data-external'));
        } else if (action === 'playlist-open-player') {
            loadPage(playlistPlayerUrl(playlistPlayer.id), 'playlist', true);
        } else if (action === 'playlist-move-track') {
            openPlaylistMoveDialog(playlistPlayer, playlistPlayer.tracks[playlistPlayer.index]);
        } else if (action === 'playlist-move-row') {
            var source = currentPage === 'playlist' ? playlistPlayer : playlistView;
            var trackIndex = findPlaylistIndex(source.tracks, element.getAttribute('data-external'));
            openPlaylistMoveDialog(source, source.tracks[trackIndex]);
        } else if (action === 'close-playlist-move') {
            document.getElementById('playlist-move-dialog').close();
        } else if (action === 'playlist-prev') {
            playPreviousInPlaylist();
        } else if (action === 'playlist-next') {
            playNextInPlaylist();
        } else if (action === 'playlist-toggle') {
            togglePlaylistPlayback();
        } else if (action === 'playlist-shuffle') {
            togglePlaylistShuffle();
        } else if (action === 'delete-playlist') {
            deletePlaylist(element.getAttribute('data-playlist'));
        } else if (action === 'playlist-logout') {
            clearLogin();
            updateNavigation(currentPage);
            if (currentPage === 'account') {
                loadPage('index.php?page=playlists', 'playlists', true);
            } else {
                loadPlaylistsPage();
            }
            showToast('You have signed out.');
        } else if (action === 'show-avatar-file') {
            var uploadOptions = document.getElementById('avatar-upload-options');
            if (uploadOptions) {
                uploadOptions.hidden = false;
                var fileInput = document.getElementById('avatar-file');
                if (fileInput) {
                    fileInput.focus();
                }
            }
        } else if (action === 'save-avatar') {
            saveAvatarCrop();
        } else if (action === 'insert-chat-smiley') {
            insertChatSmiley(element);
        } else if (action === 'insert-chat-emoji') {
            insertChatEmoji(element);
        } else if (action === 'chat-media-toggle') {
            toggleChatMediaPane(element);
        } else if (action === 'chat-gif-search') {
            searchChatGifs(element);
        } else if (action === 'insert-chat-gif') {
            insertChatGif(element);
        } else if (action === 'reply-chat') {
            insertChatReply(element);
        } else if (action === 'account-delete-toggle') {
            toggleAccountDelete(element);
        } else if (action === 'password-recovery') {
            togglePasswordRecovery(element);
        } else if (action.indexOf('gdj-') === 0) {
            handleGuestAdminAction(action, element);
        } else if (action === 'admin-open') {
            var openGroup = element.closest ? element.closest('details') : null;
            if (openGroup) {
                openGroup.removeAttribute('open');
                openGroup.querySelector('summary').focus();
            }
            openAdminSection(element.getAttribute('data-admin-section'));
        } else if (action === 'admin-delete-schedule') {
            deleteAdminRecord('delete_schedule', element.getAttribute('data-index'));
        } else if (action === 'admin-geo-purge') {
            purgeAdminGeo(element);
        } else if (action === 'admin-track-sort') {
            sortAdminTracks(element);
        } else if (action === 'admin-track-page') {
            pageAdminTracks(element);
        } else if (action === 'admin-track-state') {
            toggleAdminTrack(element);
        } else if (action === 'mailer-fmt') {
            mailerFormat(element, element.getAttribute('data-fmt') || 'bold');
        } else if (action === 'mailer-link') {
            mailerLink(element);
        } else if (action === 'mailer-image') {
            mailerUploadImage(element);
        } else if (action === 'mailer-emoji') {
            mailerEmoji(element);
        } else if (action === 'mailer-preview') {
            mailerPreview(element);
        } else if (action === 'mailer-send') {
            sendMailer(element);
        } else if (action === 'mailer-test') {
            mailerTestSend(element);
        } else if (action === 'admin-delete-comment') {
            var commentRow = element.closest('.admin-chat-row');
            if (commentRow) {
                deleteAdminComment(commentRow);
            }
        } else if (action === 'admin-delete-chat') {
            deleteAdminRecord('delete_chat', element.getAttribute('data-index'));
        } else if (action === 'admin-edit-chat' || action === 'admin-cancel-chat') {
            var chatRow = element.closest('.admin-chat-row');
            if (chatRow) {
                var editing = action === 'admin-edit-chat';
                chatRow.classList.toggle('is-editing', editing);
                if (editing) {
                    chatRow.querySelector('textarea').focus();
                } else {
                    chatRow.reset();
                }
            }
        } else if (action === 'admin-delete-user') {
            deleteAdminUser(element.getAttribute('data-username'));
        }
    }

    function removePlaylistTrack(element) {
        var id = element.getAttribute('data-playlist');
        var externalId = element.getAttribute('data-external');
        var detail = document.getElementById('playlist-detail');
        var token = getToken();
        if (!id || !externalId || !token || element.disabled) {
            return;
        }
        element.disabled = true;
        requestJson('DELETE', apiRoute('playlists/remove_track', 'id=' + encodeURIComponent(id) + '&external_id=' + encodeURIComponent(externalId)), null, token, function (status) {
            if (getToken() !== token) {
                return;
            }
            if (status >= 200 && status < 300) {
                if (detail && document.getElementById('playlist-detail') === detail && detail.getAttribute('data-playlist-id') === id) {
                    loadPlaylistDetail(id, detail.getAttribute('data-playlist-name'));
                } else {
                    refreshPlaylistPlayerTracks(id, token);
                }
                showToast('Track removed.');
            } else {
                element.disabled = false;
                showToast('Could not remove this track.');
            }
        });
    }

    function deletePlaylist(id) {
        if (!window.confirm('Delete this playlist?')) {
            return;
        }
        var detail = document.getElementById('playlist-detail');
        requestJson('DELETE', apiRoute('playlists/delete', 'id=' + encodeURIComponent(id)), null, getToken(), function (status) {
            if (status >= 200 && status < 300) {
                if (detail && document.getElementById('playlist-detail') === detail) {
                    loadPlaylistsPage(detail.getAttribute('data-playlist-id'));
                }
                showToast('Playlist deleted.');
            } else {
                showToast('This playlist could not be deleted.');
            }
        });
    }

    document.addEventListener('click', function (event) {
        var clickTarget = event.target;
        if (clickTarget.closest && !clickTarget.closest('.track-actions-toggle')) {
            var trackActions = clickTarget.closest('.track-action-list');
            var trackAction = trackActions && clickTarget.closest('button');
            if (trackActions && !trackAction) {
                return;
            }
            closeTrackActionMenu(!!trackAction);
        }
        var playlistRow = playlistTrackRow(clickTarget);
        if (playlistRow) {
            if (event.detail === 0 || playlistClickSuppressedRow !== playlistRow) {
                startPlaylistPlayer(playlistRow.getAttribute('data-external'), true);
            }
            return;
        }
        var battleCard = clickTarget.closest ? clickTarget.closest('.battle-widget-compact .battle-card') : null;
        if (battleCard && !clickTarget.closest('a, button, input, textarea, select, [data-action]')) {
            if (event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                event.preventDefault();
                loadPage(battleCard.getAttribute('data-battle-href'), 'battle', true);
            }
            return;
        }
        if (clickTarget.closest && !clickTarget.closest('a, button, input, textarea, [data-action]')) {
            var linkedRow = clickTarget.closest('.track-row, .chart-row-main, .mixshow-episode-row, .episode-card');
            var rowLink = linkedRow ? linkedRow.querySelector('.track-page-link, .episode-title-link') : null;
            if (rowLink) {
                clickTarget = rowLink;
            }
        }
        var pageLink = findInternalPageLink(clickTarget);
        if (pageLink && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            if (currentPage === 'account' && pageLink.page === 'account' && clickTarget.closest('#global-account-menu')) {
                event.preventDefault();
                showAccountData();
                return;
            }
            var destination = new URL(pageLink.href, window.location.href);
            if (pageLink.page === 'episode' && currentPage !== 'episode') {
                destination.searchParams.set('return',
                    window.location.pathname + window.location.search + window.location.hash);
            }
            if (pageLink.page !== currentPage || destination.pathname !== window.location.pathname ||
                    destination.search !== window.location.search) {
                event.preventDefault();
                loadPage(destination.href, pageLink.page, true);
            }
            return;
        }

        var element = event.target;
        while (element && element !== document) {
            if (element.getAttribute && element.getAttribute('data-action')) {
                event.preventDefault();
                handleAction(element);
                return;
            }
            element = element.parentNode;
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && closeTrackActionMenu(true)) {
            event.preventDefault();
            return;
        }
        var nominationInput = event.target;
        if (nominationInput && nominationInput.id === 'battle-nomination-search') {
            var nominationList = nominationInput.form.querySelector('#battle-nomination-results');
            var options = nominationList.querySelectorAll('[data-action="nomination-select"]');
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (!options.length) {
                    return;
                }
                event.preventDefault();
                nominationList.hidden = false;
                options[event.key === 'ArrowDown' ? 0 : options.length - 1].focus();
                return;
            }
            if (event.key === 'Escape') {
                nominationList.hidden = true;
                nominationInput.setAttribute('aria-expanded', 'false');
                return;
            }
            if (event.key === 'Enter' && options.length) {
                event.preventDefault();
                selectNominationTrack(options[0]);
                return;
            }
        } else if (nominationInput && nominationInput.classList &&
                nominationInput.classList.contains('battle-nomination-result')) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                var sibling = event.key === 'ArrowDown' ? nominationInput.nextElementSibling : nominationInput.previousElementSibling;
                if (sibling) {
                    sibling.focus();
                } else {
                    nominationInput.form.querySelector('#battle-nomination-search').focus();
                }
                return;
            }
            if (event.key === 'Escape') {
                nominationInput.form.querySelector('#battle-nomination-results').hidden = true;
                nominationInput.form.querySelector('#battle-nomination-search').focus();
                return;
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                selectNominationTrack(nominationInput);
                return;
            }
        }
        if (event.key !== 'Enter') {
            return;
        }
        var battleCard = event.target.closest ? event.target.closest('.battle-widget-compact .battle-card') : null;
        if (battleCard && event.target === battleCard) {
            event.preventDefault();
            loadPage(battleCard.getAttribute('data-battle-href'), 'battle', true);
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form && form.hasAttribute && form.hasAttribute('data-nomination-form')) {
            event.preventDefault();
            if (event.submitter && event.submitter.hasAttribute('data-action') &&
                    event.submitter.getAttribute('data-action') === 'nomination-submit') {
                return;
            }
            submitTrackNomination(form);
            return;
        }
        if (form && form.hasAttribute && form.hasAttribute('data-battle-admin-form')) {
            event.preventDefault();
            submitBattleAdminForm(form);
            return;
        }
        if (form && form.hasAttribute && form.hasAttribute('data-comment-admin')) {
            event.preventDefault();
            submitAdminComment(form);
            return;
        }
        if (form && form.hasAttribute && form.hasAttribute('data-resident-description')) {
            event.preventDefault();
            submitResidentDescription(form);
            return;
        }
        if (form && form.id === 'guest-submit-form') {
            event.preventDefault();
            submitGuestMix(form);
            return;
        }
        if (form && form.hasAttribute && form.hasAttribute('data-admin-submit')) {
            event.preventDefault();
            submitAdminForm(form);
            return;
        }
        if (!form || !form.id) {
            return;
        }
        if (form.id === 'playlist-login-form') {
            event.preventDefault();
            submitLogin(form);
        } else if (form.id === 'registration-form') {
            event.preventDefault();
            submitRegistration(form);
        } else if (form.id === 'account-profile-form') {
            event.preventDefault();
            saveAccountProfile(form);
        } else if (form.id === 'account-delete-form') {
            event.preventDefault();
            deleteAccount(form);
        } else if (form.id === 'password-recovery-form') {
            event.preventDefault();
            submitPasswordRecovery(form);
        } else if (form.id === 'create-playlist-form') {
            event.preventDefault();
            savePlaylistName(form);
        } else if (form.id === 'playlist-move-form') {
            event.preventDefault();
            movePlaylistTrack(form, event.submitter);
        } else if (form.id === 'chat-form') {
            event.preventDefault();
            sendChat(form);
        } else if (form.id === 'live-mode-form') {
            event.preventDefault();
            saveAdminLiveMode(form);
        } else if (form.id === 'geo-password-form') {
            event.preventDefault();
            saveAdminGeoPassword(form);
        } else if (form.id === 'about-contact-form') {
            event.preventDefault();
            submitAboutContact(form);
        }
    });

    document.addEventListener('input', function (event) {
        if (event.target && event.target.classList && event.target.classList.contains('podcast-seek')) {
            var audio = document.getElementById('radio-audio');
            if (audio && activePodcast && isFinite(audio.duration) && audio.duration > 0) {
                audio.currentTime = (parseInt(event.target.value, 10) / 1000) * audio.duration;
                updatePodcastPlayer();
            }
        } else if (event.target && event.target.classList && event.target.classList.contains('chart-seek')) {
            var chartAudio = document.getElementById('radio-audio');
            if (chartAudio && activeChartTrack && isFinite(chartAudio.duration) && chartAudio.duration > 0) {
                chartAudio.currentTime = (parseInt(event.target.value, 10) / 1000) * chartAudio.duration;
                updateChartPlayer();
            }
        } else if (event.target && event.target.classList && event.target.classList.contains('chat-editor')) {
            syncChatMessageValue(findChatEditorForm(event.target));
        } else if (event.target && event.target.name === 'new_password' &&
                event.target.form && event.target.form.id === 'account-profile-form') {
            var passwordPrompt = document.getElementById('current-password-field');
            if (passwordPrompt) {
                passwordPrompt.hidden = !event.target.value;
                if (!event.target.value) {
                    event.target.form.elements.current_password.value = '';
                }
            }
        } else if (event.target && event.target.id === 'catalog-search') {
            clearTimeout(event.target._searchTimer);
            var input = event.target;
            input._searchTimer = setTimeout(function () {
                searchCatalog(input);
            }, 250);
        } else if (event.target && event.target.id === 'battle-nomination-search') {
            clearTimeout(event.target._nominationTimer);
            var nominationInput = event.target;
            hideNominationPreview(nominationInput.form);
            nominationSearchNumber++;
            if (nominationInput.form._nominationRequest) {
                nominationInput.form._nominationRequest.abort();
                nominationInput.form._nominationRequest = null;
            }
            nominationInput._nominationTimer = setTimeout(function () {
                searchNominationTracks(nominationInput);
            }, 450);
        } else if (event.target && event.target.id === 'podcast-search') {
            var query = event.target.value.toLowerCase().trim();
            var cards = document.querySelectorAll('.episode-card');
            for (var i = 0; i < cards.length; i++) {
                cards[i].style.display = !query || cards[i].getAttribute('data-search').indexOf(query) !== -1 ? '' : 'none';
            }
        }
    });

    document.addEventListener('focusin', function (event) {
        if (event.target && event.target.id === 'battle-nomination-search') {
            hideNominationPreview(event.target.form);
            if (!event.target.value.trim()) {
                searchNominationTracks(event.target, false);
            }
        }
    });

    document.addEventListener('change', function (event) {
        var select = event.target;
        if (select && select.id === 'playlist-select') {
            var option = select.options[select.selectedIndex];
            if (option && option.value) {
                if (currentPage === 'playlist') {
                    loadPage(rootUrl(playlistPlayerUrl(option.value)), 'playlist', true);
                } else {
                    loadPlaylistDetail(option.value, option.textContent);
                }
            }
            return;
        }
        if (select && select.classList && select.classList.contains('battle-catalog-select')) {
            fillBattleTrackFields(select);
        }
        if (select && select.hasAttribute && select.hasAttribute('data-admin-nomination-status')) {
            adminNominationFilters.status = select.value;
            renderAdminNominationRows(document.getElementById('global-admin-panel'));
        } else if (select && select.hasAttribute && select.hasAttribute('data-admin-nomination-sort')) {
            adminNominationFilters.sort = select.value;
            renderAdminNominationRows(document.getElementById('global-admin-panel'));
        }
    });

    document.addEventListener('input', function (event) {
        var search = event.target;
        if (search && search.hasAttribute && search.hasAttribute('data-admin-nomination-query')) {
            adminNominationFilters.query = search.value;
            renderAdminNominationRows(document.getElementById('global-admin-panel'));
            return;
        }
        if (!search || !search.classList || !search.classList.contains('battle-catalog-search')) {
            return;
        }
        var form = search.form;
        var select = form && form.elements[search.getAttribute('data-battle-catalog-target')];
        if (!select) {
            return;
        }
        var query = search.value.toLowerCase().trim();
        for (var i = 1; i < select.options.length; i++) {
            select.options[i].hidden = !!query &&
                select.options[i].text.toLowerCase().indexOf(query) === -1;
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            clearInterval(battlePollTimer);
            battlePollTimer = null;
            if (battleRequest) {
                battleRequestNumber++;
                battleRequest.abort();
                battleRequest = null;
            }
            return;
        }
        refreshTodayShows();
        if (battleRoot && battlePollingActive && !battlePollTimer) {
            battlePollTimer = window.setInterval(pollBattleResults, 30000);
            pollBattleResults();
        }
    });

    window.addEventListener('pageshow', refreshTodayShows);

    document.addEventListener('paste', function (event) {
        if (event.target && event.target.classList && event.target.classList.contains('chat-editor')) {
            handleChatEditorPaste(event);
        }
    });

    document.addEventListener('mousedown', function (event) {
        var target = event.target;
        while (target && target !== document) {
            if (target.getAttribute && target.getAttribute('data-action') === 'insert-chat-smiley') {
                event.preventDefault();
                return;
            }
            target = target.parentNode;
        }
    });

    window.addEventListener('popstate', function () {
        var params = new URLSearchParams(window.location.search);
        var page = params.get('page') || 'main';
        loadPage(window.location.pathname + window.location.search, page, false);
    });

    window.addEventListener('online', function () {
        loadLiveHistory();
    }, false);

    window.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && !event.shiftKey && event.target &&
                event.target.classList && event.target.classList.contains('chat-editor')) {
            event.preventDefault();
            return;
        }
        if (event.key === 'Enter' || event.key === ' ') {
            var target = event.target;
            while (target && target !== document) {
                if (target.getAttribute && target.getAttribute('data-action') === 'reply-chat') {
                    event.preventDefault();
                    handleAction(target);
                    return;
                }
                target = target.parentNode;
            }
        }
        if (event.key === 'Escape') {
            closeMobileMenu();
        }
    });

    if (window.LRadioPlayer) {
        window.LRadioPlayer.onSourceChanged = function (title, isLive) {
            updatePodcastPlayer();
            updateChartPlayer();
            if (isLive) {
                if (currentTrack) {
                    updateNowPlaying(currentTrack);
                }
                return;
            }
            updateNowPlaying({
                title: title,
                artist: 'LUGA RADIO Mixshow'
            });
        };
    }

    var sharedAudio = document.getElementById('radio-audio');
    if (sharedAudio) {
        sharedAudio.addEventListener('ended', handlePlaylistAudioEnded, false);
        sharedAudio.addEventListener('ended', handleChartAudioEnded, false);
        sharedAudio.addEventListener('error', handlePlaylistAudioError, false);
        sharedAudio.addEventListener('playing', function () {
            playlistPlayer.errors = 0;
        }, false);
        sharedAudio.addEventListener('play', updatePlaylistPlayButton, false);
        sharedAudio.addEventListener('pause', updatePlaylistPlayButton, false);
        var waveEvents = ['loadedmetadata', 'durationchange', 'timeupdate', 'seeked', 'playing', 'emptied'];
        for (var waveEventIndex = 0; waveEventIndex < waveEvents.length; waveEventIndex++) {
            sharedAudio.addEventListener(waveEvents[waveEventIndex], updatePlaylistWave, false);
        }
        var sharedAudioEvents = ['loadedmetadata', 'durationchange', 'timeupdate', 'play', 'pause', 'ended', 'seeked'];
        for (var sharedAudioEventIndex = 0; sharedAudioEventIndex < sharedAudioEvents.length; sharedAudioEventIndex++) {
            sharedAudio.addEventListener(sharedAudioEvents[sharedAudioEventIndex], updatePodcastPlayer, false);
            sharedAudio.addEventListener(sharedAudioEvents[sharedAudioEventIndex], updateChartPlayer, false);
        }
    }

    initPage(currentPage);
    window.setInterval(function () {
        if (currentPage === 'main') {
            loadLiveHistory();
        }
    }, 15000);
}());
