/**
 * Paid content item page: the videos as tabs (0.3.0).
 * Without this script every video shows one under the other. With it: one video at a time, a tab per video,
 * Previous / Next buttons, arrow keys (right-to-left aware), and a link to #egydevinfo-pc-panel-N opens that video.
 * A video that is switched away from is stopped, so two videos never play at once.
 */
(function () {
	'use strict';
	var blocks = document.querySelectorAll('[data-egydevinfo-pc-tabs]');
	if (!blocks.length) { return; }
	// No long-press / right-click menu on videos (it offers "Download video" on phones), and no dragging them out.
	Array.prototype.forEach.call(document.querySelectorAll('.egydevinfo-pc-content video, .egydevinfo-pc-cover'), function (el) {
		el.addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
		el.addEventListener('dragstart', function (ev) { ev.preventDefault(); });
	});

	// Big play button over a hosted video: shown only when this script runs (without it the video keeps its own controls).
	Array.prototype.forEach.call(document.querySelectorAll('.egydevinfo-pc-cover'), function (cover) {
		var video = cover.parentNode.querySelector('video');
		if (!video) { return; }
		cover.hidden = false;
		cover.addEventListener('click', function () {
			cover.hidden = true;
			var started = video.play();
			if (started && started.catch) { started.catch(function () { /* the native controls remain for a manual start */ }); }
		});
		video.addEventListener('ended', function () { video.currentTime = 0; cover.hidden = false; });
	});
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	Array.prototype.forEach.call(blocks, function (block) {
		var bar = block.querySelector('[role="tablist"]');
		var tabs = Array.prototype.slice.call(block.querySelectorAll('[role="tab"]'));
		var panels = tabs.map(function (t) { return document.getElementById(t.getAttribute('aria-controls')); });
		if (!bar || !tabs.length) { return; }
		var current = -1;

		// Stop whatever is playing in a panel: pause a file, reload an embed (the only way to stop a third-party player).
		function stop(panel) {
			if (!panel) { return; }
			Array.prototype.forEach.call(panel.querySelectorAll('video'), function (v) { v.pause(); });
			Array.prototype.forEach.call(panel.querySelectorAll('iframe'), function (f) {
				if (f.getAttribute('data-shown') === '1') { f.setAttribute('src', f.getAttribute('src')); f.removeAttribute('data-shown'); }
			});
		}

		function select(i, focus, quiet) {
			if (i < 0 || i >= tabs.length) { return; }
			if (current !== -1 && current !== i) { stop(panels[current]); }
			tabs.forEach(function (t, j) {
				var on = i === j;
				t.setAttribute('aria-selected', on ? 'true' : 'false');
				t.tabIndex = on ? 0 : -1;
				if (panels[j]) { panels[j].hidden = !on; }
			});
			if (panels[i]) {
				Array.prototype.forEach.call(panels[i].querySelectorAll('iframe'), function (f) { f.setAttribute('data-shown', '1'); });
				var prev = panels[i].querySelector('.egydevinfo-pc-step--prev');
				var next = panels[i].querySelector('.egydevinfo-pc-step--next');
				if (prev) { prev.hidden = i === 0; }
				if (next) { next.hidden = i === tabs.length - 1; }
			}
			if (focus) { tabs[i].focus({ preventScroll: true }); }
			// Keep the chosen tab visible inside the horizontally scrolling bar (phones).
			if (bar.scrollWidth > bar.clientWidth) {
				tabs[i].scrollIntoView({ block: 'nearest', inline: 'center', behavior: reduce ? 'auto' : 'smooth' });
			}
			current = i;
			if (!quiet) { try { window.history.replaceState(null, '', '#' + tabs[i].getAttribute('aria-controls')); } catch (e) { /* the address bar is not essential */ } }
		}

		tabs.forEach(function (tab, i) {
			tab.addEventListener('click', function () { select(i, false); });
			tab.addEventListener('keydown', function (ev) {
				var rtl = window.getComputedStyle(bar).direction === 'rtl';
				var step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[ev.key];
				var to = null;
				if (step) { to = (i + step + tabs.length) % tabs.length; }
				else if (ev.key === 'Home') { to = 0; }
				else if (ev.key === 'End') { to = tabs.length - 1; }
				if (to === null) { return; }
				ev.preventDefault();
				select(to, true);
			});
		});

		// Previous / Next: move one video and bring the top of the player into view.
		Array.prototype.forEach.call(block.querySelectorAll('[data-step]'), function (btn) {
			btn.addEventListener('click', function () {
				var to = current + parseInt(btn.getAttribute('data-step'), 10);
				select(to, false);
				var top = block.getBoundingClientRect().top;
				if (top < 0) { window.scrollTo({ top: window.pageYOffset + top - 16, behavior: reduce ? 'auto' : 'smooth' }); }
			});
		});

		function fromHash() {
			var hash = window.location.hash.slice(1);
			for (var j = 0; j < panels.length; j++) {
				if (panels[j] && panels[j].id === hash) { select(j, false, true); return true; }
			}
			return false;
		}
		block.classList.add('is-ready');
		if (!fromHash()) { select(0, false, true); }
		window.addEventListener('hashchange', fromHash);
	});
})();
