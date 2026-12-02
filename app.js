const content = document.getElementById('content');

// new content starts right
const startLeft = new URLSearchParams(location.search).has('type');
if (!startLeft) {
  content.scrollLeft = content.scrollWidth;
}

// scroll horizontally instead of vertically at content
content.addEventListener('wheel', (event) => {
  const scroll = Math.abs(event.deltaY) > Math.abs(event.deltaX);

  if (scroll) {
    content.scrollLeft += event.deltaY;
    event.preventDefault();
  }
}, { passive: false });

for (const form of document.querySelectorAll('.delete-form')) {
  form.addEventListener('submit', (event) => {
    const confirm = confirm('Delete this file? This cannot be undone.');

    if (!confirm) {
      event.preventDefault();
    }
  });
}

for (const button of document.querySelectorAll('.popout-button')) {
  button.addEventListener('click', () => {

    // popup pauses unwanted media
    const card = button.closest('.item');
    for (const player of card.querySelectorAll('video, audio')) {
      player.pause();
    }

    const id = button.dataset.id;
    window.open('viewer.php?id=' + id, 'media-' + id, 'popup,width=900,height=650');
  });
}

const maxShare = 800 * 1024 * 1024; // 800 MB

for (const link of document.querySelectorAll('.download-link')) {
  let loadFile = null;

  link.addEventListener('click', async (event) => {
    const maxBig = Number(link.dataset.size) > maxShare;

    if (!isPhone() || !navigator.canShare || maxBig) {
      return;
    }

    event.preventDefault();

    if (!loadFile) {
      link.textContent = 'loading...';
      const response = await fetch(link.href);
      const blob = await response.blob();
      loadFile = new File([blob], link.dataset.name, { type: blob.type });
    }

    if (!canUseShareSheet(loadFile)) {
      link.textContent = 'Download';
      downloadNormally(loadFile);
      return;
    }

    const result = await saveToDevice(loadFile);

    if (result === 'click') {
      link.textContent = 'Click again to save';
    } else {
      link.textContent = 'Download';
    }
  });
}

const fileInput = document.getElementById('file-input');
const uploadButton = document.getElementById('upload-button');
const uploadStatus = document.getElementById('upload-status');

uploadButton.addEventListener('click', async () => {
  const files = Array.from(fileInput.files);
  if (files.length === 0) {
    return;
  }

  uploadButton.disabled = true;
  const errors = [];

  // one file at a time
  for (let i = 0; i < files.length; i++) {
    const file = files[i];
    const position = (i + 1) + '/' + files.length;

    uploadStatus.textContent = 'Preparing ' + position + '...';

    const result = await uploadFile(file, {}, (percent) => {
      uploadStatus.textContent = 'Uploading ' + position + ': ' + percent + '%';
    });

    if (result.error) {
      errors.push(file.name + ': ' + result.error);
    }
  }

  if (errors.length > 0) {
    alert('Some files couldn\'t be uploaded:\n\n' + errors.join('\n'));
  }

  location.reload();
});
