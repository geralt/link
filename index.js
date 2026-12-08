var ajaxClient = new rad.ajax();
var isLoading = false;
var selectedTag = null;
var selectedTagName = null;
var searchQuery = '';
var searchTimer = null;

function syncUrlParams(push) {
	var params = new URLSearchParams();
	if (selectedTag !== null) {
		params.set('tagid', String(selectedTag));
	}
	if (searchQuery !== '') {
		params.set('q', searchQuery);
	}
	var queryString = params.toString();
	var nextUrl = window.location.pathname + (queryString ? '?' + queryString : '');
	if (push) {
		window.history.pushState(null, '', nextUrl);
	} else {
		window.history.replaceState(null, '', nextUrl);
	}
}

function highlightActiveTag() {
	var tagNodes = document.querySelectorAll('#tags .container_tag');
	Array.prototype.forEach.call(tagNodes, function(node) {
		var isActive = selectedTag !== null && parseInt(node.getAttribute('data-tag-id'), 10) === selectedTag;
		node.classList.toggle('is_active', isActive);
	});
}

function renderActiveFilters() {
	var container = document.getElementById('active_filters');
	if (!container) {
		return;
	}
	container.innerHTML = '';

	if (selectedTag === null && searchQuery === '') {
		container.hidden = true;
		highlightActiveTag();
		return;
	}

	if (selectedTag !== null) {
		var tagChip = document.createElement('button');
		tagChip.type = 'button';
		tagChip.className = 'filter_chip';
		tagChip.textContent = 'Tag: ' + (selectedTagName || ('#' + selectedTag)) + ' ×';
		tagChip.addEventListener('click', function() {
			selectedTag = null;
			selectedTagName = null;
			syncUrlParams(true);
			loadLinks(true);
		});
		container.appendChild(tagChip);
	}

	if (searchQuery !== '') {
		var searchChip = document.createElement('button');
		searchChip.type = 'button';
		searchChip.className = 'filter_chip';
		searchChip.textContent = 'Search: "' + searchQuery + '" ×';
		searchChip.addEventListener('click', function() {
			searchQuery = '';
			var input = document.getElementById('search_input');
			if (input) {
				input.value = '';
			}
			syncUrlParams(true);
			loadLinks(true);
		});
		container.appendChild(searchChip);
	}

	if (selectedTag !== null && searchQuery !== '') {
		var clearAll = document.createElement('button');
		clearAll.type = 'button';
		clearAll.className = 'filter_clear_all';
		clearAll.textContent = 'Clear all';
		clearAll.addEventListener('click', function() {
			selectedTag = null;
			selectedTagName = null;
			searchQuery = '';
			var input = document.getElementById('search_input');
			if (input) {
				input.value = '';
			}
			syncUrlParams(true);
			loadLinks(true);
		});
		container.appendChild(clearAll);
	}

	container.hidden = false;
	highlightActiveTag();
}

function logout() {
	var token = document.getElementById('csrf_token');
	if (!token) {
		return;
	}
	ajaxClient.post('link.php', {q: 'logout', csrf_token: token.value}, function(response) {
		document.getElementById('login').innerHTML = response;
		document.getElementById('new_link').innerHTML = '';
		loadLinks(true);
	});
}

function process_login(formName, event) {
	if (event) {
		event.preventDefault();
	}
	var form = document.getElementById(formName);
	var data = {q: 'login'};

	Array.prototype.forEach.call(form.elements, function(element) {
		if (!element.name) {
			return;
		}
		if (element.type === 'checkbox') {
			data[element.name] = element.checked ? element.value : '0';
		} else {
			data[element.name] = element.value;
		}
	});

	ajaxClient.post('link.php', data, function(response) {
		document.getElementById('login').innerHTML = response;
		loadNewLinkForm();
		loadLinks(true);
	});
}

function loadNewLinkForm() {
	ajaxClient.get('link.php', 'q=new_link_page', function(response) {
		document.getElementById('new_link').innerHTML = response;
	});
}

function process_new_link(event) {
	if (event) {
		event.preventDefault();
	}
	var form = document.getElementById('new_link_form');
	var data = {q: 'process_new_link'};
	var url = '';
	var title = '';

	Array.prototype.forEach.call(form.elements, function(element) {
		if (!element.name) {
			return;
		}
		if (element.type === 'checkbox') {
			data[element.name] = element.checked ? element.value : '0';
		} else {
			data[element.name] = element.value;
		}
		if (element.name === 'new_link') {
			url = element.value.trim();
		} else if (element.name === 'new_title') {
			title = element.value.trim();
		}
	});

	if (!title) {
		alert('The title field cannot be empty.');
		return;
	}
	if (!url) {
		alert('The link field cannot be empty.');
		return;
	}

	ajaxClient.post('link.php', data, function(response) {
		if (response.length > 0) {
			alert(response);
			return;
		}
		form.reset();
		loadLinks(true);
	});
}

function open_edit_link(linkId) {
	var card = document.querySelector('.container_link[data-link-id="' + linkId + '"]');
	if (!card) {
		return;
	}
	var existingForm = card.querySelector('.edit_link_form');
	if (existingForm) {
		existingForm.remove();
		card.classList.remove('is_editing');
		return;
	}

	var form = document.createElement('form');
	form.className = 'edit_link_form';

	var titleInput = document.createElement('input');
	titleInput.type = 'text';
	titleInput.name = 'title';
	titleInput.maxLength = 200;
	titleInput.required = true;
	titleInput.placeholder = 'title';
	titleInput.value = card.getAttribute('data-title') || '';

	var urlInput = document.createElement('input');
	urlInput.type = 'url';
	urlInput.name = 'url';
	urlInput.required = true;
	urlInput.placeholder = 'https://';
	urlInput.value = card.getAttribute('data-url') || '';

	var descInput = document.createElement('textarea');
	descInput.name = 'description';
	descInput.placeholder = 'description';
	descInput.value = card.getAttribute('data-description') || '';

	var tagsInput = document.createElement('input');
	tagsInput.type = 'text';
	tagsInput.name = 'tags';
	tagsInput.placeholder = 'tag1, tag2';
	tagsInput.value = card.getAttribute('data-tags') || '';

	var footerRow = document.createElement('div');
	footerRow.className = 'edit_form_footer';

	var publicLabel = document.createElement('label');
	publicLabel.className = 'visibility_toggle edit_visibility_toggle';
	var publicCheckbox = document.createElement('input');
	publicCheckbox.type = 'checkbox';
	publicCheckbox.name = 'is_public';
	publicCheckbox.value = '1';
	publicCheckbox.checked = card.getAttribute('data-public') === '1';
	publicLabel.appendChild(publicCheckbox);
	publicLabel.appendChild(document.createTextNode(' Make public'));

	var actionsWrap = document.createElement('div');
	actionsWrap.className = 'edit_form_actions';

	var cancelBtn = document.createElement('button');
	cancelBtn.type = 'button';
	cancelBtn.className = 'edit_cancel_button';
	cancelBtn.textContent = 'Cancel';
	cancelBtn.addEventListener('click', function() {
		form.remove();
		card.classList.remove('is_editing');
	});

	var saveBtn = document.createElement('button');
	saveBtn.type = 'submit';
	saveBtn.className = 'edit_save_button';
	saveBtn.textContent = 'Save';

	actionsWrap.appendChild(cancelBtn);
	actionsWrap.appendChild(saveBtn);
	footerRow.appendChild(publicLabel);
	footerRow.appendChild(actionsWrap);

	form.appendChild(titleInput);
	form.appendChild(urlInput);
	form.appendChild(descInput);
	form.appendChild(tagsInput);
	form.appendChild(footerRow);

	form.addEventListener('submit', function(event) {
		event.preventDefault();
		var token = document.getElementById('csrf_token');
		if (!token) {
			return;
		}
		var payload = {
			q: 'edit_link',
			link_id: linkId,
			title: titleInput.value.trim(),
			url: urlInput.value.trim(),
			description: descInput.value,
			tags: tagsInput.value,
			is_public: publicCheckbox.checked ? '1' : '0',
			csrf_token: token.value
		};
		if (!payload.title) {
			alert('The title field cannot be empty.');
			return;
		}
		if (!payload.url) {
			alert('The link field cannot be empty.');
			return;
		}
		ajaxClient.post('link.php', payload, function(response) {
			if (response !== 'ok') {
				alert(response || 'Unable to update this link.');
				return;
			}
			loadLinks(true);
		});
	});

	card.classList.add('is_editing');
	card.appendChild(form);
	titleInput.focus();
}

function delete_link(linkId) {
	if (!window.confirm('Delete this saved link?')) {
		return;
	}
	var token = document.getElementById('csrf_token');
	if (!token) {
		return;
	}
	ajaxClient.post('link.php', {q: 'delete_link', link_id: linkId, csrf_token: token.value}, function(response) {
		if (response !== 'ok') {
			alert(response || 'Unable to delete this link.');
			return;
		}
		loadLinks(true);
	});
}

function loadLinks(refresh, begin, limit) {
	var offset = begin || 0;
	var pageSize = limit || 10;
	var payload = JSON.stringify({
		begin: offset,
		limit: pageSize,
		tag: selectedTag,
		search: searchQuery
	});

	ajaxClient.get('link.php', 'q=links_page&payload=' + encodeURIComponent(payload), function(response) {
		try {
			var data = JSON.parse(response);
			var links = document.getElementById('links');

			if (refresh) {
				links.innerHTML = data.html;
			} else {
				links.innerHTML += data.html;
			}
			selectedTagName = data.active_tag ? data.active_tag.name : null;
			document.getElementById('total_links_count').textContent = data.paging.total_count;
			document.getElementById('start_offset').textContent = data.paging.begin;
			document.getElementById('end_offset').textContent = data.paging.end;
			renderActiveFilters();
			loadTags();
		} catch (error) {
			console.error('Failed to parse links response:', error);
		} finally {
			isLoading = false;
		}
	}, function() {
		isLoading = false;
	});
}

function loadTags() {
	ajaxClient.get('link.php', 'q=tags_page', function(response) {
		document.getElementById('tags').innerHTML = response;
		highlightActiveTag();
	});
}

function load_tagid_page(tagId) {
	var parsed = parseInt(tagId, 10);
	if (Number.isNaN(parsed)) {
		return;
	}
	if (selectedTag === parsed) {
		selectedTag = null;
		selectedTagName = null;
	} else {
		selectedTag = parsed;
		selectedTagName = null;
	}
	syncUrlParams(true);
	loadLinks(true);
}

function applyUrlFilters() {
	var params = new URLSearchParams(window.location.search);
	var tagId = parseInt(params.get('tagid'), 10);
	selectedTag = Number.isNaN(tagId) ? null : tagId;
	selectedTagName = null;
	searchQuery = (params.get('q') || '').trim();
	var searchInput = document.getElementById('search_input');
	if (searchInput) {
		searchInput.value = searchQuery;
	}
}

function initialize() {
	var networkStatus = document.getElementById('network_status');
	var updateNetworkStatus = function() {
		networkStatus.hidden = navigator.onLine;
	};
	window.addEventListener('online', updateNetworkStatus);
	window.addEventListener('offline', updateNetworkStatus);
	window.addEventListener('link:network-error', function() {
		networkStatus.hidden = false;
	});
	updateNetworkStatus();

	var searchInput = document.getElementById('search_input');
	if (searchInput) {
		searchInput.addEventListener('input', function() {
			clearTimeout(searchTimer);
			searchTimer = setTimeout(function() {
				searchQuery = searchInput.value.trim();
				syncUrlParams(false);
				loadLinks(true);
			}, 250);
		});
	}

	window.addEventListener('popstate', function() {
		applyUrlFilters();
		loadLinks(true);
	});

	if ('serviceWorker' in navigator) {
		navigator.serviceWorker.register('service-worker.js').catch(function(error) {
			console.warn('Service worker registration failed:', error);
		});
	}

	ajaxClient.get('link.php', 'q=login', function(response) {
		document.getElementById('login').innerHTML = response;
		applyUrlFilters();
		loadNewLinkForm();
		loadLinks(true);
	});
}

window.addEventListener('load', initialize);
window.addEventListener('scroll', function() {
	var atPageEnd = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 200;
	if (!atPageEnd || isLoading) {
		return;
	}

	var total = parseInt(document.getElementById('total_links_count').textContent, 10);
	var end = parseInt(document.getElementById('end_offset').textContent, 10);
	var pageSize = Math.min(10, total - end);
	if (pageSize > 0) {
		isLoading = true;
		loadLinks(false, end, pageSize);
	}
});
