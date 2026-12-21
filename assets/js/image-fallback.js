/**
 * Replaces broken or empty images with a placeholder on every admin page.
 * Use <img data-fallback="/assets/img/user-default.png"> for a different placeholder.
 * Loaded in <head> so it also catches images that fail before the page finishes loading.
 */
(function () {
    'use strict';

    var PLACEHOLDER = '/assets/img/no-image.png';

    function useFallback(img) {
        if (img.dataset.fallbackApplied) return; // never loop if the placeholder itself fails
        img.dataset.fallbackApplied = '1';
        img.src = img.dataset.fallback || PLACEHOLDER;
    }

    // Image load errors do not bubble, so listen in the capture phase.
    document.addEventListener('error', function (e) {
        var el = e.target;
        if (el && el.tagName === 'IMG') useFallback(el);
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('img').forEach(function (img) {
            var src = (img.getAttribute('src') || '').trim();
            if (src === '' || /\/(null|undefined)$/.test(src)) useFallback(img);
        });
    });
})();
