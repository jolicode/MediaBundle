// Clears the inline placeholder background the joli:Img component sets on an
// image, once the image has loaded. The "load" event does not bubble, so it
// is captured on the document: images injected after the page has loaded
// (modals, selectors) are covered as well.
const clear = (img) => {
  ['backgroundImage', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat', 'backgroundColor'].forEach((property) => {
    img.style[property] = '';
  });
  delete img.dataset.joliMediaPlaceholder;
};

const hasPlaceholder = (element) => element instanceof HTMLImageElement && element.dataset.joliMediaPlaceholder !== undefined;

const configurePlaceholders = () => {
  document.addEventListener(
    'load',
    (event) => {
      if (hasPlaceholder(event.target)) {
        clear(event.target);
      }
    },
    true,
  );

  document.querySelectorAll('img[data-joli-media-placeholder]').forEach((img) => {
    if (img.complete && img.naturalWidth > 0) {
      clear(img);
    }
  });
};

export default configurePlaceholders;
