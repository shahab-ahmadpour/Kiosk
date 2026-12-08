(function () {
	var dataEl = document.getElementById("pa-data");
	if (!dataEl) {
		return;
	}

	var cfg;
	try {
		cfg = JSON.parse(dataEl.textContent || "{}");
	} catch (error) {
		return;
	}

	var folders = cfg.folders || [];
	var intro = document.getElementById("pa-intro");
	var folderHead = document.getElementById("pa-folder-head");
	var folderTitle = document.getElementById("pa-folder-title");
	var crumbs = document.getElementById("pa-crumbs");
	var countEl = document.getElementById("pa-count");
	var countLabel = document.getElementById("pa-count-label");
	var folderGrid = document.getElementById("pa-folders");
	var photoSection = document.getElementById("pa-photos");
	var photoHeading = document.getElementById("pa-photo-heading");
	var photoTotal = document.getElementById("pa-photo-total");
	var photoGrid = document.getElementById("pa-photo-grid");
	var lightbox = document.getElementById("pa-lightbox");
	var large = document.getElementById("pa-large");
	var caption = document.getElementById("pa-caption");
	var downloadLink = document.getElementById("pa-download");
	var prevBtn = document.getElementById("pa-prev");
	var nextBtn = document.getElementById("pa-next");
	var symbols = ["✳", "◉", "▧"];
	var currentId = "";
	var viewList = [];
	var viewIndex = 0;

	function faNum(value) {
		return String(value).replace(/\d/g, function (digit) {
			return "۰۱۲۳۴۵۶۷۸۹"[digit];
		});
	}

	function latinDigits(value) {
		return String(value).replace(/[۰-۹]/g, function (digit) {
			var index = "۰۱۲۳۴۵۶۷۸۹".indexOf(digit);
			return index < 0 ? digit : String(index);
		});
	}

	function isYearName(name) {
		return /^1[34]\d{2}$/.test(latinDigits(name).trim());
	}

	function sortFolders(list) {
		return list.slice().sort(function (a, b) {
			var left = latinDigits(a.name || "").trim();
			var right = latinDigits(b.name || "").trim();
			var yearLeft = isYearName(a.name);
			var yearRight = isYearName(b.name);
			if (yearLeft && yearRight) {
				return Number(right) - Number(left);
			}
			if (yearLeft !== yearRight) {
				return yearLeft ? -1 : 1;
			}
			return right.localeCompare(left, "fa");
		});
	}

	function safeUrl(value) {
		try {
			var url = new URL(value, window.location.href);
			if (url.protocol === "http:" || url.protocol === "https:") {
				return url.href;
			}
		} catch (error) {
			return "";
		}
		return "";
	}

	function validPhotos(folder) {
		return (folder.photos || []).filter(function (photo) {
			return safeUrl(photo.imageUrl);
		});
	}

	function countPhotos(folder) {
		var total = validPhotos(folder).length;
		(folder.children || []).forEach(function (child) {
			total += countPhotos(child);
		});
		return total;
	}

	function coverOf(folder) {
		var own = validPhotos(folder);
		if (own.length) {
			return own[0];
		}
		var found = null;
		(folder.children || []).some(function (child) {
			found = coverOf(child);
			return !!found;
		});
		return found;
	}

	function findPath(nodes, id, trail) {
		var found = null;
		nodes.forEach(function (node) {
			if (found) {
				return;
			}
			var next = trail.concat([node]);
			if (String(node.id) === String(id)) {
				found = next;
				return;
			}
			found = findPath(node.children || [], id, next);
		});
		return found;
	}

	function locationFor(id) {
		var base = window.location.pathname + window.location.search;
		return id ? base + "#folder=" + id : base;
	}

	function closeLightbox() {
		lightbox.classList.add("hidden");
		document.body.classList.remove("pa-lightbox-open");
		large.removeAttribute("src");
		caption.textContent = "";
	}

	function showPhoto(index) {
		if (!viewList.length || lightbox.classList.contains("hidden")) {
			return;
		}
		viewIndex = (index + viewList.length) % viewList.length;
		var photo = viewList[viewIndex];
		var src = safeUrl(photo.imageUrl);
		var download = safeUrl(photo.downloadUrl || photo.imageUrl);
		large.src = src;
		large.alt = photo.title || "";
		caption.textContent = photo.title || "";
		downloadLink.href = download || src;
		if (photo.downloadName) {
			downloadLink.setAttribute("download", photo.downloadName);
		} else {
			downloadLink.setAttribute("download", "photo");
		}
		var single = viewList.length < 2;
		prevBtn.disabled = single;
		nextBtn.disabled = single;
	}

	function openLightbox(index) {
		if (!viewList.length) {
			return;
		}
		lightbox.classList.remove("hidden");
		document.body.classList.add("pa-lightbox-open");
		showPhoto(index);
		prevBtn.focus();
	}

	function renderCrumbs(path) {
		crumbs.replaceChildren();
		var home = document.createElement("button");
		home.type = "button";
		home.className = "crumb-link";
		home.textContent = "آرشیو";
		home.addEventListener("click", function () {
			goHome(true);
		});
		crumbs.appendChild(home);
		path.slice(0, -1).forEach(function (node) {
			var sep = document.createElement("span");
			sep.className = "crumb-sep";
			sep.textContent = "/";
			crumbs.appendChild(sep);
			var link = document.createElement("button");
			link.type = "button";
			link.className = "crumb-link";
			link.textContent = node.name || "";
			link.addEventListener("click", function () {
				openFolder(node.id, true);
			});
			crumbs.appendChild(link);
		});
	}

	function renderCards(nodes) {
		folderGrid.replaceChildren();
		sortFolders(nodes).forEach(function (folder, index) {
			var button = document.createElement("button");
			button.type = "button";
			button.className = "folder-card" + (isYearName(folder.name) ? "" : " category-card");

			var cover = document.createElement("span");
			cover.className = "folder-cover";
			var photo = coverOf(folder);
			var fullUrl = photo ? safeUrl(photo.imageUrl) : "";
			var thumbUrl = photo ? safeUrl(photo.thumbUrl) : "";
			var imageUrl = fullUrl || thumbUrl;
			if (imageUrl) {
				var image = document.createElement("img");
				image.alt = "";
				image.src = imageUrl;
				image.addEventListener("error", function () {
					if (image.dataset.fallback !== "1" && thumbUrl && image.src !== thumbUrl) {
						image.dataset.fallback = "1";
						image.src = thumbUrl;
						return;
					}
					image.remove();
				});
				cover.appendChild(image);
			}
			var shade = document.createElement("span");
			shade.className = "cover-shade";
			cover.appendChild(shade);

			var mark = document.createElement("span");
			if (isYearName(folder.name)) {
				mark.className = "folder-year";
				mark.textContent = faNum(latinDigits(folder.name).trim());
			} else {
				mark.className = "category-symbol";
				mark.textContent = symbols[index % symbols.length];
			}
			cover.appendChild(mark);

			var type = document.createElement("span");
			type.className = "cover-type";
			type.textContent = isYearName(folder.name) ? "YEARLY ARCHIVE" : "COLLECTION";
			cover.appendChild(type);

			var meta = document.createElement("span");
			meta.className = "folder-meta";
			var name = document.createElement("strong");
			name.textContent = folder.name || "";
			meta.appendChild(name);
			var photos = countPhotos(folder);
			var children = (folder.children || []).length;
			if (photos || children) {
				var note = document.createElement("small");
				note.textContent = photos ? faNum(photos) + " تصویر" : faNum(children) + " مجموعه";
				meta.appendChild(note);
			}
			var arrow = document.createElement("span");
			arrow.className = "folder-arrow";
			arrow.textContent = "↗";
			meta.appendChild(arrow);

			button.appendChild(cover);
			button.appendChild(meta);
			button.addEventListener("click", function () {
				openFolder(folder.id, true);
			});
			folderGrid.appendChild(button);
		});
	}

	function renderPhotos(photos) {
		viewList = photos;
		viewIndex = 0;
		photoGrid.replaceChildren();
		photos.forEach(function (photo, index) {
			var src = safeUrl(photo.imageUrl);
			var thumb = safeUrl(photo.thumbUrl || photo.imageUrl);
			var button = document.createElement("button");
			button.type = "button";
			button.className = "photo-tile" + (photo.title ? "" : " no-caption");
			var image = document.createElement("img");
			image.alt = photo.title || "";
			image.loading = "lazy";
			image.src = thumb || src;
			image.addEventListener("error", function () {
				if (image.dataset.fallback !== "1" && src && image.src !== src) {
					image.dataset.fallback = "1";
					image.src = src;
					return;
				}
				button.remove();
			});
			button.appendChild(image);
			if (photo.title) {
				var label = document.createElement("span");
				label.textContent = photo.title;
				button.appendChild(label);
			}
			button.addEventListener("click", function () {
				openLightbox(index);
			});
			photoGrid.appendChild(button);
		});
	}

	function render() {
		var path = currentId ? findPath(folders, currentId, []) : null;
		var folder = path ? path[path.length - 1] : null;
		if (currentId && !folder) {
			currentId = "";
		}

		var nodes = folder ? folder.children || [] : folders;
		var photos = folder ? validPhotos(folder) : [];
		intro.classList.toggle("hidden", !!folder);
		folderHead.classList.toggle("hidden", !folder);
		if (folder) {
			folderTitle.textContent = folder.name || "";
			renderCrumbs(path);
		}

		renderCards(nodes);
		renderPhotos(photos);
		folderGrid.classList.toggle("hidden", !nodes.length);
		folderGrid.classList.toggle("is-split", nodes.length > 0 && photos.length > 0);
		photoSection.classList.toggle("hidden", !photos.length);
		photoHeading.classList.toggle("hidden", !nodes.length || !photos.length);
		photoTotal.textContent = faNum(photos.length) + " تصویر";

		if (photos.length && !nodes.length) {
			countEl.textContent = faNum(photos.length);
			countLabel.textContent = "تصویر";
		} else {
			countEl.textContent = faNum(nodes.length);
			countLabel.textContent = "مجموعه";
		}
	}

	function openFolder(id, push) {
		var path = findPath(folders, id, []);
		if (!path) {
			return;
		}
		if (String(currentId) === String(id)) {
			return;
		}
		currentId = String(id);
		closeLightbox();
		render();
		if (push) {
			window.history.pushState({ pa: currentId }, "", locationFor(currentId));
		}
		window.scrollTo(0, 0);
	}

	function goBack() {
		var path = currentId ? findPath(folders, currentId, []) : null;
		if (!path || path.length < 2) {
			goHome(true);
			return;
		}
		openFolder(path[path.length - 2].id, true);
	}

	function goHome(push) {
		closeLightbox();
		if (!currentId) {
			window.scrollTo(0, 0);
			return;
		}
		currentId = "";
		render();
		if (push) {
			window.history.pushState({ pa: "" }, "", locationFor(""));
		}
		window.scrollTo(0, 0);
	}

	document.getElementById("pa-brand").addEventListener("click", function (event) {
		event.preventDefault();
		goHome(true);
	});
	document.getElementById("pa-back").addEventListener("click", goBack);
	document.getElementById("pa-close").addEventListener("click", closeLightbox);
	prevBtn.addEventListener("click", function () {
		showPhoto(viewIndex - 1);
	});
	nextBtn.addEventListener("click", function () {
		showPhoto(viewIndex + 1);
	});
	lightbox.addEventListener("click", function (event) {
		if (event.target === lightbox) {
			closeLightbox();
		}
	});
	document.addEventListener("keydown", function (event) {
		if (lightbox.classList.contains("hidden")) {
			return;
		}
		if (event.key === "Escape") {
			closeLightbox();
		} else if (event.key === "ArrowRight") {
			event.preventDefault();
			showPhoto(viewIndex - 1);
		} else if (event.key === "ArrowLeft") {
			event.preventDefault();
			showPhoto(viewIndex + 1);
		}
	});

	var touchX = null;
	var touchY = null;
	lightbox.addEventListener("touchstart", function (event) {
		if (event.target.closest && event.target.closest(".lightbox-close, .lightbox-download")) {
			touchX = null;
			touchY = null;
			return;
		}
		touchX = event.changedTouches[0].clientX;
		touchY = event.changedTouches[0].clientY;
	}, { passive: true });
	lightbox.addEventListener("touchend", function (event) {
		if (touchX === null) {
			return;
		}
		var dx = event.changedTouches[0].clientX - touchX;
		var dy = event.changedTouches[0].clientY - touchY;
		touchX = null;
		touchY = null;
		if (Math.abs(dx) < 36 || Math.abs(dx) < Math.abs(dy) || viewList.length < 2) {
			return;
		}
		showPhoto(dx < 0 ? viewIndex + 1 : viewIndex - 1);
	}, { passive: true });

	window.addEventListener("popstate", function () {
		closeLightbox();
		var match = window.location.hash.match(/folder=(\d+)/);
		currentId = match && findPath(folders, match[1], []) ? match[1] : "";
		render();
		window.scrollTo(0, 0);
	});

	var dateNode = document.getElementById("pa-date");
	var yearNode = document.getElementById("pa-year");
	try {
		var now = new Date();
		dateNode.textContent = new Intl.DateTimeFormat("fa-IR", {
			weekday: "long",
			year: "numeric",
			month: "long",
			day: "numeric"
		}).format(now);
		yearNode.textContent = "© " + new Intl.DateTimeFormat("fa-IR", { year: "numeric" }).format(now);
	} catch (error) {
		dateNode.textContent = "";
	}

	var initial = window.location.hash.match(/folder=(\d+)/);
	if (initial && findPath(folders, initial[1], [])) {
		currentId = initial[1];
		window.history.replaceState({ pa: currentId }, "", locationFor(currentId));
	}
	render();
})();
