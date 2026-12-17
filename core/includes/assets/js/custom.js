/* Email Encoder */
/*global window, document*/
(function () {

    'use strict';

    // encoding method
    function rot13(s) {
        // source: http://jsfromhell.com/string/rot13
        return s.replace(/[a-zA-Z]/g, function (c) {
            return String.fromCharCode((c <= 'Z' ? 90 : 122) >= (c = c.charCodeAt(0) + 13) ? c : c - 26);
        });
    }

    /**
     * EMAIL RELATED LOGIC
     */

    // fetch email from data attribute
    function fetchEmail(el) {
        var email = el.getAttribute('data-enc-email');

        if (!email) {
            return null;
        }

        // replace [at] sign
        email = email.replace(/\[at\]/g, '@');

        // encode
        email = rot13(email);

        return email;
    }

    // replace email in title attribute
    function parseTitle(el) {
        var title = el.getAttribute('title');
        var email = fetchEmail(el);

        if (title && email) {
            title = title.replace('{{email}}', email);
            el.setAttribute('title', title);
        }
    }

    // set input value attribute
    function setInputValue(el) {
        var email = fetchEmail(el);

        if (email) {
            el.setAttribute('value', email);
        }
    }

    // open mailto link (fallback for links that were never hydrated)
    function mailto(el) {
        var email = fetchEmail(el);

        if (email) {
            window.location.href = 'mailto:' + email;
        }
    }

    // Build the real "mailto:" href from data-enc-email, lazily — only once the
    // visitor engages with the link (mousedown / touch / focus), which always
    // happens before a click, middle-click or "open in new tab". Doing it lazily
    // rather than on page load keeps the plaintext address out of the rendered
    // DOM for agents that run JS but never interact (search-engine renderers,
    // headless harvesters), while still giving real navigations a genuine link.
    // It also replaces the inert "javascript:;" placeholder before any navigation,
    // so iOS Safari never tries to open a javascript: URL in a new tab (which
    // throws "cannot run script").
    function hydrateMailto(el) {
        var email = fetchEmail(el);

        if (email && el.getAttribute('href') !== 'mailto:' + email) {
            el.setAttribute('href', 'mailto:' + email);
        }
    }

    // revert
    function revert(el, rtl) {
        var email = fetchEmail(el);

        if (email) {
            Array.prototype.forEach.call(rtl, function (node) {
                node.textContent = email;
                node.classList.remove('eeb-rtl');
            });
        }
    }

    // find the protected link an event belongs to; the target can be an icon
    // inside the link (e.g. an SVG path), or not an element at all
    function findLink(e) {
        var target = e.target;

        if (!target || target.nodeType !== 1 || typeof target.closest !== 'function') {
            return null;
        }

        return target.closest('a[data-enc-email]');
    }

    // prepare for copying email
    document.addEventListener('copy', function () {
        Array.prototype.forEach.call(document.querySelectorAll('a[data-enc-email]'), function (el) {
            var rtl = el.querySelectorAll('.eeb-rtl');
            var text = '';

            Array.prototype.forEach.call(rtl, function (node) {
                text += node.textContent;
            });

            if (text) {
                revert(el, rtl);
            }
        });
    });

    // hydrate the mailto href the moment the visitor engages with the link,
    // before any click / middle-click / "open in new tab" navigation resolves.
    // Listeners go on the document: the script can run in <head>, before <body>
    // exists, and links added to the page later are covered too.
    function engage(e) {
        var link = findLink(e);

        if (link) {
            hydrateMailto(link);
        }
    }

    document.addEventListener('mousedown', engage);
    document.addEventListener('touchstart', engage, { passive: true });
    document.addEventListener('focusin', engage);

    // set mailto click
    document.addEventListener('click', function (e) {
        var link = findLink(e);

        // primary button only, as before: other buttons already hydrated the
        // link on mousedown and are left to the browser
        if (!link || e.button > 0) {
            return;
        }

        // Already hydrated to a real mailto (on mousedown/touch/focus): let the
        // browser handle it natively. Otherwise open it ourselves.
        if ((link.getAttribute('href') || '').indexOf('mailto:') === 0) {
            return;
        }

        mailto(link);
    });

    // parse title attributes and input fields once the document is ready
    function init() {
        // parse title attribute
        Array.prototype.forEach.call(document.querySelectorAll('a[data-enc-email]'), function (el) {
            parseTitle(el);
        });

        // parse input fields
        Array.prototype.forEach.call(document.querySelectorAll('input[data-enc-email]'), function (el) {
            setInputValue(el);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}());
