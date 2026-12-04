// Color styles. Each row: red, green, blue multipliers, then a value to add.
const cameraStyles = {
  normal: {
    name: 'Normal',
  },

  nostalgia: {
    name: 'Nostalgia',
    colors: [
      0.95, 0.30, 0.05, 10,
      0.20, 0.80, 0.10, 10,
      0.15, 0.25, 0.55, 20,
    ],
  },

  vintage: {
    name: 'Vintage',
    colors: [
      1.10,  0.10,  0.00,  15,
      0.05,  0.90,  0.05,   5,
      0.00,  0.10,  0.85,  10,
    ],
  },

  sepia: {
    name: 'Sepia',
    colors: [
      0.393, 0.769, 0.189,  0,
      0.349, 0.686, 0.168,  0,
      0.272, 0.534, 0.131,  0,
    ],
  },

  noir: {
    name: 'Noir',
    colors: [
      0.30, 0.59, 0.11, 0,
      0.30, 0.59, 0.11, 0,
      0.30, 0.59, 0.11, 0,
    ],
  },

  cyberpunk: {
    name: 'Cyberpunk',
    colors: [
      1.30, -0.10, 0.20, -20,
      -0.10, 0.90, 0.20, -20,
      0.10, 0.10, 1.40, 0,
    ],
  },

  dreamscape: {
    name: 'Dreamscape',
    colors: [
      0.90,  0.10,  0.20,  20,
      0.10,  0.90,  0.20,  10,
      0.20,  0.10,  1.30,  25,
    ],
  },

  arctic: {
    name: 'Arctic',
    colors: [
      0.85, 0.00, 0.10, -10,
      0.00, 0.90, 0.10, 0,
      0.10, 0.15, 1.25, 20,
    ],
  },

  emerald: {
    name: 'Emerald',
    colors: [
      0.90,  0.05,  0.00, -5,
      0.10,  1.20,  0.10,  15,
      0.00,  0.15,  0.85,   0,
    ],
  },

  fairy: {
    name: 'Fairy',
    colors: [
      1.05,  0.05,  0.10,  20,
      0.05,  0.95,  0.10,  15,
      0.15,  0.10,  1.10,  25,9
    ],
  },
};

// Draw a frame with a style. mirror: flip left-right (front camera).
function renderWithStyle(ctx, source, width, height, style, time, mirror = false) {
  if (mirror) {
    ctx.save();
    ctx.translate(width, 0);
    ctx.scale(-1, 1);
  }
  ctx.drawImage(source, 0, 0, width, height);
  if (mirror) {
    ctx.restore();
  }

  if (style.colors) {
    applyColors(ctx, width, height, style.colors);
  }
  if (style.overlay) {
    style.overlay(ctx, width, height, time);
  }
}

function applyColors(ctx, width, height, m) {
  const image = ctx.getImageData(0, 0, width, height);
  const pixels = image.data;

  for (let i = 0; i < pixels.length; i += 4) {
    const r = pixels[i];
    const g = pixels[i + 1];
    const b = pixels[i + 2];

    pixels[i] = r * m[0] + g * m[1] + b * m[2] + m[3];
    pixels[i + 1] = r * m[4] + g * m[5] + b * m[6] + m[7];
    pixels[i + 2] = r * m[8] + g * m[9] + b * m[10] + m[11];
  }

  ctx.putImageData(image, 0, 0);
}
