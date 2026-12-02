const preview = document.getElementById('preview');
const previewContext = preview.getContext('2d', { willReadFrequently: true });
const audioIndicator = document.getElementById('audio-indicator');
const modeButtons = document.querySelectorAll('.mode-button');
const styleSelect = document.getElementById('style-select');
const switchButton = document.getElementById('switch-button');
const cameraButton= document.getElementById('camera-button');
const statusText = document.getElementById('camera-status');
const lastCapture = document.getElementById('last-capture');
const lastCaptureMedia = document.getElementById('last-capture-media');
const saveButton = document.getElementById('save-button');

const MAX_VIDEO_SIZE = 1920; // max width

let mode = 'photo'; // 1st mode: Photo, (Photo, Video, Audio)
let facing = 'environment'; // what side it is facing (environment, user)
let stream = null; // camera/microphone stream

const cameraVideo = document.createElement('video');
cameraVideo.muted = true;
cameraVideo.playsInline = true;

// Recording
let recorder = null;
let recordedChunk = [];
let recordingStart = 0;
let recordingThumbnail = null;
let recordingTimer = null;

// last captured file
let lastFile = null;
let lastFileUrl = null;

styleDropdown();
requestAnimationFrame(drawFrame);
startCamera();

for (const button of modeButtons) {
  button.addEventListener('click', () => {
    if (isRecording()) {
      return; // finishes the recording
    }

    mode = button.dataset.mode;

    for (const other of modeButtons) {
      other.classList.toggle('active', other === button);
    }
    updateShutterText();
    startCamera();
  });
}

switchButton.addEventListener('click', () => {
  if (isRecording()) {
    return;
  }
  facing = (facing === 'environment') ? 'user' : 'environment';
  startCamera();
});

styleSelect.addEventListener('change', () => {
  try {
    localStorage.setItem('photostash-style', styleSelect.value);
  } catch (error) {
    // doesnt remember (privacy)
  }
});

cameraButton.addEventListener('click', () => {
  if (mode === 'photo') {
    takePhoto();
  } else if (isRecording()) {
    stopRecording();
  } else {
    startRecording();
  }
});

saveButton.addEventListener('click', async () => {
  if (!lastFile) {
    return;
  }
  const result = await saveToDevice(lastFile);
  if (result === 'click') {
    saveButton.textContent = 'Click again to save';
  } else {
    saveButton.textContent = 'Save to device';
  }
});

async function startCamera() {
  stopCamera();

  previewContext.clearRect(0, 0, preview.width, preview.height);
  preview.hidden = (mode === 'audio');
  audioIndicator.hidden = (mode !== 'audio');

  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    setStatus('The camera only works on https or on localhost.');
    return;
  }

  const wantsVideo = (mode !== 'audio');
  const wantsAudio = (mode !== 'photo');

  const constraints = {
    audio: wantsAudio,
    video: wantsVideo ? { facingMode: facing, width: { ideal: 1920 }, height: { ideal: 1080 } } : false,
  };

  try {
    stream = await navigator.mediaDevices.getUserMedia(constraints);
  } catch (error) {
    setStatus('Could not open the camera/microphone: ' + error.message);
    return;
  }

  preview.hidden = !wantsVideo;
  audioIndicator.hidden = wantsVideo;
  switchButton.hidden = !wantsVideo;

  if (wantsVideo) {
    cameraVideo.srcObject = stream;
    await cameraVideo.play();
  }

  setStatus('');
}

function stopCamera() {
  if (!stream) {
    return;
  }
  for (const track of stream.getTracks()) {
    track.stop();
  }
  stream = null;
  cameraVideo.srcObject = null;
}

function drawFrame(time) {
  const cameraIsOn = stream && mode !== 'audio' && cameraVideo.videoWidth > 0;

  if (cameraIsOn) {
    const scale = Math.min(1, MAX_VIDEO_SIZE / Math.max(cameraVideo.videoWidth, cameraVideo.videoHeight));
    const width = Math.round(cameraVideo.videoWidth * scale);
    const height = Math.round(cameraVideo.videoHeight * scale);

    // only resize what is needed
    if (preview.width !== width || preview.height !== height) {
      preview.width = width;
      preview.height = height;
    }

    renderWithStyle(previewContext, cameraVideo, width, height, currentStyle(), time);
  }

  requestAnimationFrame(drawFrame);
}

function takePhoto() {
  if (!stream || cameraVideo.videoWidth === 0) {
    return;
  }

  const canvas = document.createElement('canvas');
  canvas.width = cameraVideo.videoWidth;
  canvas.height = cameraVideo.videoHeight;

  const ctx = canvas.getContext('2d', { willReadFrequently: true });
  renderWithStyle(ctx, cameraVideo, canvas.width, canvas.height, currentStyle(), performance.now());

  flashPreview();

  canvas.toBlob((blob) => {
    const file = new File([blob], makeFileName('photo', 'jpg'), { type: 'image/jpeg', lastModified: Date.now() });
    handleCapture(file, null);
  }, 'image/jpeg', 0.92);
}

function flashPreview() {
  preview.style.opacity = '0.3';
  setTimeout(() => { preview.style.opacity = '1'; }, 120);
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
    const canvasStream = preview.captureStream(30);
    recordStream = new MediaStream([
      ...canvasStream.getVideoTracks(),
      ...stream.getAudioTracks(),
    ]);
    preferredTypes = ['video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm'];

    recordingThumbnail = await drawSmallJpeg(preview);
  } else {
    recordStream = new MediaStream(stream.getAudioTracks());
    preferredTypes = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm'];
    recordingThumbnail = null;
  }

  // use the first available type that is supported
  const mimeType = preferredTypes.find((type) => MediaRecorder.isTypeSupported(type));

  recorder = new MediaRecorder(recordStream, mimeType ? { mimeType } : {});
  recordedChunk = [];

  recorder.addEventListener('dataavailable', (event) => {
    if (event.data.size > 0) {
      recordedChunk.push(event.data);
    }
  });
  recorder.addEventListener('stop', finishRecording);

  recorder.start(1000); // save every second
  recordingStart = Date.now();

  cameraButton.classList.add('recording');
  updateShutterText();
  recordingTimer = setInterval(updateShutterText, 500);
}

function stopRecording() {
  recorder.stop();
  clearInterval(recordingTimer);
  cameraButton.classList.remove('recording');
}

function finishRecording() {
  const fullType = recorder.mimeType || (recordedChunk[0] && recordedChunk[0].type) || '';
  const type = fullType.split(';')[0] || (mode === 'video' ? 'video/webm' : 'audio/webm');

  const blob = new Blob(recordedChunk, { type: type });
  const name = makeFileName(mode, extensionFor(type));
  const file = new File([blob], name, { type: type, lastModified: Date.now() });

  recorder = null;
  recordedChunk = [];
  updateShutterText();

  handleCapture(file, recordingThumbnail);
}

function extensionFor(type) {
  const extensions = {
    'video/mp4': 'mp4',
    'video/webm': 'webm',
    'audio/mp4': 'm4a',
    'audio/webm': 'webm',
  };
  return extensions[type] || 'webm';
}

async function handleCapture(file, thumbnail) {
  showLastCapture(file);

  const fields = { style: (mode === 'audio') ? '' : styleSelect.value };

  setStatus('Uploading...');
  const result = await uploadFile(file, fields, (percent) => {
    setStatus('Uploading: ' + percent + '%');
  }, thumbnail);

  if (result.error) {
    setStatus('Upload failed: ' + result.error);
  } else {
    setStatus('Saved to your PhotoStash.');
  }
}

function showLastCapture(file) {
  if (lastFileUrl) {
    URL.revokeObjectURL(lastFileUrl);
  }
  lastFile = file;
  lastFileUrl = URL.createObjectURL(file);

  let element;
  if (file.type.startsWith('image/')) {
    element = document.createElement('img');
  } else if (file.type.startsWith('video/')) {
    element = document.createElement('video');
    element.controls = true;
    element.playsInline = true;
  } else {
    element = document.createElement('audio');
    element.controls = true;
  }
  element.src = lastFileUrl;

  lastCaptureMedia.replaceChildren(element);
  saveButton.textContent = 'Save to device';
  lastCapture.hidden = false;
}

function styleDropdown() {
  for (const [key, style] of Object.entries(cameraStyles)) {
    const option = document.createElement('option');
    option.value = key;
    option.textContent = style.name;
    styleSelect.append(option);
  }

  try {
    const saved = localStorage.getItem('photostash-style');
    if (saved && cameraStyles[saved]) {
      styleSelect.value = saved;
    }
  } catch (error) {
    // private browsing: start with Normal
  }
}

function currentStyle() {
  return cameraStyles[styleSelect.value] || cameraStyles.normal;
}

function updateShutterText() {
  if (mode === 'photo') {
    cameraButton.textContent = 'Take photo';
  } else if (isRecording()) {
    const seconds = Math.floor((Date.now() - recordingStart) / 1000);
    const minutes = Math.floor(seconds / 60);
    const rest = String(seconds % 60).padStart(2, '0');
    cameraButton.textContent = 'Stop recording (' + minutes + ':' + rest + ')';
  } else {
    cameraButton.textContent = 'Start recording';
  }
}

function makeFileName(kind, extension) {
  const now = new Date();
  const two = (number) => String(number).padStart(2, '0');

  const date = now.getFullYear() + '-' + two(now.getMonth() + 1) + '-' + two(now.getDate());
  const time = two(now.getHours()) + two(now.getMinutes()) + two(now.getSeconds());

  return kind + '-' + date + '-' + time + '.' + extension;
}

function setStatus(text) {
  statusText.textContent = text;
}
