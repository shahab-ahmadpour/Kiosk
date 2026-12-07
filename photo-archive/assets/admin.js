(function () {
	var form = document.getElementById("pa-upload-form");
	if (!form || !window.PA_UPLOAD || !window.FormData || !window.XMLHttpRequest) {
		return;
	}

	var input = form.querySelector('input[type="file"]');
	var button = form.querySelector('button[type="submit"]');
	var status = document.getElementById("pa-upload-status");
	var folderInput = form.querySelector('input[name="folder_id"]');
	var uploading = false;

	window.addEventListener("beforeunload", function (event) {
		if (!uploading) {
			return;
		}
		event.preventDefault();
		event.returnValue = "";
	});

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
					arm(20000);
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

	form.addEventListener("submit", function (event) {
		event.preventDefault();
		var files = input && input.files ? Array.prototype.slice.call(input.files) : [];
		if (!files.length || uploading) {
			return;
		}

		uploading = true;
		button.disabled = true;
		input.disabled = true;
		status.hidden = false;

		var ok = 0;
		var failed = 0;
		var index = 0;
		var folderId = folderInput ? folderInput.value : "0";

		var finish = function () {
			uploading = false;
			var url = new URL(window.location.href);
			if (ok > 0) {
				url.searchParams.set("pa_notice", "uploaded");
				url.searchParams.set("pa_count", String(ok));
				url.searchParams.set("pa_skipped", String(failed));
			} else {
				url.searchParams.set("pa_notice", "none-uploaded");
				url.searchParams.delete("pa_count");
				url.searchParams.delete("pa_skipped");
			}
			window.location.assign(url.toString());
		};

		var next = function () {
			if (index >= files.length) {
				finish();
				return;
			}
			var file = files[index];
			var position = index + 1;
			status.textContent = "Uploading " + position + " of " + files.length + " — " + file.name;

			var maxBytes = parseInt(PA_UPLOAD.maxBytes, 10) || 0;
			if (maxBytes > 0 && file.size > maxBytes) {
				failed += 1;
				index += 1;
				next();
				return;
			}

			sendOne(file, folderId, function (pct) {
				if (pct >= 100) {
					status.textContent = "Saving " + position + " of " + files.length + " — " + file.name;
					return;
				}
				status.textContent = "Uploading " + position + " of " + files.length + " — " + pct + "% — " + file.name;
			}).then(function (success) {
				if (success) {
					ok += 1;
				} else {
					failed += 1;
				}
				index += 1;
				next();
			});
		};

		next();
	});
})();
