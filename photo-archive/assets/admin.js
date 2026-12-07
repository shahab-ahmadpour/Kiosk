(function () {
	var form = document.getElementById("pa-upload-form");
	if (!form || !window.PA_UPLOAD || !window.FormData || !window.XMLHttpRequest) {
		return;
	}

	var input = form.querySelector('input[type="file"]');
	var button = form.querySelector('button[type="submit"]');
	var status = document.getElementById("pa-upload-status");
	var folderInput = form.querySelector('input[name="folder_id"]');
	var retry = document.createElement("button");
	retry.type = "button";
	retry.className = "button";
	retry.textContent = "Retry this photo";
	retry.hidden = true;
	form.appendChild(retry);

	var busy = false;
	var paused = false;
	var files = [];
	var index = 0;
	var ok = 0;
	var attempt = 0;

	window.addEventListener("beforeunload", function (event) {
		if (!busy) {
			return;
		}
		event.preventDefault();
		event.returnValue = "";
	});

	function uploadKey(file) {
		return String(file.size) + ":" + String(file.lastModified) + ":" + file.name;
	}

	function sendOne(file, folderId, onProgress) {
		return new Promise(function (resolve) {
			var xhr = new XMLHttpRequest();
			var body = new FormData();
			var timer = null;
			var settled = false;

			function done(success) {
				if (settled) {
					return;
				}
				settled = true;
				window.clearTimeout(timer);
				resolve(success);
			}

			function arm(ms) {
				window.clearTimeout(timer);
				timer = window.setTimeout(function () {
					xhr.abort();
				}, ms);
			}

			body.append("action", "pa_upload_one");
			body.append("_ajax_nonce", PA_UPLOAD.nonce);
			body.append("folder_id", folderId);
			body.append("upload_key", uploadKey(file));
			body.append("photo", file, file.name);

			xhr.open("POST", PA_UPLOAD.ajaxUrl);
			xhr.withCredentials = true;
			if (xhr.upload) {
				xhr.upload.addEventListener("progress", function (event) {
					if (!event.lengthComputable) {
						return;
					}
					var pct = Math.round((event.loaded / event.total) * 100);
					onProgress(pct);
					if (pct < 100) {
						arm(180000);
					}
				});
				xhr.upload.addEventListener("load", function () {
					onProgress(100);
					arm(90000);
				});
			}
			xhr.addEventListener("load", function () {
				var result = {};
				try {
					result = JSON.parse(xhr.responseText);
				} catch (error) {
					result = {};
				}
				done(!!(result && result.success));
			});
			xhr.addEventListener("error", function () {
				done(false);
			});
			xhr.addEventListener("abort", function () {
				done(false);
			});
			arm(180000);
			xhr.send(body);
		});
	}

	function pause(file) {
		busy = false;
		paused = true;
		retry.hidden = false;
		status.hidden = false;
		status.textContent = "Stopped on " + file.name + ". This photo is not saved yet. Photos before it are saved. Nothing was skipped.";
	}

	function finish() {
		busy = false;
		paused = false;
		retry.hidden = true;
		var url = new URL(window.location.href);
		url.searchParams.set("pa_notice", "uploaded");
		url.searchParams.set("pa_count", String(ok));
		url.searchParams.set("pa_skipped", "0");
		window.location.assign(url.toString());
	}

	function next() {
		if (index >= files.length) {
			finish();
			return;
		}

		var file = files[index];
		var maxBytes = parseInt(PA_UPLOAD.maxBytes, 10) || 0;
		if (maxBytes > 0 && file.size > maxBytes) {
			pause(file);
			status.textContent = file.name + " is larger than the server allows. Shrink this photo, then click Retry this photo. Nothing after it was skipped.";
			return;
		}

		attempt += 1;
		busy = true;
		retry.hidden = true;
		status.hidden = false;
		if (attempt === 1) {
			status.textContent = "Uploading " + (index + 1) + " of " + files.length + " — " + file.name;
		} else {
			status.textContent = "Trying again (" + attempt + ") — " + (index + 1) + " of " + files.length + " — " + file.name;
		}

		sendOne(file, folderInput ? folderInput.value : "0", function (pct) {
			if (pct >= 100) {
				status.textContent = "Saving " + (index + 1) + " of " + files.length + " — " + file.name;
				return;
			}
			status.textContent = "Uploading " + (index + 1) + " of " + files.length + " — " + pct + "% — " + file.name;
		}).then(function (success) {
			busy = false;
			if (success) {
				ok += 1;
				index += 1;
				attempt = 0;
				next();
				return;
			}
			if (attempt < 5) {
				window.setTimeout(next, 2000);
				return;
			}
			pause(file);
		});
	}

	retry.addEventListener("click", function () {
		if (busy || !paused) {
			return;
		}
		paused = false;
		attempt = 0;
		button.disabled = true;
		next();
	});

	form.addEventListener("submit", function (event) {
		event.preventDefault();
		if (busy) {
			return;
		}
		files = input && input.files ? Array.prototype.slice.call(input.files) : [];
		if (!files.length) {
			return;
		}
		index = 0;
		ok = 0;
		attempt = 0;
		paused = false;
		button.disabled = true;
		input.disabled = true;
		retry.hidden = true;
		next();
	});
})();
