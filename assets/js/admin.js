/**
 * Paid item editor: the video list (0.4.0) and video upload (0.7.0).
 * Add a row, move it up or down, remove it, pick a file already in the private folder, or upload a new video.
 * Uploads are sent in small pieces (the size follows the server's upload limit), so a 2 GB file works on
 * shared hosting, a dropped connection resumes where it stopped, and the browser shows real progress.
 * Rows are plain inputs (pc_video_title[] / pc_video_src[]), so saving needs no extra script.
 */
(function () {
	'use strict';
	var list = document.querySelector('.egydevinfo-pc-vlist');
	var tpl = document.getElementById('egydevinfo-pc-vrow-tpl');
	var add = document.querySelector('.egydevinfo-pc-add');
	if (!list || !tpl || !add) { return; }
	var cfg = window.egydevinfoPcAdmin || {};
	var text = cfg.text || {};
	var busy = 0;

	function rows() { return list.querySelectorAll('.egydevinfo-pc-vrow'); }

	function renumber() {
		Array.prototype.forEach.call(rows(), function (row, i) {
			var n = row.querySelector('.egydevinfo-pc-vrow__n');
			if (n) { n.textContent = String(i + 1); }
			var up = row.querySelector('.egydevinfo-pc-up');
			var down = row.querySelector('.egydevinfo-pc-down');
			if (up) { up.disabled = i === 0; }
			if (down) { down.disabled = i === rows().length - 1; }
		});
	}

	function addRow() {
		var node = tpl.content.firstElementChild.cloneNode(true);
		list.appendChild(node);
		renumber();
		var first = node.querySelector('input');
		if (first) { first.focus(); }
	}

	// ---- upload -------------------------------------------------------------------------------------------
	var VIDEO = /\.(mp4|m4v|webm|ogv)$/i;

	function statusBox(row) {
		var box = row.querySelector('.egydevinfo-pc-status');
		if (!box) {
			box = document.createElement('div');
			box.className = 'egydevinfo-pc-status';
			box.setAttribute('aria-live', 'polite');
			row.querySelector('.egydevinfo-pc-vrow__fields').appendChild(box);
		}
		return box;
	}

	function say(row, message, kind) {
		var box = statusBox(row);
		box.className = 'egydevinfo-pc-status' + (kind ? ' is-' + kind : '');
		box.textContent = message;
		return box;
	}

	function sendPiece(file, offset, size, signal) {
		var form = new FormData();
		form.append('action', 'egydevinfo_pc_upload_chunk');
		form.append('nonce', cfg.nonce || '');
		form.append('name', file.name);
		form.append('offset', String(offset));
		form.append('total', String(file.size));
		form.append('chunk', file.slice(offset, Math.min(offset + size, file.size)), 'piece.bin');
		return fetch(cfg.ajaxUrl, { method: 'POST', body: form, credentials: 'same-origin', signal: signal }).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (body) { return { status: res.status, body: body }; });
		});
	}

	function upload(file, row) {
		if (!VIDEO.test(file.name)) { say(row, text.badType, 'error'); return; }
		var box = statusBox(row);
		var bar = document.createElement('progress');
		bar.max = 100; bar.value = 0;
		var label = document.createElement('span');
		var cancel = document.createElement('button');
		cancel.type = 'button'; cancel.className = 'button-link'; cancel.textContent = text.cancel || 'Cancel';
		box.className = 'egydevinfo-pc-status is-busy';
		box.textContent = '';
		box.appendChild(bar); box.appendChild(label); box.appendChild(cancel);

		var controller = typeof AbortController === 'function' ? new AbortController() : null;
		var cancelled = false;
		var offset = 0;
		var size = cfg.chunkSize || 1048576;
		var failures = 0;
		busy++;
		label.textContent = ' ' + (text.uploading || 'Uploading…');
		cancel.addEventListener('click', function () { cancelled = true; if (controller) { controller.abort(); } });

		function finish() { busy = Math.max(0, busy - 1); }

		function next() {
			if (cancelled) { finish(); say(row, text.cancelled, 'error'); return; }
			sendPiece(file, offset, size, controller ? controller.signal : undefined).then(function (r) {
				var body = r.body || {};
				var data = body.data || {};
				if (r.status === 413 && size > 262144) { size = Math.max(262144, Math.floor(size / 2)); return next(); }
				if (r.status === 409 && typeof data.size === 'number') { offset = data.size; return next(); }
				if (!body.success) {
					finish();
					var codes = text.codes || {};
					say(row, (text.failed || 'Upload failed:') + ' ' + (codes[data.code] || data.code || ('HTTP ' + r.status)), 'error');
					return;
				}
				failures = 0;
				offset = data.size;
				bar.value = Math.round(offset / file.size * 100);
				label.textContent = ' ' + bar.value + '%';
				if (data.done) {
					finish();
					var src = row.querySelector('input[name="pc_video_src[]"]');
					var title = row.querySelector('input[name="pc_video_title[]"]');
					if (src) { src.value = 'private:' + data.name; }
					if (title && !title.value) { title.value = file.name.replace(/\.[^.]+$/, ''); }
					say(row, text.done, 'ok');
					return;
				}
				next();
			}).catch(function () {
				if (cancelled) { finish(); say(row, text.cancelled, 'error'); return; }
				failures++;
				if (failures > 4) { finish(); say(row, text.network, 'error'); return; }
				window.setTimeout(next, 1500 * failures);
			});
		}
		next();
	}

	window.addEventListener('beforeunload', function (ev) {
		if (busy > 0) { ev.preventDefault(); ev.returnValue = ''; }
	});

	// ---- list actions -------------------------------------------------------------------------------------
	list.addEventListener('change', function (ev) {
		var row = ev.target.closest('.egydevinfo-pc-vrow');
		if (!row) { return; }
		if (ev.target.classList.contains('egydevinfo-pc-file')) {
			var file = ev.target.files && ev.target.files[0];
			ev.target.value = '';
			if (file) { upload(file, row); }
			return;
		}
		var sel = ev.target.closest('.egydevinfo-pc-private');
		if (!sel || !sel.value) { return; }
		var src = row.querySelector('input[name="pc_video_src[]"]');
		var title = row.querySelector('input[name="pc_video_title[]"]');
		if (src) { src.value = 'private:' + sel.value; }
		if (title && !title.value) { title.value = sel.value.replace(/\.[^.]+$/, ''); }
		sel.value = '';
	});
	add.addEventListener('click', addRow);
	list.addEventListener('click', function (ev) {
		var btn = ev.target.closest('button');
		if (!btn) { return; }
		var row = btn.closest('.egydevinfo-pc-vrow');
		if (!row) { return; }
		if (btn.classList.contains('egydevinfo-pc-remove')) {
			row.parentNode.removeChild(row);
			if (!rows().length) { addRow(); }
			renumber();
		} else if (btn.classList.contains('egydevinfo-pc-up') && row.previousElementSibling) {
			list.insertBefore(row, row.previousElementSibling);
			renumber();
		} else if (btn.classList.contains('egydevinfo-pc-down') && row.nextElementSibling) {
			list.insertBefore(row.nextElementSibling, row);
			renumber();
		} else if (btn.classList.contains('egydevinfo-pc-upload')) {
			var input = row.querySelector('.egydevinfo-pc-file');
			if (input) { input.click(); }
		}
	});
	renumber();
})();
