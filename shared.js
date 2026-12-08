async function uploadFile(file, extraFields, onProgress, thumbnail) {
  if (!thumbnail) {
    thumbnail = await createThumbnail(file);
  }

  const formData = new FormData();
  formData.append('csrf', document.querySelector('meta[name="csrf-token"]').content);
  formData.append('modified', file.lastModified);

  for (const [name, value] of Object.entries(extraFields)) {
    formData.append(name, value);
  }

  if (thumbnail) {
    formData.append('thumb', thumbnail, 'thumb.jpg');
  }
  formData.append('file', file);

  return sendWithProgress(formData, onProgress);
}

let activeUpload = null;

function cancelUpload() {
  if (activeUpload) {
    activeUpload.abort();
  }
}

function sendWithProgress(formData, onProgress) {
  return new Promise((resolve) => {
    const request = new XMLHttpRequest();
    activeUpload = request;
    request.open('POST', 'upload.php');
    request.addEventListener('loadend', () => { activeUpload = null; });
    request.addEventListener('abort', () => resolve({ error: 'Cancelled', cancelled: true }));

    request.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable) {
        onProgress(Math.round(event.loaded / event.total * 100));
      }
    });

    request.addEventListener('load', () => {
      try {
        resolve(JSON.parse(request.responseText));
      } catch (error) {
        resolve({ error: 'Server error' });
      }
    });

    request.addEventListener('error', () => resolve({ error: 'Network error' }));

    request.send(formData);
  });
}

async function createThumbnail(file) {
  if (file.type.startsWith('audio/')) {
    return null;
  }

  const fileUrl = URL.createObjectURL(file);

  try {
    let picture;

    if (file.type.startsWith('video/')) {
      picture = await loadVideoFrame(fileUrl);
    } else {
      picture = await createImageBitmap(file);
    }

    return await drawSmallJpeg(picture);
  } catch (error) {
    return null;
  } finally {
    URL.revokeObjectURL(fileUrl);
  }
}

function loadVideoFrame(videoUrl) {
  return new Promise((resolve, reject) => {
    const video = document.createElement('video');
    video.muted = true;
    video.playsInline = true;
    video.preload = 'auto';

    video.addEventListener('loadedmetadata', () => {
      if (isFinite(video.duration)) {
        video.currentTime = Math.min(1, video.duration / 2);
      } else {
        video.currentTime = 0.1;
      }
    });

    video.addEventListener('seeked', () => resolve(video));
    video.addEventListener('error', () => reject(new Error('Could not read video')));
    setTimeout(() => reject(new Error('Video took too long')), 8000);

    video.src = videoUrl;
  });
}

// Make image in a Jpeg
function drawSmallJpeg(picture) {
  const MAX_SIZE = 800; // still sharp on phones

  const width = picture.videoWidth || picture.width;
  const height = picture.videoHeight || picture.height;
  const scale = Math.min(1, MAX_SIZE / Math.max(width, height));

  const canvas = document.createElement('canvas');
  canvas.width = Math.round(width * scale);
  canvas.height = Math.round(height * scale);
  canvas.getContext('2d').drawImage(picture, 0, 0, canvas.width, canvas.height);

  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
}

// Phones save through the share sheet (Photos/Gallery)
function isPhone() {
  return window.matchMedia('(pointer: coarse)').matches;
}

function canUseShareSheet(file) {
  return isPhone() && navigator.canShare && navigator.canShare({ files: [file] });
}

async function saveToDevice(file) {
  if (!canUseShareSheet(file)) {
    downloadNormally(file);
    return 'saved';
  }

  try {
    await navigator.share({ files: [file] });
    return 'saved';
  } catch (error) {
    if (error.name === 'NotAllowedError') {
      return 'click';
    }
    return 'cancelled';
  }
}

function downloadNormally(file) {
  const url = URL.createObjectURL(file);
  const link = document.createElement('a');
  link.href = url;
  link.download = file.name;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 10000);
}

const Overlay = {
  element: document.getElementById('overlay'),
  panel: null,
  selected: 0,

  isOpen() {
    return this.panel !== null;
  },

  open(id) {
    for (const panel of this.element.querySelectorAll('.panel')) {
      panel.hidden = (panel.id !== id);
    }
    this.panel = document.getElementById(id);
    this.element.hidden = false;
    document.body.classList.add('has-overlay');

    const rows = this.rows();
    const start = rows.findIndex((row) => row.hasAttribute('data-default'));
    if (start === -1) {
      this.selected = -1;
      rows.forEach((row) => row.classList.remove('is-selected'));
    } else {
      this.select(start);
    }

    const field = this.panel.querySelector('[data-focus]');
    if (field) {
      field.focus();
    }
  },

  close() {
    this.element.hidden = true;
    this.panel = null;
    document.body.classList.remove('has-overlay');
  },

  back() {
    if (this.panel && this.panel.dataset.back) {
      const from = this.panel.id;
      this.open(this.panel.dataset.back);
      // keep the row opened
      const opener = this.rows().findIndex((row) => row.dataset.submenu === from);
      if (opener !== -1) {
        this.select(opener);
      }
    } else {
      this.close();
    }
  },

  rows() {
    return this.panel ? Array.from(this.panel.querySelectorAll('.row:not([hidden])')) : [];
  },

  select(index) {
    const rows = this.rows();
    if (rows.length === 0) {
      return;
    }
    this.selected = (index + rows.length) % rows.length;
    rows.forEach((row, i) => row.classList.toggle('is-selected', i === this.selected));
    rows[this.selected].scrollIntoView({ block: 'nearest' });
  },

  move(step) {
    this.select(this.selected === -1 ? 0 : this.selected + step);
  },

  activate() {
    const row = this.rows()[this.selected];
    if (row) {
      row.click();
    } else {
      this.close();
    }
  },
  
  handleKey(event) {
    const typing = event.target.matches('input, textarea, select');

    if (event.key === 'Escape' || (event.key === 'Backspace' && !typing)) {
      event.preventDefault();
      this.back();
      return true;
    }
    if (typing) {
      return false; // text field handles it
    }

    const row = this.rows()[this.selected];
    const isSetting = row && row.dataset.setting;

    if (event.key === 'ArrowUp') { event.preventDefault(); this.move(-1); return true; }
    if (event.key === 'ArrowDown') { event.preventDefault(); this.move(1); return true; }

    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      const step = event.key === 'ArrowLeft' ? -1 : 1;
      if (isSetting && this.selected !== -1) {
        row.dispatchEvent(new CustomEvent('setting', { detail: step, bubbles: true }));
      } else {
        this.move(step);
      }
      return true;
    }

    // keys pick matching row
    if (/^[0-9*#]$/.test(event.key)) {
      const numbered = this.panel.querySelector('.row[data-key="' + event.key + '"]:not([hidden])');
      if (numbered) {
        event.preventDefault();
        this.select(this.rows().indexOf(numbered));
        numbered.click();
      }
      return true;
    }

    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      if (this.selected === -1) {
        this.select(0); 
      } else {
        this.activate();
      }
      return true;
    }
    return true; // ignore other keys while open
  },
};

if (Overlay.element) {
  Overlay.element.addEventListener('click', (event) => {
    if (event.target === Overlay.element) {
      Overlay.close();
      return;
    }
    // Title bar 
    if (event.target.closest('[data-overlay-back]')) {
      Overlay.back();
      return;
    }
    const themeRow = event.target.closest('[data-theme-pick]');
    if (themeRow) {
      Theme.set(themeRow.dataset.themePick);
      Overlay.back();
      return;
    }
    const opener = event.target.closest('[data-submenu]');
    if (opener) {
      Overlay.open(opener.dataset.submenu);
    }
  });

  // icon themes
  Overlay.element.addEventListener('setting', (event) => {
    if (event.target.dataset.setting === 'theme') {
      Theme.step(event.detail);
    }
  });

  Overlay.element.addEventListener('pointermove', (event) => {
    const row = event.target.closest('.row');
    if (row) {
      const index = Overlay.rows().indexOf(row);
      if (index !== -1 && index !== Overlay.selected) {
        Overlay.select(index);
      }
    }
  });

  document.addEventListener('DOMContentLoaded', () => {
    const startPanel = Overlay.element.querySelector('[data-open-on-load]');
    if (startPanel) {
      Overlay.open(startPanel.id);
    }
  });
}

const Theme = {
  STORAGE_KEY: 'photostash-theme',

  rows() {
    return Array.from(document.querySelectorAll('[data-theme-pick]'));
  },

  current() {
    return document.documentElement.dataset.theme || 'ocean';
  },

  set(name) {
    document.documentElement.dataset.theme = name;
    try {
      localStorage.setItem(this.STORAGE_KEY, name);
    } catch (error) {
      // private browsing: only this page
    }
    this.update();
  },

  step(amount) {
    const names = this.rows().map((row) => row.dataset.themePick);
    if (names.length === 0) {
      return;
    }
    const index = Math.max(0, names.indexOf(this.current()));
    this.set(names[(index + amount + names.length) % names.length]);
  },
  
  update() {
    const name = this.current();
    let label = name;
    for (const row of this.rows()) {
      const isCurrent = row.dataset.themePick === name;
      row.toggleAttribute('data-default', isCurrent);
      row.toggleAttribute('aria-current', isCurrent);
      if (isCurrent) {
        label = row.textContent.replace(/^\d+/, '').trim();
      }
    }
    for (const value of document.querySelectorAll('[data-theme-value]')) {
      value.textContent = label;
    }
  },
};

Theme.update();

let noticeTimer = null;

function showNotice(text, seconds = 3) {
  const notice = document.getElementById('notice');
  if (!notice) {
    return;
  }
  notice.textContent = text;
  clearTimeout(noticeTimer);
  if (seconds > 0) {
    noticeTimer = setTimeout(() => { notice.textContent = ''; }, seconds * 1000);
  }
}

document.addEventListener('click', (event) => {
  const battery = event.target.closest('[data-battery]');
  if (battery) {
    showNotice(battery.title);
  }
});
