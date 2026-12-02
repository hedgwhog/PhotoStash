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

function sendWithProgress(formData, onProgress) {
  return new Promise((resolve) => {
    const request = new XMLHttpRequest();
    request.open('POST', 'upload.php');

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


// makes a small thumbnail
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


// Loads a video frame for the thumbnail.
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


// Resizes a picture and returns it as a JPEG.
function drawSmallJpeg(picture) {
  const MAX_SIZE = 400;

  const width = picture.videoWidth || picture.width;
  const height = picture.videoHeight || picture.height;
  const scale = Math.min(1, MAX_SIZE / Math.max(width, height));

  const canvas = document.createElement('canvas');
  canvas.width = Math.round(width * scale);
  canvas.height = Math.round(height * scale);
  canvas.getContext('2d').drawImage(picture, 0, 0, canvas.width, canvas.height);

  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
}


// Use the phone's share sheet to save files to Photos or Gallery.

function isPhone() {
  return window.matchMedia('(pointer: coarse)').matches;
}

function canUseShareSheet(file) {
  return isPhone() && navigator.canShare && navigator.canShare({ files: [file] });
}

// Saves a file, or asks for another tap if sharing needs a fresh gesture.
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
      // Happens when preparing the file took too long after the tap
      return 'click';
    }
    return 'cancelled'; // the person closed the share sheet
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
