(() => {
  'use strict';

  const STORAGE_THEME = 'omnifetch_theme';
  const STORAGE_HISTORY = 'omnifetch_history';
  const MAX_HISTORY = 10;

  const PLATFORMS = [
    { id: 'youtube', name: 'YouTube', hosts: ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'music.youtube.com'] },
    { id: 'instagram', name: 'Instagram', hosts: ['instagram.com', 'www.instagram.com', 'instagr.am'] },
    { id: 'facebook', name: 'Facebook', hosts: ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.watch', 'web.facebook.com'] },
    { id: 'twitter', name: 'Twitter / X', hosts: ['twitter.com', 'www.twitter.com', 'mobile.twitter.com', 'x.com', 'www.x.com'] },
    { id: 'tiktok', name: 'TikTok', hosts: ['tiktok.com', 'www.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com', 'm.tiktok.com'] },
    { id: 'pinterest', name: 'Pinterest', hosts: ['pinterest.com', 'www.pinterest.com', 'pin.it'] },
    { id: 'vimeo', name: 'Vimeo', hosts: ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'] },
    { id: 'dailymotion', name: 'Dailymotion', hosts: ['dailymotion.com', 'www.dailymotion.com', 'dai.ly'] },
  ];

  const DIRECT_EXTS = ['.mp4', '.webm', '.mp3', '.m4a', '.jpg', '.jpeg', '.png', '.webp'];

  // Theme initialization
  const root = document.documentElement;
  const savedTheme = localStorage.getItem(STORAGE_THEME) || 'dark';
  root.setAttribute('data-theme', savedTheme);

  const themeBtn = document.getElementById('theme-toggle');
  if (themeBtn) {
    const updateThemeLabel = (t) => {
      themeBtn.textContent = t === 'dark' ? 'Light' : 'Dark';
      themeBtn.setAttribute('aria-label', `Switch to ${t === 'dark' ? 'light' : 'dark'} theme`);
    };
    updateThemeLabel(savedTheme);
    themeBtn.addEventListener('click', () => {
      const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      localStorage.setItem(STORAGE_THEME, next);
      updateThemeLabel(next);
    });
  }

  // Downloader elements (only present on pages with the downloader widget)
  const form = document.getElementById('fetch-form');
  const urlInput = document.getElementById('url-input');
  const pasteBtn = document.getElementById('paste-btn');
  const clearBtn = document.getElementById('clear-btn');
  const fetchBtn = document.getElementById('fetch-btn');
  const platformBadge = document.getElementById('platform-badge');
  const statusBox = document.getElementById('status-box');
  const resultCard = document.getElementById('result-card');
  const historyList = document.getElementById('history-list');
  const clearHistoryBtn = document.getElementById('clear-history-btn');

  if (!form || !urlInput) return;

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  function detectPlatform(rawUrl) {
    try {
      const parsed = new URL(rawUrl.trim());
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return null;
      const host = parsed.hostname.toLowerCase();
      for (const p of PLATFORMS) {
        if (p.hosts.includes(host)) return p;
      }
      const path = parsed.pathname.toLowerCase();
      if (DIRECT_EXTS.some((ext) => path.endsWith(ext))) {
        return { id: 'direct', name: 'Direct Media URL' };
      }
      return null;
    } catch {
      return null;
    }
  }

  function updatePlatformBadge() {
    const detected = detectPlatform(urlInput.value);
    if (detected) {
      platformBadge.textContent = detected.name;
      platformBadge.hidden = false;
    } else {
      platformBadge.textContent = '';
      platformBadge.hidden = true;
    }
  }

  function setStatus(type, message) {
    statusBox.className = 'status-box visible' + (type === 'error' ? ' error' : '');
    statusBox.innerHTML = '';
    if (type === 'loading') {
      const spinner = document.createElement('span');
      spinner.className = 'spinner';
      spinner.setAttribute('aria-hidden', 'true');
      statusBox.appendChild(spinner);
    }
    const text = document.createElement('span');
    text.textContent = message;
    statusBox.appendChild(text);
  }

  function clearStatus() {
    statusBox.className = 'status-box';
    statusBox.innerHTML = '';
  }

  function saveHistory(item) {
    try {
      const list = JSON.parse(localStorage.getItem(STORAGE_HISTORY) || '[]');
      const filtered = list.filter((x) => x.url !== item.url);
      filtered.unshift(item);
      localStorage.setItem(STORAGE_HISTORY, JSON.stringify(filtered.slice(0, MAX_HISTORY)));
      renderHistory();
    } catch {
      // Ignore storage quota errors
    }
  }

  function renderHistory() {
    if (!historyList) return;
    let list = [];
    try {
      list = JSON.parse(localStorage.getItem(STORAGE_HISTORY) || '[]');
    } catch {
      list = [];
    }
    historyList.innerHTML = '';
    if (list.length === 0) {
      const empty = document.createElement('p');
      empty.style.cssText = 'color:var(--text-muted);font-size:0.84rem;margin:0;';
      empty.textContent = 'No recent downloads yet.';
      historyList.appendChild(empty);
      return;
    }
    for (const item of list) {
      const row = document.createElement('div');
      row.className = 'history-item';

      const title = document.createElement('span');
      title.className = 'history-title';
      title.textContent = `${item.platform || 'Media'} — ${item.title || item.url}`;

      const reuseBtn = document.createElement('button');
      reuseBtn.type = 'button';
      reuseBtn.className = 'mini-btn';
      reuseBtn.textContent = 'Load';
      reuseBtn.addEventListener('click', () => {
        urlInput.value = item.url;
        updatePlatformBadge();
        form.dispatchEvent(new Event('submit', { cancelable: true }));
      });

      row.appendChild(title);
      row.appendChild(reuseBtn);
      historyList.appendChild(row);
    }
  }

  function renderResult(data, sourceUrl) {
    resultCard.innerHTML = '';
    resultCard.className = 'card result-card visible';

    const header = document.createElement('div');
    header.className = 'media-header';

    if (data.thumbnail) {
      const img = document.createElement('img');
      img.className = 'media-thumb';
      img.src = data.thumbnail;
      img.alt = data.title || 'Media thumbnail';
      img.loading = 'lazy';
      header.appendChild(img);
    }

    const info = document.createElement('div');
    info.className = 'media-info';

    const titleEl = document.createElement('h2');
    titleEl.textContent = data.title || 'Media Download';

    const subEl = document.createElement('div');
    subEl.className = 'media-sub';
    const parts = [data.platform_name || data.platform || 'Media'];
    if (data.duration_formatted && data.duration_formatted !== 'Unknown') {
      parts.push(`Duration: ${data.duration_formatted}`);
    }
    if (data.cached) {
      parts.push('Cached');
    }
    subEl.textContent = parts.join(' • ');

    info.appendChild(titleEl);
    info.appendChild(subEl);
    header.appendChild(info);
    resultCard.appendChild(header);

    const grid = document.createElement('div');
    grid.className = 'formats-grid';

    for (const fmt of data.formats || []) {
      const item = document.createElement('div');
      item.className = 'format-item';

      const meta = document.createElement('div');
      meta.className = 'format-meta';

      const strong = document.createElement('strong');
      strong.textContent = `${fmt.format} • ${fmt.quality}`;

      const span = document.createElement('span');
      span.textContent = [fmt.type, fmt.size].filter(Boolean).join(' • ');

      meta.appendChild(strong);
      meta.appendChild(span);

      const dl = document.createElement('a');
      dl.className = 'dl-btn';
      dl.href = `/api/download.php?url=${encodeURIComponent(fmt.url)}`;
      dl.target = '_blank';
      dl.rel = 'noopener noreferrer';
      dl.textContent = 'Download';
      dl.addEventListener('click', () => {
        saveHistory({
          url: sourceUrl,
          title: data.title || 'Media Download',
          platform: data.platform_name || data.platform || 'Media',
          ts: Date.now(),
        });
      });

      item.appendChild(meta);
      item.appendChild(dl);
      grid.appendChild(item);
    }

    resultCard.appendChild(grid);
  }

  urlInput.addEventListener('input', updatePlatformBadge);

  if (pasteBtn) {
    pasteBtn.addEventListener('click', async () => {
      try {
        const text = await navigator.clipboard.readText();
        if (text) {
          urlInput.value = text.trim();
          updatePlatformBadge();
          urlInput.focus();
        }
      } catch {
        setStatus('error', 'Clipboard access denied. Please paste manually.');
      }
    });
  }

  if (clearBtn) {
    clearBtn.addEventListener('click', () => {
      urlInput.value = '';
      updatePlatformBadge();
      clearStatus();
      resultCard.className = 'card result-card';
      resultCard.innerHTML = '';
      urlInput.focus();
    });
  }

  urlInput.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && clearBtn) {
      clearBtn.click();
    }
  });

  if (clearHistoryBtn) {
    clearHistoryBtn.addEventListener('click', () => {
      localStorage.removeItem(STORAGE_HISTORY);
      renderHistory();
    });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const rawUrl = urlInput.value.trim();
    if (!rawUrl) {
      setStatus('error', 'Please paste a media URL first.');
      return;
    }

    fetchBtn.disabled = true;
    resultCard.className = 'card result-card';
    setStatus('loading', 'Fetching media metadata...');

    try {
      const res = await fetch('/api/metadata.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ url: rawUrl }),
      });

      const json = await res.json();
      if (!res.ok || !json.ok) {
        setStatus('error', json.error || 'Unable to process this URL.');
        return;
      }

      clearStatus();
      renderResult(json.data, rawUrl);
    } catch {
      setStatus('error', 'Network error. Please check your connection and try again.');
    } finally {
      fetchBtn.disabled = false;
    }
  });

  // Session Cookies Upload Management
  const cookiesFileInput = document.getElementById('cookies-file');
  const cookiesUploadBtn = document.getElementById('cookies-upload-btn');
  const cookiesClearBtn = document.getElementById('cookies-clear-btn');
  const cookiesBadge = document.getElementById('cookies-badge');
  const cookiesStatus = document.getElementById('cookies-status');

  function updateCookiesUI(summary, statusMsg = '', statusType = '') {
    if (cookiesBadge) {
      const count = summary?.count || 0;
      if (count > 0) {
        const domains = (summary.domains || []).slice(0, 3).join(', ');
        cookiesBadge.textContent = `${count} active${domains ? ` (${domains})` : ''}`;
        cookiesBadge.className = 'cookies-badge active';
      } else {
        cookiesBadge.textContent = 'None loaded';
        cookiesBadge.className = 'cookies-badge';
      }
    }
    if (cookiesClearBtn) {
      cookiesClearBtn.hidden = !(summary && summary.count > 0);
    }
    if (cookiesStatus) {
      cookiesStatus.textContent = statusMsg;
      cookiesStatus.className = 'cookies-status' + (statusType ? ` ${statusType}` : '');
    }
  }

  async function loadCookiesStatus() {
    if (!cookiesBadge) return;
    try {
      const res = await fetch('/api/cookies.php');
      const json = await res.json();
      if (res.ok && json.ok) {
        updateCookiesUI(json.summary);
      }
    } catch {
      // Ignore initial status error
    }
  }

  if (cookiesUploadBtn && cookiesFileInput) {
    cookiesUploadBtn.addEventListener('click', async () => {
      const file = cookiesFileInput.files?.[0];
      if (!file) {
        updateCookiesUI(null, 'Please choose a Netscape cookies.txt file first.', 'error');
        return;
      }
      if (file.size > 65536) {
        updateCookiesUI(null, 'Cookie file exceeds the 64 KB limit.', 'error');
        return;
      }

      cookiesUploadBtn.disabled = true;
      updateCookiesUI(null, 'Uploading and validating cookies...', '');

      try {
        const fd = new FormData();
        fd.append('cookies_file', file);
        const res = await fetch('/api/cookies.php', {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrfToken },
          body: fd,
        });
        const json = await res.json();
        if (!res.ok || !json.ok) {
          updateCookiesUI({ count: 0, domains: [] }, json.error || 'Failed to load cookies.', 'error');
          return;
        }
        cookiesFileInput.value = '';
        updateCookiesUI(json.summary, `Loaded ${json.summary.count} session cookie(s).`, 'success');
      } catch {
        updateCookiesUI(null, 'Network error while uploading cookies.', 'error');
      } finally {
        cookiesUploadBtn.disabled = false;
      }
    });
  }

  if (cookiesClearBtn) {
    cookiesClearBtn.addEventListener('click', async () => {
      cookiesClearBtn.disabled = true;
      try {
        const res = await fetch('/api/cookies.php', {
          method: 'DELETE',
          headers: { 'X-CSRF-Token': csrfToken },
        });
        const json = await res.json();
        if (res.ok && json.ok) {
          updateCookiesUI(json.summary, 'Session cookies cleared.', '');
        }
      } catch {
        updateCookiesUI(null, 'Failed to clear session cookies.', 'error');
      } finally {
        cookiesClearBtn.disabled = false;
      }
    });
  }

  renderHistory();
  loadCookiesStatus();
})();
