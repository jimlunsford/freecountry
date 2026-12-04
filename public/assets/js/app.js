/*
 * Free Country: small progressive enhancements. The game works without JavaScript.
 */
(function () {
  'use strict';

  // iOS Safari only shows :active styles when a touch listener exists.
  // This empty, passive listener lets buttons press in the instant a finger lands.
  document.addEventListener('touchstart', function () {}, { passive: true });

  // Password fields: a Show button that swaps the field between hidden and plain text.
  // The button is hidden in the HTML and only appears here, so it never shows without
  // a script to run it.
  document.querySelectorAll('[data-reveal]').forEach(function (button) {
    var input = document.getElementById(button.getAttribute('data-reveal'));
    if (!input) {
      return;
    }

    button.hidden = false;
    button.addEventListener('click', function () {
      var showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      button.textContent = showing ? 'Show' : 'Hide';
      button.setAttribute('aria-pressed', showing ? 'false' : 'true');
      input.focus();
    });

    // Hide the password again before the form is sent, so the browser offers to save it.
    if (input.form) {
      input.form.addEventListener('submit', function () {
        input.type = 'password';
      });
    }
  });

  // The countdown to 0400. The server prints the time left, so it is right without this.
  // Here it ticks once a second, counted from when the page loaded, so the phone's own clock
  // being wrong doesn't matter. A moment after it reaches zero, the page reloads to show the
  // new day.
  document.querySelectorAll('[data-countdown]').forEach(function (timer) {
    var total = parseInt(timer.getAttribute('data-countdown'), 10);
    if (isNaN(total)) {
      return;
    }

    var loaded = Date.now();
    var pad = function (number) {
      return (number < 10 ? '0' : '') + number;
    };
    var tick = function () {
      var left = total - Math.floor((Date.now() - loaded) / 1000);
      var shown = Math.max(0, left);
      timer.textContent = pad(Math.floor(shown / 3600)) + ':' + pad(Math.floor(shown % 3600 / 60)) + ':' + pad(shown % 60);
      if (left <= -2) {
        window.clearInterval(interval);
        window.location.reload();
      }
    };
    var interval = window.setInterval(tick, 1000);
  });
})();
