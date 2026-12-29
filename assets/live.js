/**
 * Live player: asks the parish's streaming system what is on and shows it —
 * the stream when there is one, the latest recording otherwise. A page left
 * open is switched to live when Mass starts, but nobody watching a recording
 * has it taken away: they are offered the stream instead.
 */
(function () {
	'use strict';

	/** Only ever play from the streaming service. */
	var PLAYER_HOST = /^[a-z0-9-]+\.cloudflarestream\.com$/;
	var sources = {};

	function safeUrl(value) {
		try {
			var url = new URL(value);
			return url.protocol === 'https:' && PLAYER_HOST.test(url.hostname) ? url.href : null;
		} catch (e) {
			return null;
		}
	}

	function video(v) {
		var playback = v && safeUrl(v.playback);
		return playback ? { title: String(v.title || ''), playback: playback, poster: safeUrl(v.poster) } : null;
	}

	// ---- Asking what is on ----

	/** One question per page however many players it has. */
	function follow(address, player) {
		var source = sources[address];
		if (source) {
			source.players.push(player);
			if (source.last) player.show(source.last);
			return;
		}
		source = sources[address] = { players: [player], last: null, due: 0, failures: 0 };
		var timer = null;

		function wait(seconds) {
			// Spread out, so every open page doesn't ask in the same second.
			var ms = (seconds + Math.random() * Math.min(15, seconds / 4)) * 1000;
			source.due = Date.now() + ms;
			clearTimeout(timer);
			timer = setTimeout(check, ms);
		}

		function check() {
			// Nobody is looking: ask when they come back.
			if (document.hidden) return;
			source.due = Infinity;
			var aborter = window.AbortController ? new AbortController() : null;
			var limit = setTimeout(function () { if (aborter) aborter.abort(); }, 15000);
			fetch(address, { credentials: 'omit', signal: aborter ? aborter.signal : undefined })
				.then(function (res) {
					if (!res.ok) throw new Error(res.status);
					return res.json();
				})
				.then(function (data) {
					source.failures = 0;
					source.last = data;
					source.players.forEach(function (p) { p.show(data); });
					wait(Math.min(3600, Math.max(15, Number(data.checkAgainSeconds) || 300)));
				})
				.catch(function () {
					source.failures += 1;
					source.players.forEach(function (p) { p.trouble(); });
					wait(Math.min(300, 30 * source.failures));
				})
				.then(function () { clearTimeout(limit); });
		}

		document.addEventListener('visibilitychange', function () {
			if (!document.hidden && Date.now() >= source.due) check();
		});
		check();
	}

	// ---- One player ----

	function Player(root) {
		this.text = JSON.parse(root.getAttribute('data-text'));
		this.stage = root.querySelector('.svc-live-stage');
		this.offer = root.querySelector('.svc-live-switch');
		this.now = root.querySelector('.svc-live-now');
		this.next = root.querySelector('.svc-live-next');
		this.showNext = root.getAttribute('data-next') === '1';
		/** What is on the stage: live, recording (as a picture), watching (a recording, playing), card or trouble. */
		this.kind = null;
		this.playback = null;
		this.coming = null;
		this.ending = false;
		var self = this;
		setInterval(function () { self.tick(); }, 30000);
	}

	Player.prototype.show = function (data) {
		var live = video(data.live);
		var latest = video(data.latest);
		var first = this.kind === null;

		if (live) {
			this.showLive(live, first);
		} else {
			this.offer.hidden = true;
			// Someone watching a recording keeps it.
			if (this.kind !== 'watching') {
				if (latest) this.showRecording(latest);
				else this.showCard(data.state === 'ending' ? this.text.ending : this.text.nothing);
			}
		}
		this.coming = data.next && data.next.title ? data.next : null;
		this.ending = data.state === 'ending' && !!latest;
		this.tick();
	};

	/** Keep whatever is showing; only an empty player says so. */
	Player.prototype.trouble = function () {
		if (this.kind === null || this.kind === 'trouble') {
			this.showCard(this.text.trouble);
			this.kind = 'trouble';
		}
	};

	/** `byHand`: someone pressed a button, so the browser lets it start with sound. */
	Player.prototype.showLive = function (live, first, byHand) {
		if (this.kind === 'live' && this.playback === live.playback) {
			this.caption('live', live.title);
			return;
		}
		if (this.kind === 'watching') {
			this.offerLive(live);
			return;
		}
		this.offer.hidden = true;
		// Already here when it began: start it, muted unless they asked for it,
		// as phones and tablets won't start sound by themselves. Just arrived:
		// let them press play.
		this.play(live, first ? null : byHand ? 'sound' : 'muted');
		this.kind = 'live';
		this.caption('live', live.title);
	};

	Player.prototype.offerLive = function (live) {
		var self = this;
		var button = document.createElement('button');
		button.type = 'button';
		button.textContent = this.text.watchLive;
		button.addEventListener('click', function () {
			self.kind = 'card';
			self.showLive(live, false, true);
		});
		this.offer.replaceChildren(this.text.nowOn + ' ', button);
		this.offer.hidden = false;
	};

	Player.prototype.showRecording = function (latest) {
		if (this.kind !== 'recording' || this.playback !== latest.playback) {
			var self = this;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'svc-live-poster';
			button.setAttribute('aria-label', this.fill(this.text.play, latest.title));
			if (latest.poster) {
				var img = document.createElement('img');
				img.src = latest.poster;
				img.alt = '';
				img.addEventListener('error', function () { img.remove(); });
				button.appendChild(img);
			}
			button.insertAdjacentHTML('beforeend',
				'<svg width="68" height="68" viewBox="0 0 68 68" fill="none" aria-hidden="true" focusable="false">' +
				'<circle cx="34" cy="34" r="34" fill="rgba(0,0,0,0.7)"/><path d="M45 34L28 44V24L45 34Z" fill="white"/></svg>');
			button.addEventListener('click', function () {
				self.play(latest, 'sound');
				self.kind = 'watching';
				self.stage.querySelector('iframe').focus();
			});
			this.stage.replaceChildren(button);
			this.kind = 'recording';
			this.playback = latest.playback;
		}
		this.caption('recording', latest.title);
	};

	Player.prototype.showCard = function (words) {
		var card = document.createElement('p');
		card.className = 'svc-live-card';
		card.textContent = words;
		this.stage.replaceChildren(card);
		this.kind = 'card';
		this.playback = null;
		this.now.hidden = true;
	};

	/** `start`: null to wait for play, 'sound' after a press, 'muted' when no one pressed anything. */
	Player.prototype.play = function (v, start) {
		var frame = document.createElement('iframe');
		frame.src = v.playback + (start === 'sound' ? '?autoplay=true' : start === 'muted' ? '?autoplay=true&muted=true' : '');
		frame.allow = 'accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture; fullscreen';
		frame.allowFullscreen = true;
		frame.title = v.title;
		this.stage.replaceChildren(frame);
		this.playback = v.playback;
	};

	Player.prototype.caption = function (kind, title) {
		var badge = this.now.querySelector('.svc-live-badge');
		badge.textContent = this.text[kind];
		badge.classList.toggle('svc-live-badge--on', kind === 'live');
		this.now.querySelector('.svc-live-title').textContent = title;
		this.now.hidden = false;
	};

	/** The line about what is next; the countdown is only for the day itself. */
	Player.prototype.tick = function () {
		var words = [];
		if (this.ending) words.push(this.text.ending);
		if (this.showNext && this.coming) {
			var minutes = Math.ceil((Date.parse(this.coming.startsAt) - Date.now()) / 60000);
			words.push(this.fill(this.text.next, this.coming.title) + '.');
			if (minutes <= 0) words.push(this.text.soon + '.');
			else if (minutes < 12 * 60) words.push(this.fill(this.text.startsIn, this.length(minutes)) + '.');
		}
		this.next.textContent = words.join(' ');
		this.next.hidden = words.length === 0;
	};

	Player.prototype.length = function (minutes) {
		var hours = Math.floor(minutes / 60);
		var rest = minutes % 60;
		return [hours ? hours + ' ' + this.text.hours : '', rest || !hours ? rest + ' ' + this.text.minutes : '']
			.filter(Boolean).join(' ');
	};

	/** A function, so "$&" in a title isn't taken for a pattern. */
	Player.prototype.fill = function (words, value) {
		return words.replace('%s', function () { return value; });
	};

	function start() {
		document.querySelectorAll('.svc-live[data-source]').forEach(function (root) {
			if (root.svcStarted) return;
			root.svcStarted = true;
			follow(root.getAttribute('data-source'), new Player(root));
		});
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
	else start();
})();
