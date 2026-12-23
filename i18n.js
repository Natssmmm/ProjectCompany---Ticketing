// Shared language switcher and page translator.
// window.APP_I18N maps English text to the chosen language (set by i18n_apply() in PHP).
(function () {
    var map = window.APP_I18N || {};
    var ATTRS = ['placeholder', 'title', 'aria-label'];

    function tr(text) {
        var key = text.replace(/\s+/g, ' ').trim();
        return Object.prototype.hasOwnProperty.call(map, key) ? map[key] : null;
    }

    // Translate one label. Used by theme toggles that set their text after the page loads.
    window.t = function (text) { var r = tr(text); return r !== null ? r : text; };

    // Splits a leading emoji (for example "☀️ Light mode") so the words can still be translated.
    function splitEmoji(text) {
        var m = text.match(/^((?:\p{Extended_Pictographic}|\uFE0F|\s)+)([\s\S]*)$/u);
        return m ? { prefix: m[1], rest: m[2] } : null;
    }

    function translateTextNodes(root) {
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: function (node) {
                var p = node.parentNode;
                if (!p || /^(SCRIPT|STYLE|TEXTAREA|CODE|PRE)$/.test(p.nodeName)) return NodeFilter.FILTER_REJECT;
                return node.nodeValue.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
            }
        });
        var nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(function (node) {
            var core = node.nodeValue.trim();
            var t = tr(core);
            if (t !== null) {
                node.nodeValue = node.nodeValue.replace(core, t);
                return;
            }
            var parts = splitEmoji(core);
            if (parts) {
                var t2 = tr(parts.rest.trim());
                if (t2 !== null) {
                    node.nodeValue = node.nodeValue.replace(core, parts.prefix + t2);
                }
            }
        });
    }

    function translateAttributes(root) {
        root.querySelectorAll('[placeholder],[title],[aria-label],input[type=button],input[type=submit]').forEach(function (el) {
            ATTRS.forEach(function (a) {
                var v = el.getAttribute(a);
                if (v) {
                    var t = tr(v);
                    if (t !== null) el.setAttribute(a, t);
                }
            });
            if ((el.type === 'button' || el.type === 'submit') && el.value) {
                var t = tr(el.value);
                if (t !== null) el.value = t;
            }
        });
    }

    function applyTranslations() {
        if (!Object.keys(map).length) return;
        translateTextNodes(document.body);
        translateAttributes(document.body);
    }

    // Translate native alert() and confirm() messages too.
    var nativeAlert = window.alert, nativeConfirm = window.confirm;
    window.alert = function (msg) { var t = tr(String(msg)); return nativeAlert.call(window, t !== null ? t : msg); };
    window.confirm = function (msg) { var t = tr(String(msg)); return nativeConfirm.call(window, t !== null ? t : msg); };

    // Language change: remember that this is an in-app reload so pages do not bounce to the landing page.
    function bindSelectors() {
        document.querySelectorAll('select.lang-select').forEach(function (sel) {
            if (sel.dataset.bound) return;
            sel.dataset.bound = '1';
            sel.addEventListener('change', function () {
                try { sessionStorage.setItem('app_nav_next', '1'); } catch (e) {}
                document.cookie = 'app_lang=' + encodeURIComponent(sel.value) + '; path=/; max-age=31536000';
                window.location.reload();
            });
        });
    }

    // Mark same-app links and print/back links so the landing redirect is skipped for them.
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[data-keep-app]');
        if (link) {
            try { sessionStorage.setItem('app_nav_next', '1'); } catch (e) {}
        }
    }, true);

    function init() {
        bindSelectors();
        applyTranslations();
        document.documentElement.setAttribute('lang', window.APP_LANG || 'en');
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
