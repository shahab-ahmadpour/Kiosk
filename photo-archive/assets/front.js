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
	var tree = document.getElementById("pa-tree");
	var search = document.getElementById("pa-search");
	var album = document.getElementById("pa-album");
	var gallery = document.getElementById("pa-gallery");
	var empty = document.getElementById("pa-empty");
	var currentTitle = document.getElementById("pa-current-title");
	var viewer = document.getElementById("pa-viewer");
	var large = document.getElementById("pa-large");
	var largeTitle = document.getElementById("pa-large-title");
	var modalDownload = document.getElementById("pa-modal-download");
	var countEl = document.getElementById("pa-count");
	var prevBtn = document.getElementById("pa-prev");
	var nextBtn = document.getElementById("pa-next");
	var expanded = {};
	var selectedId = "";
	var viewList = [];
	var viewIndex = 0;

	function faNum(value) {
		return String(value).replace(/\d/g, function (digit) {
			return "۰۱۲۳۴۵۶۷۸۹"[digit];
		});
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

	function selectedFolder() {
		var path = findPath(folders, selectedId, []);
		return path ? path[path.length - 1] : null;
	}

	function query() {
		return search.value.trim().toLocaleLowerCase("fa");
	}

	function folderMatches(folder, q) {
		if (!q) {
			return true;
		}
		if ((folder.name || "").toLocaleLowerCase("fa").indexOf(q) !== -1) {
			return true;
		}
		return (folder.children || []).some(function (child) {
			return folderMatches(child, q);
		}) || (folder.photos || []).some(function (photo) {
			return [photo.title, photo.description].filter(Boolean).join(" ").toLocaleLowerCase("fa").indexOf(q) !== -1;
		});
	}

	function openFolder(folder) {
		var path = findPath(folders, folder.id, []) || [];
		path.forEach(function (node) {
			if ((node.children || []).length) {
				expanded[node.id] = true;
			}
		});
		selectedId = String(folder.id);
		document.body.classList.add("is-inside");
		if (window.history && window.history.replaceState) {
			window.history.replaceState(null, "", "#folder=" + folder.id);
		}
		render();
		window.scrollTo(0, 0);
	}

	function folderNode(folder, depth) {
		var q = query();
		if (!folderMatches(folder, q)) {
			return null;
		}
		if (q && (folder.name || "").toLocaleLowerCase("fa").indexOf(q) === -1) {
			expanded[folder.id] = true;
		}

		var wrap = document.createElement("div");
		wrap.className = "pa-node" + (selectedId === String(folder.id) ? " is-current" : "") + (expanded[folder.id] ? " is-expanded" : "");
		var row = document.createElement("div");
		row.className = "pa-row";
		var main = document.createElement("button");
		main.type = "button";
		main.className = "pa-row-main";
		main.style.paddingRight = (8 + depth * 14) + "px";

		var caret = document.createElement("span");
		caret.className = "pa-caret";
		var children = folder.children || [];
		var photos = folder.photos || [];
		if (!children.length) {
			caret.hidden = true;
		}

		var name = document.createElement("span");
		name.className = "pa-name";
		name.textContent = folder.name || "بدون نام";
		main.appendChild(name);
		main.appendChild(caret);
		main.addEventListener("click", function () {
			if (children.length) {
				expanded[folder.id] = !expanded[folder.id];
				render();
				return;
			}
			openFolder(folder);
		});
		row.appendChild(main);

		if (photos.length && children.length) {
			var see = document.createElement("button");
			see.type = "button";
			see.className = "pa-see";
			see.textContent = "عکس‌ها";
			see.addEventListener("click", function () {
				openFolder(folder);
			});
			row.appendChild(see);
		}

		wrap.appendChild(row);
		if (children.length && expanded[folder.id]) {
			var list = document.createElement("div");
			list.className = "pa-children";
			children.forEach(function (child) {
				var node = folderNode(child, depth + 1);
				if (node) {
					list.appendChild(node);
				}
			});
			wrap.appendChild(list);
		}
		return wrap;
	}

	function safeUrl(value) {
		try {
			var url = new URL(value, window.location.href);
			if (url.protocol === "https:" || url.protocol === "http:") {
				return url.href;
			}
		} catch (error) {
			return "";
		}
		return "";
	}

	function visiblePhotos(folder) {
		var q = query();
		return (folder.photos || []).filter(function (photo) {
			if (!q) {
				return true;
			}
			var haystack = [photo.title, photo.description, photo.folderName].filter(Boolean).join(" ");
			return haystack.toLocaleLowerCase("fa").indexOf(q) !== -1;
		});
	}

	function renderPhotos(folder) {
		var photos = visiblePhotos(folder);
		album.hidden = false;
		currentTitle.textContent = folder.name || "";
		var shown = photos.filter(function (photo) {
			return safeUrl(photo.imageUrl);
		});
		gallery.replaceChildren();
		shown.forEach(function (photo, index) {
			var src = safeUrl(photo.imageUrl);
			var thumb = safeUrl(photo.thumbUrl || photo.imageUrl);
			var button = document.createElement("button");
			button.type = "button";
			button.className = "pa-shot";
			var image = document.createElement("img");
			image.alt = photo.title || "";
			image.loading = "lazy";
			image.src = thumb || src;
			image.addEventListener("error", function () {
				if (image.dataset.fallback !== "1" && src && image.src !== src) {
					image.dataset.fallback = "1";
					image.src = src;
				}
			});
			button.appendChild(image);
			button.addEventListener("click", function () {
				openViewer(shown, index);
			});
			gallery.appendChild(button);
		});
		empty.hidden = true;
	}

	function render() {
		tree.replaceChildren();
		folders.forEach(function (folder) {
			var node = folderNode(folder, 0);
			if (node) {
				tree.appendChild(node);
			}
		});
		var folder = selectedFolder();
		if (!folder) {
			album.hidden = true;
			document.body.classList.remove("is-inside");
			return;
		}
		renderPhotos(folder);
	}

	function showSlide() {
		var photo = viewList[viewIndex];
		if (!photo) {
			return;
		}
		var src = safeUrl(photo.imageUrl);
		var download = safeUrl(photo.downloadUrl || photo.imageUrl);
		large.src = src;
		large.alt = photo.title || "عکس";
		largeTitle.textContent = photo.title || "";
		countEl.textContent = faNum(viewIndex + 1) + " از " + faNum(viewList.length);
		modalDownload.href = download || src;
		if (photo.downloadName) {
			modalDownload.setAttribute("download", photo.downloadName);
		}
		prevBtn.disabled = viewList.length < 2;
		nextBtn.disabled = viewList.length < 2;
	}

	function openViewer(photos, index) {
		viewList = photos.filter(function (photo) {
			return safeUrl(photo.imageUrl);
		});
		viewIndex = Math.max(0, index);
		showSlide();
		if (typeof viewer.showModal === "function" && !viewer.open) {
			viewer.showModal();
		}
	}

	function step(delta) {
		if (viewList.length < 2) {
			return;
		}
		viewIndex = (viewIndex + delta + viewList.length) % viewList.length;
		showSlide();
	}

	document.getElementById("pa-back").addEventListener("click", function () {
		selectedId = "";
		if (window.history && window.history.replaceState) {
			window.history.replaceState(null, "", window.location.pathname + window.location.search);
		}
		render();
	});
	document.getElementById("pa-close").addEventListener("click", function () {
		viewer.close();
	});
	prevBtn.addEventListener("click", function () {
		step(-1);
	});
	nextBtn.addEventListener("click", function () {
		step(1);
	});
	viewer.addEventListener("click", function (event) {
		if (event.target === viewer) {
			viewer.close();
		}
	});
	document.addEventListener("keydown", function (event) {
		if (!viewer.open) {
			return;
		}
		if (event.key === "ArrowRight") {
			step(-1);
		} else if (event.key === "ArrowLeft") {
			step(1);
		}
	});

	var touchX = 0;
	viewer.addEventListener("touchstart", function (event) {
		touchX = event.changedTouches[0].clientX;
	}, { passive: true });
	viewer.addEventListener("touchend", function (event) {
		var diff = event.changedTouches[0].clientX - touchX;
		if (Math.abs(diff) < 40) {
			return;
		}
		step(diff > 0 ? -1 : 1);
	}, { passive: true });

	search.addEventListener("input", render);
	var initial = window.location.hash.match(/folder=(\d+)/);
	var initialPath = initial ? findPath(folders, initial[1], []) : null;
	if (initialPath) {
		openFolder(initialPath[initialPath.length - 1]);
	} else {
		render();
	}
})();
