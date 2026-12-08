const items = JSON.parse(document.getElementById('items').textContent);
const body = document.body;
const counter = document.getElementById('counter');
const topTitle = document.getElementById('topTitle');
const folderName = topTitle.textContent;
const single = document.getElementById('single');
const mediaContainer = document.getElementById('media');
const title = document.getElementById('title');
const mediaDate = document.getElementById('mediaDate');
const badge = document.getElementById('badge');
const styleBadge = document.getElementById('styleBadge');
const specs = document.getElementById('specs');
const arrowPrev = document.getElementById('arrowPrev');
const arrowNext = document.getElementById('arrowNext');
const emptyMsg = document.getElementById('empty');
const indexView = document.getElementById('index');
const grid = document.getElementById('grid');
const indexInfo = document.getElementById('indexInfo');
const player = document.getElementById('player');
const playButton = document.getElementById('play');
const progress = document.getElementById('progress');
const timeLeft = document.getElementById('timeLeft');
const timeRight = document.getElementById('timeRight');
const middle = document.getElementById('middle');
const fileInput = document.getElementById('fileInput');
const audioScreen = document.getElementById('audioScreen');
const idNumber = document.getElementById('idNumber');

const KIND_LABEL = { photo: 'PHOTO', video: 'MOVIE', audio: 'VOICE NOTE' };
const MAX_FILE_SIZE = 5000 * 1024 * 1024; // 5 GB

let current = -1; // index of the file on screen
let view = 'single'; // 'single' or 'index'
let details = {}; // resolution and length, filled in once loaded
let renderedPage = null; // page/layout key of the tiles in the grid
const loadedFiles = new Map();

const actions = {
  menu: () => Overlay.isOpen() ? Overlay.close() : openMenu(),
  play: () => playPause(),
  prev: () => Overlay.isOpen() ? Overlay.move(-1) : step(-1),
  next: () => Overlay.isOpen() ? Overlay.move(1) : step(1),
  middle: () => Overlay.isOpen() ? Overlay.activate() : openMenu(),

  'toggle-view': () => { Overlay.close(); setView(view === 'index' ? 'single' : 'index'); },
  transfer: () => { Overlay.close(); fileInput.click(); },
  save: () => { Overlay.close(); saveCurrent(); },
  rename: () => openRename(),
  delete: () => openDelete(),
  info: () => openInfo(),
  full: () => { Overlay.close(); enterFullScreen(); },
  logout: () => document.getElementById('logoutForm').submit(),
  close: () => Overlay.close(),
  back: () => Overlay.back(),

  'confirm-delete': () => confirmDelete(),
  'cancel-transfer': () => { transferCancelled = true; cancelUpload(); },
  'message-ok': () => { Overlay.close(); if (reloadAfterMessage) location.reload(); },
  'exit-full': () => exitFullScreen(),
};

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-action]');
  if (button && actions[button.dataset.action]) {
    actions[button.dataset.action]();
  }
});

// The middle key says OK while a menu is open
new MutationObserver(() => {
  middle.textContent = body.classList.contains('has-overlay') ? 'OK' : 'Menu';
}).observe(body, { attributes: true, attributeFilter: ['class'] });

// Keyboard shortcuts
document.addEventListener('keydown', (event) => {
  if (event.ctrlKey || event.metaKey || event.altKey) {
    return;
  }
  if (Overlay.isOpen()) {
    Overlay.handleKey(event);
    return;
  }
  if (event.target.matches('input, textarea, select')) {
    return;
  }

  const key = event.key;

  if (key === 'ArrowLeft' || key === 'ArrowRight') {
    event.preventDefault();
    step(key === 'ArrowLeft' ? -1 : 1);
  } else if (view === 'index' && (key === 'ArrowUp' || key === 'ArrowDown')) {
    event.preventDefault();
    step((key === 'ArrowUp' ? -1 : 1) * layout().columns);
  } else if (view === 'index' && (key === 'PageUp' || key === 'PageDown')) {
    event.preventDefault();
    step((key === 'PageUp' ? -1 : 1) * layout().perPage);
  } else if (key === 'Enter') {
    event.preventDefault();
    if (view === 'index') {
      setView('single');
    } else {
      playPause();
    }
  } else if (key === 'Escape') {
    if (body.classList.contains('is-full')) {
      exitFullScreen();
    } else if (view === 'index') {
      setView('single');
    }
  }
});

// Move forward or back by 'amount' files
function step(amount) {
  if (items.length === 0) {
    return;
  }
  const target = Math.max(0, Math.min(items.length - 1, current + amount));
  if (view === 'index') {
    current = target;
    renderIndex();
  } else {
    show(target);
  }
}

function setView(newView) {
  view = newView;
  body.dataset.view = view;
  rememberView();

  if (view === 'index') {
    stopMedia();
    audioScreen.hidden = true;
    single.hidden = true;
    indexView.hidden = items.length === 0;
    renderIndex();
  } else {
    indexView.hidden = true;
    single.hidden = items.length === 0;
    if (items.length > 0) {
      const index = current;
      current = -1;
      show(index);
    }
    topTitle.textContent = folderName;
  }
  updatePlayer();
}

function show(index) {
  if (items.length === 0) {
    return;
  }
  index = Math.max(0, Math.min(items.length - 1, index));
  if (index === current && mediaContainer.childElementCount > 0) {
    return;
  }

  stopMedia();
  current = index;
  details = {};

  const item = items[current];
  const url = 'file.php?id=' + item.id;

  counter.textContent = pad(current + 1) + '/' + pad(items.length);
  idNumber.textContent = '100-' + String(current + 1).padStart(4, '0'); // camera style number
  title.textContent = item.title;
  mediaDate.textContent = item.date + ' ' + item.time;
  badge.textContent = KIND_LABEL[item.kind];
  badge.className = 'label label-' + item.kind;
  audioScreen.hidden = (item.kind !== 'audio');
  styleBadge.textContent = item.label;
  styleBadge.className = styleLabelClass(item);
  arrowPrev.hidden = (current === 0);
  arrowNext.hidden = (current === items.length - 1);
  updateSpecs();
  remember(item.id);

  if (item.kind === 'photo') {
    // First Thumbnail, then swap full photo
    const image = document.createElement('img');
    image.alt = '';
    image.draggable = false;
    image.src = item.hasThumb ? url + '&thumb=1' : url;

    const full = new Image();
    full.addEventListener('load', () => {
      if (items[current] !== item) {
        return;
      }
      image.src = full.src;
      details.resolution = full.naturalWidth + 'x' + full.naturalHeight;
      updateSpecs();
    });
    full.src = url;
    mediaContainer.replaceChildren(image);

  } else if (item.kind === 'video') {
    const video = document.createElement('video');
    video.playsInline = true;
    video.preload = 'metadata';
    if (item.hasThumb) {
      video.poster = url + '&thumb=1';
    }
    video.addEventListener('loadedmetadata', () => {
      details.resolution = video.videoWidth + 'x' + video.videoHeight;
      updateSpecs();
    });
    showLengthOf(video);
    watchMedia(video);
    video.src = url;
    mediaContainer.replaceChildren(video);

  } else {
    // Audio
    const audio = document.createElement('audio');
    audio.preload = 'metadata';
    showLengthOf(audio);
    watchMedia(audio);
    audio.src = url;
    mediaContainer.replaceChildren(audio);
  }

  updatePlayer();
}

function updateSpecs() {
  const item = items[current];
  specs.textContent = [item.ext, details.resolution, details.length, item.size].filter(Boolean).join('  ');
}

// Tap/swipe to move both ways.
let pointerStart = null;

single.addEventListener('pointerdown', (event) => {
  pointerStart = { x: event.clientX, y: event.clientY };
});

single.addEventListener('pointerup', (event) => {
  if (!pointerStart || event.target.closest('button')) {
    pointerStart = null;
    return;
  }
  const moveX = event.clientX - pointerStart.x;
  const moveY = event.clientY - pointerStart.y;
  pointerStart = null;

  if (Math.abs(moveX) > 40 && Math.abs(moveX) > Math.abs(moveY)) {
    show(current + (moveX < 0 ? 1 : -1));
    return;
  }

  const box = single.getBoundingClientRect();
  const where = (event.clientX - box.left) / box.width;

  if (where < 0.25) {
    show(current - 1);
  } else if (where > 0.75) {
    show(current + 1);
  } else {
    playPause();
  }
});

single.addEventListener('dragstart', (event) => event.preventDefault());

// How many tiles fit per device
function layout() {
  if (window.matchMedia('(max-width: 700px)').matches) {
    return { columns: 3, rows: 0, perPage: items.length || 1, paged: false };
  }
  const box = indexView.getBoundingClientRect();
  const columns = Math.max(3, Math.round(box.width / 230));
  const rows = Math.max(2, Math.round(box.height / 230));
  return { columns, rows, perPage: columns * rows, paged: true };
}

function renderIndex() {
  if (view !== 'index' || items.length === 0) {
    return;
  }
  const { columns, rows, perPage, paged } = layout();
  const page = Math.floor(current / perPage);
  const first = page * perPage;
  const pageKey = [page, columns, rows].join('/');

  // Only rebuild the tiles when the page or layout changes
  if (pageKey !== renderedPage) {
    renderedPage = pageKey;
    grid.style.setProperty('--columns', columns);
    grid.style.setProperty('--rows', paged ? rows : 'auto');
    grid.replaceChildren(...items.slice(first, first + perPage).map((item, i) => makeTile(item, first + i)));
  }

  for (const tile of grid.children) {
    const isCurrent = Number(tile.dataset.index) === current;
    tile.classList.toggle('is-selected', isCurrent);
    if (isCurrent && !paged) {
      tile.scrollIntoView({ block: 'nearest' });
    }
  }

  const pages = Math.ceil(items.length / perPage);
  counter.textContent = paged ? 'P.' + (page + 1) + '/' + pages : pad(current + 1) + '/' + pad(items.length);
  topTitle.textContent = 'Index';

  const item = items[current];
  remember(item.id);
  indexInfo.textContent = pad(current + 1) + ' ' + item.title.toUpperCase() + '  ' + item.date + ' ' + item.time + '  ' + item.ext;
}

function makeTile(item, index) {
  const tile = document.createElement('button');
  tile.type = 'button';
  tile.className = 'tile tile-' + item.kind;
  tile.dataset.index = index;
  tile.setAttribute('aria-label', item.name);

  if (item.kind === 'audio') {
    tile.innerHTML = document.getElementById('iconNote').innerHTML;
  } else if (item.hasThumb) {
    const image = document.createElement('img');
    image.src = 'file.php?id=' + item.id + '&thumb=1';
    image.alt = '';
    image.loading = 'lazy';
    image.draggable = false;
    tile.append(image);
  } else {
    tile.innerHTML = '<span class="tile-kind"></span>';
    tile.firstChild.textContent = KIND_LABEL[item.kind];
  }

  const number = document.createElement('span');
  number.className = 'tile-no';
  number.textContent = pad(index + 1);
  tile.append(number);

  const tags = document.createElement('span');
  tags.className = 'tile-tags';

  const kindLabel = document.createElement('span');
  kindLabel.className = 'label label-' + item.kind;
  kindLabel.textContent = KIND_LABEL[item.kind];

  const styleLabel = document.createElement('span');
  styleLabel.className = styleLabelClass(item);
  styleLabel.textContent = item.label;

  tags.append(kindLabel, styleLabel);
  tile.append(tags);

  tile.addEventListener('click', () => {
    current = index;
    setView('single');
  });
  return tile;
}

function styleLabelClass(item) {
  if (item.source === 'upload') {
    return 'label label-transfer';
  }
  return 'label label-style' + (item.style ? ' label-' + item.style.toLowerCase() : '');
}

let wheelLocked = false;

indexView.addEventListener('wheel', (event) => {
  const { perPage, paged } = layout();
  if (!paged) {
    return;
  }
  event.preventDefault();
  if (wheelLocked || Math.abs(event.deltaY) < 10) {
    return;
  }
  wheelLocked = true;
  setTimeout(() => { wheelLocked = false; }, 250);

  const page = Math.floor(current / perPage) + (event.deltaY > 0 ? 1 : -1);
  if (page >= 0 && page * perPage < items.length) {
    current = page * perPage;
    renderIndex();
  }
}, { passive: false });

let resizeTimer = null;
window.addEventListener('resize', () => {
  clearTimeout(resizeTimer);
  resizeTimer = setTimeout(() => { renderedPage = null; renderIndex(); }, 150);
});

function currentMedia() {
  return view === 'single' ? mediaContainer.querySelector('video, audio') : null;
}

// length in file data
function showLengthOf(media) {
  const update = () => {
    if (isFinite(media.duration) && items[current] && mediaContainer.contains(media)) {
      details.length = formatTime(media.duration);
      updateSpecs();
    }
  };
  media.addEventListener('loadedmetadata', update);
  media.addEventListener('durationchange', update);

  // loads in voice notes
  media.addEventListener('loadedmetadata', () => {
    if (media.duration !== Infinity) {
      return;
    }
    media.addEventListener('durationchange', function backToStart() {
      if (isFinite(media.duration)) {
        media.removeEventListener('durationchange', backToStart);
        media.currentTime = 0;
      }
    });
    media.currentTime = 1e101;
  });
}

function watchMedia(media) {
  for (const name of ['play', 'pause', 'timeupdate', 'loadedmetadata', 'durationchange', 'ended']) {
    media.addEventListener(name, updatePlayer);
  }
}

function playPause() {
  const media = currentMedia();
  if (media) {
    media.paused ? media.play() : media.pause();
  }
}

function stopMedia() {
  const media = mediaContainer.querySelector('video, audio');
  if (media) {
    media.pause();
    media.removeAttribute('src'); // stop downloading
    media.load();
  }
  mediaContainer.replaceChildren();
}

function updatePlayer() {
  const media = currentMedia();
  const isPlaying = Boolean(media && !media.paused);

  // Non playable things disable the player
  player.classList.toggle('is-idle', !media);
  playButton.disabled = !media;
  progress.disabled = !media;
  playButton.classList.toggle('is-playing', isPlaying);
  playButton.setAttribute('aria-label', isPlaying ? 'Pause' : 'Play');
  single.classList.toggle('is-playing', isPlaying);

  // If length is unknown: "--:--"
  const loading = Boolean(media) && !isFinite(media.duration);
  const duration = media && !loading ? media.duration : 0;
  const time = media && !loading ? media.currentTime : 0;

  progress.max = duration;
  progress.value = time;
  progress.style.setProperty('--progress', (duration ? time / duration * 100 : 0) + '%');
  timeLeft.textContent = formatTime(time);
  timeRight.textContent = loading ? '--:--' : formatTime(duration);
  timeRight.classList.toggle('is-loading', loading);
}

progress.addEventListener('input', () => {
  const media = currentMedia();
  if (media) {
    media.currentTime = Number(progress.value);
  }
});

function formatTime(seconds) {
  seconds = Math.floor(seconds || 0);
  const hours = Math.floor(seconds / 3600);
  const minutes = String(Math.floor(seconds / 60) % 60).padStart(2, '0');
  const rest = String(seconds % 60).padStart(2, '0');
  return (hours > 0 ? hours + ':' : '') + minutes + ':' + rest; // 02:31 or 1:02:31
}

function pad(number) {
  return String(number).padStart(3, '0');
}

function openMenu() {
  document.getElementById('menuPosition').textContent =
    items.length ? pad(current + 1) + '/' + pad(items.length) : '';
  Overlay.open('menuMain');
}

function openRename() {
  const item = items[current];
  document.getElementById('renameId').value = item.id;
  const input = document.getElementById('renameInput');
  input.value = item.title;
  Overlay.open('dialogRename');
  input.focus();
  input.select();
}

document.getElementById('renameForm').addEventListener('submit', () => {
  remember(items[current].id);
});

function openDelete() {
  document.getElementById('deleteName').textContent = items[current].name;
  Overlay.open('dialogDelete'); // "No" is highlighted first
}

function confirmDelete() {
  const item = items[current];
  const neighbour = items[current + 1] || items[current - 1];
  remember(neighbour ? neighbour.id : '');

  document.getElementById('deleteId').value = item.id;
  document.getElementById('deleteForm').submit();
}

function openInfo() {
  const item = items[current];
  const facts = [
    ['Name', item.name],
    ['Type', KIND_LABEL[item.kind] + ' ' + item.ext],
    ['Size', item.size],
    ['Resolution', details.resolution],
    ['Length', details.length || (item.kind === 'photo' ? '' : 'Loading...')],
    ['Added', item.date + ' ' + item.time],
    ['Created', item.created],
    ['Source', item.source === 'camera' ? 'Camera' + (item.style ? ' · ' + item.style : '') : 'Transferred'],
  ];

  const list = document.getElementById('infoList');
  list.replaceChildren();
  for (const [label, value] of facts) {
    if (!value) {
      continue;
    }
    const term = document.createElement('dt');
    const text = document.createElement('dd');
    term.textContent = label;
    text.textContent = value;
    list.append(term, text);
  }
  Overlay.open('dialogInfo');
}

let reloadAfterMessage = false;

function showMessage(heading, text, reload) {
  document.getElementById('messageTitle').textContent = heading;
  document.getElementById('messageText').textContent = text;
  reloadAfterMessage = reload;
  Overlay.open('dialogMessage');
}

// save
async function saveCurrent() {
  const item = items[current];
  if (!item) {
    return;
  }
  const url = 'file.php?id=' + item.id + '&download=1';

  // download
  if (!isPhone() || !navigator.canShare || item.bytes > MAX_FILE_SIZE) {
    const link = document.createElement('a');
    link.href = url;
    link.download = '';
    document.body.append(link);
    link.click();
    link.remove();
    return;
  }

  // download via share sheet
  let file = loadedFiles.get(item.id);
  if (!file) {
    showNotice('Loading...', 0);
    const response = await fetch(url);
    const blob = await response.blob();
    file = new File([blob], item.name, { type: blob.type });
    loadedFiles.set(item.id, file);
    showNotice('');
  }

  if (!canUseShareSheet(file)) {
    downloadNormally(file);
    return;
  }
  const result = await saveToDevice(file);
  if (result === 'click') {
    showNotice('Tap Save again');
  }
}

// upload
let transferCancelled = false;

fileInput.addEventListener('change', async () => {
  const files = Array.from(fileInput.files);
  if (files.length === 0) {
    return;
  }

  const text = document.getElementById('transferText');
  const name = document.getElementById('transferFile');
  const bar = document.getElementById('transferBar');
  const percent = document.getElementById('transferPercent');

  transferCancelled = false;
  Overlay.open('dialogTransfer');
  const errors = [];
  let done = 0;

  for (let i = 0; i < files.length && !transferCancelled; i++) {
    text.textContent = 'Transferring... ' + (i + 1) + '/' + files.length;
    name.textContent = files[i].name;

    const result = await uploadFile(files[i], {}, (value) => {
      bar.style.width = value + '%';
      percent.textContent = value + '%';
    });

    if (result.cancelled) {
      break;
    }
    if (result.error) {
      errors.push(files[i].name + ': ' + result.error);
    } else {
      done++;
    }
  }

  fileInput.value = '';

  if (errors.length > 0) {
    showMessage('Transfer', done + ' done. Failed:\n' + errors.join('\n'), true);
  } else if (done > 0) {
    remember(''); // show the newest file
    location.reload();
  } else {
    Overlay.close();
  }
});

// try to fullscreen
function enterFullScreen() {
  body.classList.add('is-full');
  const page = document.documentElement;
  if (page.requestFullscreen) {
    page.requestFullscreen().catch(() => {});
  }
}

function exitFullScreen() {
  body.classList.remove('is-full');
  if (document.fullscreenElement) {
    document.exitFullscreen().catch(() => {});
  }
}

document.addEventListener('fullscreenchange', () => {
  if (!document.fullscreenElement) {
    body.classList.remove('is-full');
  }
});

function remember(id) {
  try {
    localStorage.setItem('photostash-current', String(id));
  } catch (error) {
    // private browsing: skip
  }
}

function rememberView() {
  try {
    sessionStorage.setItem('photostash-view', view);
  } catch (error) {
    // private browsing: skip
  }
}

const remembered = takeRemembered();

if (items.length === 0) {
  emptyMsg.hidden = false;
  counter.textContent = '000/000';
  for (const row of document.querySelectorAll('[data-needs-file]')) {
    row.hidden = true;
  }
  updatePlayer();
} else {
  const index = items.findIndex((item) => String(item.id) === remembered.id);
  current = index !== -1 ? index : items.length - 1;
  show(current);
}
setView(remembered.view === 'index' ? 'index' : 'single');

function takeRemembered() {
  try {
    const id = localStorage.getItem('photostash-current');
    return { id, view: sessionStorage.getItem('photostash-view') };
  } catch (error) {
    return { id: null, view: null };
  }
}
