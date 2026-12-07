(function () {
	var form = document.getElementById("pa-upload-form");
	if (!form || !window.PA_UPLOAD) {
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

	form.addEventListener("submit", function (event) {
		if (!window.fetch || !window.FormData) {
			return;
		}
		event.preventDefault();
		var files = input && input.files ? Array.prototype.slice.call(input.files) : [];
		if (!files.length) {
			return;
		}

		uploading = true;
		button.disabled = true;
		input.disabled = true;
		status.hidden = false;

		var ok = 0;
		var failed = 0;
		var index = 0;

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
			status.textContent = "Uploading " + (index + 1) + " of " + files.length + " — " + file.name;

			var maxBytes = parseInt(PA_UPLOAD.maxBytes, 10) || 0;
			if (maxBytes > 0 && file.size > maxBytes) {
				failed += 1;
				index += 1;
				next();
				return;
			}

			var body = new FormData();
			body.append("action", "pa_upload_one");
			body.append("_ajax_nonce", PA_UPLOAD.nonce);
			body.append("folder_id", folderInput ? folderInput.value : "0");
			body.append("photo", file, file.name);

			window.fetch(PA_UPLOAD.ajaxUrl, {
				method: "POST",
				body: body,
				credentials: "same-origin"
			}).then(function (response) {
				return response.json().catch(function () {
					return { success: false };
				});
			}).then(function (result) {
				if (result && result.success) {
					ok += 1;
				} else {
					failed += 1;
				}
			}).catch(function () {
				failed += 1;
			}).then(function () {
				index += 1;
				next();
			});
		};

		next();
	});
})();
