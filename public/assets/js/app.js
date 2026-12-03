/*
 * Free Country: small progressive enhancements. The game works without JavaScript.
 */
(function () {
  'use strict';

  // iOS Safari only shows :active styles when a touch listener exists.
  // This empty, passive listener lets buttons press in the instant a finger lands.
  document.addEventListener('touchstart', function () {}, { passive: true });
})();
