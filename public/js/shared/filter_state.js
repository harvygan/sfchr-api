(function (window) {
    'use strict';

    var PREFIX = 'hrmis.filters.v2';
    var DEFAULT_TTL_MS = 90 * 24 * 60 * 60 * 1000;

    function normalizePart(value) {
        return String(value == null ? '' : value)
            .trim()
            .replace(/[^a-zA-Z0-9_.-]/g, '_');
    }

    function storageAvailable() {
        try {
            var key = '__hrmis_filter_state_probe__';
            window.localStorage.setItem(key, '1');
            window.localStorage.removeItem(key);
            return true;
        } catch (error) {
            return false;
        }
    }

    function create(config) {
        config = config || {};
        var userId = normalizePart(config.userId);
        var context = normalizePart(config.context || 'backoffice');
        var pageKey = normalizePart(config.pageKey);
        var version = Number(config.version || 2);
        var ttlMs = Number(config.ttlMs || DEFAULT_TTL_MS);
        var key = [PREFIX, context, userId, pageKey].join('.');
        var usable = !!userId && !!pageKey && storageAvailable();

        function read(sanitizer) {
            if (!usable) return null;

            try {
                var raw = window.localStorage.getItem(key);
                if (!raw) return null;
                var envelope = JSON.parse(raw);
                var savedAt = Number(envelope.savedAt || 0);
                if (envelope.version !== version || envelope.userId !== userId || envelope.pageKey !== pageKey || !savedAt || Date.now() - savedAt > ttlMs || !envelope.filters || typeof envelope.filters !== 'object') {
                    window.localStorage.removeItem(key);
                    return null;
                }
                return typeof sanitizer === 'function' ? sanitizer(envelope.filters) : envelope.filters;
            } catch (error) {
                try { window.localStorage.removeItem(key); } catch (ignored) {}
                return null;
            }
        }

        function save(filters) {
            if (!usable || !filters || typeof filters !== 'object') return false;

            try {
                window.localStorage.setItem(key, JSON.stringify({
                    version: version,
                    userId: userId,
                    pageKey: pageKey,
                    savedAt: Date.now(),
                    filters: filters
                }));
                return true;
            } catch (error) {
                return false;
            }
        }

        function clear() {
            if (!usable) return;
            try { window.localStorage.removeItem(key); } catch (error) {}
        }

        return {
            key: key,
            load: read,
            save: save,
            clear: clear,
            sanitize: function (filters, sanitizer) {
                return typeof sanitizer === 'function' ? sanitizer(filters || {}) : (filters || {});
            },
            available: usable
        };
    }

    function restoreSelectValue(select, value) {
        var element = typeof select === 'string' ? document.querySelector(select) : select;
        if (!element) return '';

        var candidate = value == null ? '' : String(value);
        var valid = !candidate;

        if (candidate && element.options) {
            Array.prototype.some.call(element.options, function (option) {
                if (String(option.value) === candidate && !option.disabled) {
                    valid = true;
                    return true;
                }
                return false;
            });
        }

        element.value = valid ? candidate : '';
        return element.value || '';
    }

    function createReloadScheduler(callback) {
        var timer = null;

        return function () {
            if (timer !== null) return;

            timer = window.setTimeout(function () {
                timer = null;
                callback();
            }, 0);
        };
    }

    window.HrmisFilterState = {
        create: create,
        restoreSelectValue: restoreSelectValue,
        createReloadScheduler: createReloadScheduler,
        defaultTtlMs: DEFAULT_TTL_MS
    };
})(window);
