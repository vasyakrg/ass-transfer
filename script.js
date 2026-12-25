// CodeMirror 5 initialization with auto-detection
// Common variables and functions are imported from common.js

let selectedFiles = [];

function renderSelectedFiles() {
	const list = document.getElementById('fileList');
	if (!list) return;

	list.innerHTML = '';
	selectedFiles.forEach((file, index) => {
		const item = document.createElement('li');
		item.className = 'file-item';

		const name = document.createElement('span');
		name.className = 'file-name';
		name.textContent = `${file.name} (${formatFileSize(file.size)})`;

		const removeBtn = document.createElement('button');
		removeBtn.type = 'button';
		removeBtn.className = 'file-remove';
		removeBtn.textContent = 'Удалить';
		removeBtn.addEventListener('click', () => {
			selectedFiles.splice(index, 1);
			renderSelectedFiles();
		});

		item.appendChild(name);
		item.appendChild(removeBtn);
		list.appendChild(item);
	});
}

function addSelectedFiles(fileList) {
	const incoming = Array.from(fileList || []);
	if (incoming.length === 0) return;

	if (selectedFiles.length + incoming.length > MAX_FILES) {
		showNotification(`Можно прикрепить не более ${MAX_FILES} файлов`, 'warning');
		return;
	}

	const tooBig = incoming.find(file => file.size > MAX_FILE_SIZE);
	if (tooBig) {
		showNotification(`Файл "${tooBig.name}" превышает 25 МБ`, 'warning');
		return;
	}

	selectedFiles.push(...incoming);
	renderSelectedFiles();
}

function clearSelectedFiles() {
	selectedFiles = [];
	const fileInput = document.getElementById('fileInput');
	if (fileInput) fileInput.value = '';
	renderSelectedFiles();
}

// Initialize CodeMirror 5 editor
function initEditor() {
	const textarea = document.getElementById('editor');

	editor = CodeMirror.fromTextArea(textarea, {
		mode: 'text/plain',
		theme: 'monokai',
		lineNumbers: true,
		autoCloseBrackets: true,
		matchBrackets: true,
		indentUnit: 4,
		tabSize: 4,
		indentWithTabs: false,
		lineWrapping: true,
		foldGutter: true,
		gutters: ['CodeMirror-linenumbers', 'CodeMirror-foldgutter'],
		extraKeys: {
			'Ctrl-Space': 'autocomplete'
		}
	});

	editor.setSize('100%', '400px');

	// Auto-detect language on content change
	editor.on('change', function () {
		if (currentLanguage === 'auto') {
			const content = editor.getValue();
			const detectedLang = detectLanguage(content);
			if (detectedLang !== 'text') {
				updateLanguage(detectedLang);
				updateLanguageSelection(detectedLang);
			}
		}
	});

	// Auto-detect language on initial load
	if (currentLanguage === 'auto') {
		const content = editor.getValue();
		const detectedLang = detectLanguage(content);
		if (detectedLang !== 'text') {
			updateLanguage(detectedLang);
			updateLanguageSelection(detectedLang);
		}
	}
}



// Update language selection
function updateLanguageSelection(detectedLang) {
	const languageSelect = document.getElementById('language');
	if (languageSelect) {
		languageSelect.value = detectedLang;
	}
}

// Handle language selection change
function onLanguageChange() {
	const languageSelect = document.getElementById('language');
	if (languageSelect) {
		const selectedLanguage = languageSelect.value;
		updateLanguage(selectedLanguage);
	}
}

// Create note
async function createNote() {
	const content = editor.getValue();
	const languageSelect = document.getElementById('language');
	const expirationSelect = document.getElementById('expiration');
	const language = languageSelect ? languageSelect.value : 'auto';
	const expiration = expirationSelect ? parseInt(expirationSelect.value) : 0;

	if (!content.trim() && selectedFiles.length === 0) {
		showNotification('Пожалуйста, введите содержимое заметки или прикрепите файл', 'warning');
		return;
	}

	const saveBtn = document.getElementById('saveBtn');
	const saveBtnText = saveBtn ? saveBtn.textContent : '';
	if (saveBtn) {
		saveBtn.disabled = true;
		saveBtn.textContent = 'Создание...';
	}

	try {
		let response;
		if (selectedFiles.length > 0) {
			const formData = new FormData();
			formData.append('action', 'create');
			formData.append('content', content);
			formData.append('language', language);
			formData.append('expiration', expiration);
			selectedFiles.forEach(file => formData.append('files[]', file, file.name));

			response = await fetch('api.php', {
				method: 'POST',
				body: formData
			});
		} else {
			response = await fetch('api.php', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
				},
				body: JSON.stringify({
					action: 'create',
					content: content,
					language: language,
					expiration: expiration
				})
			});
		}

		const data = await response.json();
		debugLog('API Response:', data);

		if (data.success) {
			const noteUrl = `${window.location.origin}/view.php?id=${data.id}`;
			const generatedLink = document.getElementById('generatedLink');
			const resultContainer = document.getElementById('result');

			if (generatedLink) generatedLink.value = noteUrl;
			if (resultContainer) resultContainer.style.display = 'block';

			// Clear editor
			editor.setValue('');
			clearSelectedFiles();

			// Reset language to auto
			if (languageSelect) languageSelect.value = 'auto';
			currentLanguage = 'auto';
			editor.setOption('mode', 'text/plain');
		} else {
			showNotification('Ошибка при создании заметки: ' + (data.error || data.message), 'error');
		}
	} catch (error) {
		debugLog('Error:', error);
		showNotification('Ошибка при создании заметки', 'error');
	} finally {
		if (saveBtn) {
			saveBtn.disabled = false;
			saveBtn.textContent = saveBtnText;
		}
	}
}

// Copy URL to clipboard
function copyUrl() {
	const urlInput = document.getElementById('generatedLink');
	if (!urlInput) return;

	urlInput.select();
	urlInput.setSelectionRange(0, 99999);

	try {
		document.execCommand('copy');
		showNotification('Ссылка скопирована в буфер обмена!', 'success');
	} catch (err) {
		debugLog('Failed to copy: ', err);
		showNotification('Не удалось скопировать ссылку', 'error');
	}
}

// Share note
function shareNote() {
	const urlInput = document.getElementById('generatedLink');
	if (!urlInput) return;

	const url = urlInput.value;

	if (navigator.share) {
		navigator.share({
			title: 'PassTransfer - Заметка',
			text: 'Вам отправлена заметка через PassTransfer',
			url: url
		});
	} else {
		copyUrl();
	}
}

// Clear editor
function clearEditor() {
	// Clear editor content
	editor.setValue('');
	clearSelectedFiles();

	// Reset language to auto
	const languageSelect = document.getElementById('language');
	if (languageSelect) {
		languageSelect.value = 'auto';
	}

	// Reset editor mode to plain text
	currentLanguage = 'auto';
	editor.setOption('mode', 'text/plain');

	// Focus editor for better UX
	editor.focus();
}

// Share to social platform
function shareToSocialPlatform(platform) {
	const urlInput = document.getElementById('generatedLink');
	if (!urlInput) return;

	const url = urlInput.value;
	const text = 'Вам отправлена заметка через PassTransfer';
	const encodedUrl = encodeURIComponent(url);
	const encodedText = encodeURIComponent(text);

	let shareUrl = '';

	switch (platform) {
		case 'telegram':
			shareUrl = `https://t.me/share/url?url=${encodedUrl}&text=${encodedText}`;
			break;
		case 'whatsapp':
			shareUrl = `https://wa.me/?text=${encodedText}%20${encodedUrl}`;
			break;
		case 'email':
			shareUrl = `mailto:?subject=${encodedText}&body=${encodedText}%0A%0A${encodedUrl}`;
			break;
		default:
			showNotification('Неподдерживаемая платформа', 'error');
			return;
	}

	if (shareUrl) {
		window.open(shareUrl, '_blank');
		showNotification(`Открываю ${platform.charAt(0).toUpperCase() + platform.slice(1)}...`, 'info');
	}
}

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function () {
	initEditor();

	// Add event listeners with checks
	const languageSelect = document.getElementById('language');
	const saveBtn = document.getElementById('saveBtn');
	const clearBtn = document.getElementById('clearBtn');
	const copyBtn = document.getElementById('copyBtn');
	const shareBtn = document.getElementById('shareBtn');
	const fileInput = document.getElementById('fileInput');

	if (languageSelect) languageSelect.addEventListener('change', onLanguageChange);
	if (fileInput) fileInput.addEventListener('change', () => {
		addSelectedFiles(fileInput.files);
		fileInput.value = '';
	});
	if (saveBtn) saveBtn.addEventListener('click', createNote);
	if (clearBtn) clearBtn.addEventListener('click', clearEditor);
	if (copyBtn) copyBtn.addEventListener('click', copyUrl);
	if (shareBtn) shareBtn.addEventListener('click', shareNote);

	// Add event listeners for social share buttons
	const shareOptions = document.querySelectorAll('.share-option');
	shareOptions.forEach(button => {
		button.addEventListener('click', () => {
			const platform = button.getAttribute('data-platform');
			shareToSocialPlatform(platform);
		});
	});
});
