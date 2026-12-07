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

	var titleEl = document.getElementById("pa-site-title");
	var subtitleEl = document.getElementById("pa-site-subtitle");
	var tree = document.getElementById("pa-tree");
	var gallery = document.getElementById("pa-gallery");
	var search = document.getElementById("pa-search");
	var empty = document.getElementById("pa-empty");
	var currentTitle = document.getElementById("pa-current-title");
	var currentDescription = document.getElementById("pa-current-description");
	var viewer = document.getElementById("pa-viewer");
	var large = document.getElementById("pa-large");
	var largeTitle = document.getElementById("pa-large-title");
	var modalDownload = document.getElementById("pa-modal-download");
	var folders = cfg.folders || [];
	var selectedId = "all";

	if (titleEl) {
		titleEl.textContent = cfg.title || "آرشیو تصاویر";
	}
	if (subtitleEl) {
		subtitleEl.textContent = cfg.subtitle || "";
	}

	function collect(folder) {
		var photos = (folder.photos || []).slice();
		(folder.children || []).forEach(function (child) {
			photos = photos.concat(collect(child));
		});
		return photos;
	}

	function findFolder(nodes, id) {
		var found = null;
		nodes.forEach(function (node) {
			if (found) {
				return;
			}
			if (String(node.id) === String(id)) {
				found = node;
				return;
			}
			found = findFolder(node.children || [], id);
		});
		return found;
	}

	function makeButton(label, id, depth, count) {
		var button = document.createElement("button");
		button.type = "button";
		button.className = selectedId === String(id) ? "is-active" : "";
		if (depth) {
			button.style.paddingRight = (10 + depth * 16) + "px";
		}
		var icon = document.createElement("span");
		icon.className = "pa-icon";
		icon.textContent = depth ? "📁" : "🗂️";
		var text = document.createElement("span");
		text.textContent = label;
		button.appendChild(icon);
		button.appendChild(text);
		if (count !== undefined) {
			var num = document.createElement("span");
			num.className = "pa-num";
			num.textContent = String(count);
			button.appendChild(num);
		}
		button.addEventListener("click", function () {
			selectedId = String(id);
			renderTree();
			renderGallery();
		});
		return button;
	}

	function renderTree() {
		var total = 0;
		folders.forEach(function (folder) {
			total += collect(folder).length;
		});
		tree.replaceChildren();
		tree.appendChild(makeButton("همه تصاویر", "all", 0, total));

		var add = function (nodes, depth) {
			nodes.forEach(function (folder) {
				tree.appendChild(makeButton(folder.name, folder.id, depth, collect(folder).length));
				add(folder.children || [], depth + 1);
			});
		};
		add(folders, 0);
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

	function selectedPhotos() {
		if (selectedId === "all") {
			var all = [];
			folders.forEach(function (folder) {
				all = all.concat(collect(folder));
			});
			return all;
		}
		var folder = findFolder(folders, selectedId);
		return folder ? collect(folder) : [];
	}

	function show(photo, src, download) {
		large.src = src;
		large.alt = photo.title || "تصویر";
		largeTitle.textContent = photo.title || "تصویر";
		modalDownload.href = download || src;
		if (photo.downloadName) {
			modalDownload.setAttribute("download", photo.downloadName);
		}
		if (typeof viewer.showModal === "function") {
			viewer.showModal();
		}
	}

	function renderGallery() {
		var query = search.value.trim().toLocaleLowerCase("fa");
		var items = selectedPhotos().filter(function (photo) {
			var haystack = [photo.title, photo.description, photo.folderName].filter(Boolean).join(" ");
			return haystack.toLocaleLowerCase("fa").indexOf(query) !== -1;
		});
		var folder = selectedId === "all" ? null : findFolder(folders, selectedId);
		currentTitle.textContent = folder ? folder.name : "همه تصاویر";
		currentDescription.textContent = items.length + " تصویر";
		gallery.replaceChildren();

		items.forEach(function (photo) {
			var src = safeUrl(photo.imageUrl);
			var thumb = safeUrl(photo.thumbUrl || photo.imageUrl);
			var download = safeUrl(photo.downloadUrl || photo.imageUrl);
			if (!src) {
				return;
			}
			var card = document.createElement("article");
			card.className = "pa-card";
			var image = document.createElement("img");
			image.className = "pa-thumb";
			image.loading = "lazy";
			image.alt = photo.title || "تصویر";
			image.src = thumb || src;
			image.addEventListener("error", function () {
				if (image.dataset.fallback !== "1" && src && image.src !== src) {
					image.dataset.fallback = "1";
					image.src = src;
					return;
				}
				image.removeAttribute("src");
				image.alt = "این تصویر نمایش داده نشد";
			});
			image.addEventListener("click", function () {
				show(photo, src, download);
			});

			var info = document.createElement("div");
			info.className = "pa-info";
			var heading = document.createElement("p");
			heading.className = "pa-title";
			heading.textContent = photo.title || "بدون عنوان";
			var meta = document.createElement("div");
			meta.className = "pa-meta";
			meta.textContent = photo.description || photo.folderName || "";
			var actions = document.createElement("div");
			actions.className = "pa-actions";
			var view = document.createElement("button");
			view.type = "button";
			view.className = "pa-btn pa-view";
			view.textContent = "مشاهده";
			view.addEventListener("click", function () {
				show(photo, src, download);
			});
			var link = document.createElement("a");
			link.className = "pa-btn pa-download";
			link.textContent = "دانلود";
			link.href = download || src;
			link.target = "_blank";
			link.rel = "noopener";
			if (photo.downloadName) {
				link.setAttribute("download", photo.downloadName);
			}
			actions.appendChild(view);
			actions.appendChild(link);
			info.appendChild(heading);
			info.appendChild(meta);
			info.appendChild(actions);
			card.appendChild(image);
			card.appendChild(info);
			gallery.appendChild(card);
		});

		empty.hidden = gallery.children.length > 0;
	}

	document.getElementById("pa-close").addEventListener("click", function () {
		viewer.close();
	});
	viewer.addEventListener("click", function (event) {
		if (event.target === viewer) {
			viewer.close();
		}
	});
	search.addEventListener("input", renderGallery);
	renderTree();
	renderGallery();
})();
