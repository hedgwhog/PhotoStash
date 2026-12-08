const preview = document.getElementById('preview');
const previewContext = preview.getContext('2d', { willReadFrequently: true });
const audioScreen = document.getElementById('audioScreen');
const audioHint = document.getElementById('audioHint');
const review = document.getElementById('review');
const styleSelect = document.getElementById('styleSelect');
const styleName = document.getElementById('styleName');
const styleRow = document.getElementById('styleRow');
const styleRows = document.getElementById('styleRows');
const modeRows = document.getElementById('modeRows');
const facingRow = document.getElementById('facingRow');
const filmDate = document.getElementById('filmDate');
const modeTitle = document.getElementById('modeTitle');
const flipButton = document.getElementById('flipButton');
const shutter = document.getElementById('shutter');
const rec = document.getElementById('rec');
const recTime = document.getElementById('recTime');
const menuLabel = document.getElementById('menuLabel');
const shutterLabel = document.getElementById('shutterLabel');

const MAX_VIDEO_SIZE = 1920; // longest width for videos
const REVIEW_SECONDS = 2;
const VIDEO_BITRATE = 2500000; // 19MB per minute
const AUDIO_BITRATE = 128000; // sound of videos
const VOICE_BITRATE = 96000; // 0.7MB per minute

const MODES = ['photo', 'video', 'audio'];
const MODE_LABEL = { photo: 'Photo', video: 'Movie', audio: 'Voice memo' };

let mode = 'photo';
let facing = 'environment'; // 'environment' = back camera, 'user' = front camera
let stream = null; // camera/microphone
let mirrored = false; // front camera: flip like a mirror

const cameraVideo = document.createElement('video');
cameraVideo.muted = true;
cameraVideo.playsInline = true;

// Recording
let recorder = null;
let recordedChunks = [];
let recordingUpload = null;
let recordingStart = 0;
let recordingThumbnail = null;
let recordingTimer = null;
let lastFile = null;
let reviewTimer = null;

// Loads everything
fillModes();
fillStyles();
updateLabels();
showFilmDate();
setInterval(showFilmDate, 1000);
requestAnimationFrame(drawFrame);
startCamera();

const actions = {
  menu: () => Overlay.isOpen() ? Overlay.close() : Overlay.open('menuCamera'),
  close: () => Overlay.close(),
  shutter: () => pressShutter(),
  flip: () => changeFacing(),
  'pick-mode': (button) => { setMode(Number(button.dataset.index)); Overlay.back(); },
  'pick-style': (button) => { setStyle(Number(button.dataset.index)); Overlay.back(); },
  facing: () => changeFacing(),
  save: () => { Overlay.close(); saveLast(); },
};

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-action]');
  if (button && actions[button.dataset.action]) {
    actions[button.dataset.action](button);
  }
});

Overlay.element.addEventListener('setting', (event) => {
  const step = event.detail;
  const setting = event.target.dataset.setting;
  if (setting === 'mode') changeMode(step);
  if (setting === 'style') changeStyle(step);
  if (setting === 'facing') changeFacing();
});

new MutationObserver(() => {
  menuLabel.textContent = document.body.classList.contains('has-overlay') ? 'Close' : 'Menu';
}).observe(document.body, { attributes: true, attributeFilter: ['class'] });

document.addEventListener('keydown', (event) => {
  if (event.ctrlKey || event.metaKey || event.altKey) {
    return;
  }
  if (Overlay.isOpen()) {
    Overlay.handleKey(event);
    return;
  }

  const key = event.key;
  if (key === 'Enter' || key === ' ') {
    event.preventDefault();
    if (!event.repeat) {
      pressShutter();
    }
  } else if (key === 'ArrowLeft' || key === 'ArrowRight') {
    event.preventDefault();
    changeStyle(key === 'ArrowLeft' ? -1 : 1);
  } else if (key === 'ArrowUp' || key === 'ArrowDown') {
    event.preventDefault();
    changeMode(key === 'ArrowUp' ? -1 : 1);
  } else if (key === 'Escape' && !isRecording()) {
    location.href = 'index.php';
  }
});

// settings
function changeMode(step) {
  setMode((MODES.indexOf(mode) + step + MODES.length) % MODES.length);
}

function setMode(index) {
  if (isRecording()) {
    showNotice('Stop recording first');
    return;
  }
  if (MODES[index] === mode) {
    return; // no camera restart for the same mode
  }
  mode = MODES[index];
  updateLabels();
  startCamera();
}

function changeStyle(step) {
  if (mode === 'audio') {
    return; // voice memos, no style
  }
  const count = styleSelect.options.length;
  setStyle((styleSelect.selectedIndex + step + count) % count);
}

function setStyle(index) {
  if (isRecording()) {
    showNotice('Stop recording first');
    return;
  }
  styleSelect.selectedIndex = index;
  try {
    localStorage.setItem('photostash-style', styleSelect.value);
  } catch (error) {
    // private browsing: skip
  }
  updateLabels();
}

function changeFacing() {
  if (mode === 'audio') {
    return;
  }
  if (isRecording()) {
    showNotice('Stop recording first');
    return;
  }
  facing = (facing === 'environment') ? 'user' : 'environment';
  updateLabels();
  startCamera();
}

function updateLabels() {
  const style = styleSelect.options[styleSelect.selectedIndex];
  const styleText = style ? style.textContent : 'Normal';

  document.body.dataset.mode = mode;
  modeTitle.textContent = MODE_LABEL[mode].toUpperCase();
  styleName.textContent = (mode === 'audio' ? 'MIC' : styleText).toUpperCase();
  shutterLabel.textContent = mode === 'photo' ? 'Shoot' : (isRecording() ? 'Stop' : 'Rec');

  document.getElementById('valueMode').textContent = MODE_LABEL[mode];
  document.getElementById('valueStyle').textContent = mode === 'audio' ? '–' : styleText;

  styleRow.disabled = (mode === 'audio');
  facingRow.disabled = (mode === 'audio');
  markCurrent(modeRows, MODES.indexOf(mode));
  markCurrent(styleRows, styleSelect.selectedIndex);

  flipButton.disabled = (mode === 'audio');
  shutter.setAttribute('aria-label', mode === 'photo' ? 'Take photo' : (isRecording() ? 'Stop' : 'Record'));
}

// Live date
function showFilmDate() {
  const now = new Date();
  const two = (number) => String(number).padStart(2, '0');
  const date = now.getFullYear() + '.' + two(now.getMonth() + 1) + '.' + two(now.getDate());
  const time = two(now.getHours()) + ':' + two(now.getMinutes()) + ':' + two(now.getSeconds());
  filmDate.textContent = date + ' ' + time;
}

function fillStyles() {
  for (const [key, style] of Object.entries(cameraStyles)) {
    const option = document.createElement('option');
    option.value = key;
    option.textContent = style.name;
    styleSelect.append(option);
    styleRows.append(makeChoiceRow('pick-style', style.name, styleSelect.options.length - 1));
  }
  try {
    const saved = localStorage.getItem('photostash-style');
    if (saved && cameraStyles[saved]) {
      styleSelect.value = saved;
    }
  } catch (error) {
    // private browsing: start Normal
  }
}

function fillModes() {
  MODES.forEach((key, index) => modeRows.append(makeChoiceRow('pick-mode', MODE_LABEL[key], index)));
}

// rows menu
function makeChoiceRow(action, name, index) {
  const row = document.createElement('button');
  row.type = 'button';
  row.className = 'row';
  row.dataset.action = action;
  row.dataset.index = index;
  if (index < 9) {
    row.dataset.key = index + 1;
  }
  const number = document.createElement('span');
  number.className = 'row-num';
  number.textContent = index + 1;
  row.append(number, name);
  return row;
}

function markCurrent(rows, index) {
  for (const row of rows.children) {
    const isCurrent = Number(row.dataset.index) === index;
    row.toggleAttribute('data-default', isCurrent);
    row.toggleAttribute('aria-current', isCurrent);
  }
}

function currentStyle() {
  return cameraStyles[styleSelect.value] || cameraStyles.normal;
}

async function startCamera() {
  stopCamera();
  previewContext.clearRect(0, 0, preview.width, preview.height);

  const wantsVideo = (mode !== 'audio');
  const wantsAudio = (mode !== 'photo');
  preview.hidden = !wantsVideo;
  audioScreen.hidden = wantsVideo;

  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    showNotice('The camera only works on https or on localhost', 0);
    return;
  }

  const wanted = mode;
  let newStream;
  try {
    newStream = await navigator.mediaDevices.getUserMedia({
      audio: wantsAudio,
      video: wantsVideo ? { facingMode: facing, width: { ideal: 1920 }, height: { ideal: 1080 } } : false,
    });
  } catch (error) {
    showNotice('Could not open the ' + (wantsVideo ? 'camera' : 'microphone') + ': ' + error.message, 0);
    return;
  }

  if (wanted !== mode) {
    newStream.getTracks().forEach((track) => track.stop());
    return;
  }

  stream = newStream;
  const track = stream.getVideoTracks()[0];
  const settings = track && track.getSettings ? track.getSettings() : {};
  mirrored = settings.facingMode ? settings.facingMode === 'user' : (facing === 'user' || !isPhone());

  if (wantsVideo) {
    cameraVideo.srcObject = stream;
    await cameraVideo.play().catch(() => {});
  }
  showNotice('');
}

function stopCamera() {
  if (stream) {
    stream.getTracks().forEach((track) => track.stop());
    stream = null;
  }
  cameraVideo.srcObject = null;
}

function drawFrame(time) {
  if (stream && mode !== 'audio' && cameraVideo.videoWidth > 0) {
    const scale = Math.min(1, MAX_VIDEO_SIZE / Math.max(cameraVideo.videoWidth, cameraVideo.videoHeight));
    const width = Math.round(cameraVideo.videoWidth * scale);
    const height = Math.round(cameraVideo.videoHeight * scale);

    if (preview.width !== width || preview.height !== height) {
      preview.width = width;
      preview.height = height;
    }
    renderWithStyle(previewContext, cameraVideo, width, height, currentStyle(), time, mirrored);
  }
  requestAnimationFrame(drawFrame);
}

function pressShutter() {
  if (mode === 'photo') {
    takePhoto();
  } else if (isRecording()) {
    stopRecording();
  } else {
    startRecording();
  }
}

function takePhoto() {
  if (!stream || cameraVideo.videoWidth === 0) {
    return;
  }
  const canvas = document.createElement('canvas');
  canvas.width = cameraVideo.videoWidth;
  canvas.height = cameraVideo.videoHeight;
  const context = canvas.getContext('2d', { willReadFrequently: true });
  renderWithStyle(context, cameraVideo, canvas.width, canvas.height, currentStyle(), performance.now(), mirrored);

  canvas.toBlob((blob) => {
    const file = new File([blob], makeFileName('photo', 'jpg'), { type: 'image/jpeg', lastModified: Date.now() });
    showReview(file);
    handleCapture(file, null);
  }, 'image/jpeg', 0.92);
}

// Show the photo for a sec after taking it
function showReview(file) {
  const url = URL.createObjectURL(file);
  const image = document.createElement('img');
  image.src = url;
  image.alt = '';
  review.replaceChildren(image);
  review.hidden = false;

  clearTimeout(reviewTimer);
  reviewTimer = setTimeout(() => {
    review.hidden = true;
    review.replaceChildren();
    URL.revokeObjectURL(url);
  }, REVIEW_SECONDS * 1000);
}

function isRecording() {
  return recorder !== null && recorder.state === 'recording';
}

async function startRecording() {
  if (!stream) {
    return;
  }

  let recordStream;
  let preferredTypes;

  if (mode === 'video') {
    recordStream = new MediaStream([
      ...preview.captureStream(30).getVideoTracks(),
      ...stream.getAudioTracks(),
    ]);
    preferredTypes = ['video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm'];
    recordingThumbnail = await drawSmallJpeg(preview);
  } else {
    recordStream = new MediaStream(stream.getAudioTracks());
    preferredTypes = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm'];
    recordingThumbnail = null;
  }

  const mimeType = preferredTypes.find((type) => MediaRecorder.isTypeSupported(type));
  // Fixed bitrates: phones pick 8-12 Mbps on their own, which makes uploads and playback slow
  const options = mode === 'video'
    ? { videoBitsPerSecond: VIDEO_BITRATE, audioBitsPerSecond: AUDIO_BITRATE }
    : { audioBitsPerSecond: VOICE_BITRATE };
  if (mimeType) {
    options.mimeType = mimeType;
  }
  recorder = new MediaRecorder(recordStream, options);
  recordedChunks = [];

  // Upload while recording
  recordingUpload = new ChunkedUpload();
  const upload = recordingUpload;

  recorder.addEventListener('dataavailable', (event) => {
    if (event.data.size > 0) {
      recordedChunks.push(event.data);
      upload.append(event.data);
    }
  });
  recorder.addEventListener('stop', finishRecording);

  recorder.start(1000);
  recordingStart = Date.now();

  document.body.classList.add('is-recording');
  rec.hidden = false;
  audioHint.textContent = '● Stop';
  updateRecTime();
  recordingTimer = setInterval(updateRecTime, 500);
  updateLabels();
}

function stopRecording() {
  recorder.stop();
  clearInterval(recordingTimer);
  document.body.classList.remove('is-recording');
  rec.hidden = true;
  audioHint.textContent = '● Record';
}

function finishRecording() {
  const fullType = recorder.mimeType || (recordedChunks[0] && recordedChunks[0].type) || '';
  const type = fullType.split(';')[0] || (mode === 'video' ? 'video/webm' : 'audio/webm');
  const kind = type.startsWith('audio/') ? 'audio' : 'video';

  const file = new File([new Blob(recordedChunks, { type })], makeFileName(kind, extensionFor(type)), {
    type,
    lastModified: Date.now(),
  });

  const upload = recordingUpload;
  recorder = null;
  recordedChunks = [];
  recordingUpload = null;
  updateLabels();
  handleCapture(file, recordingThumbnail, upload);
}

function updateRecTime() {
  const seconds = Math.floor((Date.now() - recordingStart) / 1000);
  const minutes = String(Math.floor(seconds / 60) % 60).padStart(2, '0');
  const hours = Math.floor(seconds / 3600);
  recTime.textContent = (hours > 0 ? hours + ':' : '') + minutes + ':' + String(seconds % 60).padStart(2, '0');
}

function extensionFor(type) {
  const extensions = { 'video/mp4': 'mp4', 'video/webm': 'webm', 'audio/mp4': 'm4a', 'audio/webm': 'webm' };
  return extensions[type] || 'webm';
}

// data send through with chunk upload
async function handleCapture(file, thumbnail, upload) {
  lastFile = file;
  const fields = { style: file.type.startsWith('audio/') ? '' : styleSelect.value };
  const progress = (percent) => showNotice('Saving... ' + percent + '%', 0);

  showNotice('Saving...', 0);
  const result = upload
    ? await upload.finish(uploadFields(file, fields), thumbnail, progress)
    : await uploadFile(file, fields, progress, thumbnail);

  showNotice(result.error ? 'Not saved: ' + result.error : 'Saved', result.error ? 6 : 2);
}

async function saveLast() {
  if (!lastFile) {
    showNotice('Nothing yet');
    return;
  }
  if (!isPhone() || !canUseShareSheet(lastFile)) {
    downloadNormally(lastFile);
    return;
  }
  const result = await saveToDevice(lastFile);
  if (result === 'click') {
    showNotice('Tap Save last again');
  }
}

function makeFileName(kind, extension) {
  const now = new Date();
  const two = (number) => String(number).padStart(2, '0');
  const date = now.getFullYear() + '-' + two(now.getMonth() + 1) + '-' + two(now.getDate());
  const time = two(now.getHours()) + two(now.getMinutes()) + two(now.getSeconds());
  return kind + '-' + date + '-' + time + '.' + extension;
}
