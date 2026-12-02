export const validateEmail = (email) =>
  /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || ''));

/** Login accepts legacy accounts created before the stronger policy. */
export const validatePassword = (password) =>
  String(password || '').length >= 6;

/** Registration and password changes must meet the server-side policy. */
export const validateNewPassword = (password) => {
  const value = String(password || '');
  return value.length >= 8 && value.length <= 200 && /[A-Za-z]/.test(value) && /[0-9]/.test(value);
};

export const validateUsername = (username) =>
  /^[A-Za-z0-9_.-]{3,50}$/.test(String(username || ''));

export const validateRequired = (value, max = 1000) => {
  const text = String(value || '').trim();
  return text.length > 0 && text.length <= max;
};

export const validateRating = (rating) => {
  const value = Number(rating);
  return Number.isFinite(value) && value >= 0 && value <= 10;
};

export const validateFile = (file, maxBytes = 5 * 1024 * 1024) => {
  if (!file) return false;
  const allowed = ['image/jpeg', 'image/png', 'image/webp'];
  return allowed.includes(file.type) && file.size > 0 && file.size <= maxBytes;
};

export const validateVideo = (file) => {
  if (!file) return false;
  return ['video/mp4', 'video/webm'].includes(file.type)
    && file.size > 0 && file.size <= 1024 * 1024 * 1024;
};

export const validateYoutubeUrl = (url) => {
  if (!url) return true;
  try {
    const parsed = new URL(url);
    return parsed.protocol === 'https:'
      && ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be']
        .includes(parsed.hostname.toLowerCase());
  } catch {
    return false;
  }
};
