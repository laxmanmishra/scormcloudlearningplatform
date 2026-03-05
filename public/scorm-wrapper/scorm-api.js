/**
 * scorm-api.js
 * ============
 * Lightweight SCORM 1.2 / SCORM 2004 API shim.
 *
 * Exposes the standard window.API (SCORM 1.2) and window.API_1484_11 (SCORM 2004)
 * objects so that Articulate Rise / any SCO can call LMSInitialize, LMSSetValue, etc.
 *
 * Data is stored in-memory and flushed to the wrapper (parent) via postMessage
 * or direct object reference.
 */

(function (global) {
    'use strict';

    // -------------------------------------------------------------------------
    // Internal state store
    // -------------------------------------------------------------------------
    const store = {
        // SCORM 1.2 CMI data model
        'cmi.core.lesson_status'    : 'not attempted',
        'cmi.core.session_time'     : '0000:00:00.00',
        'cmi.core.score.raw'        : '',
        'cmi.core.score.min'        : '0',
        'cmi.core.score.max'        : '100',
        'cmi.core.lesson_location'  : '',
        'cmi.core.student_id'       : '',
        'cmi.core.student_name'     : 'Guest User',
        'cmi.suspend_data'          : '',
        'cmi.launch_data'           : '',
        // SCORM 2004 CMI data model
        'cmi.completion_status'     : 'not attempted',
        'cmi.success_status'        : 'unknown',
        'cmi.score.scaled'          : '',
        'cmi.score.raw'             : '',
        'cmi.location'              : '',
        'cmi.session_time'          : 'PT0S',
        'cmi.total_time'            : 'PT0S',
        'cmi.learner_id'            : '',
        'cmi.learner_name'          : 'Guest User',
        'cmi.suspend_data'          : '',
    };

    let lastError = '0';

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    function notify(key, value) {
        // Notify parent wrapper frame via postMessage
        try {
            if (global.parent && global.parent !== global) {
                global.parent.postMessage({ type: 'scorm_set', key, value }, '*');
            }
        } catch (_) {}
    }

    function parseISO8601Duration(iso) {
        // Converts PT1H30M15S → seconds
        const m = /PT(?:(\d+)H)?(?:(\d+)M)?(?:([\d.]+)S)?/.exec(iso || '');
        if (!m) return 0;
        return (parseInt(m[1] || 0) * 3600) + (parseInt(m[2] || 0) * 60) + parseFloat(m[3] || 0);
    }

    function parseHHMMSS(t) {
        // Converts HHHH:MM:SS.ss → seconds
        const parts = (t || '0:0:0').split(':');
        return (parseInt(parts[0] || 0) * 3600) + (parseInt(parts[1] || 0) * 60) + parseFloat(parts[2] || 0);
    }

    // -------------------------------------------------------------------------
    // SCORM 1.2 API  (window.API)
    // -------------------------------------------------------------------------
    const SCORM12 = {
        LMSInitialize: function (param) {
            lastError = '0';
            notify('LMSInitialize', param);
            return 'true';
        },
        LMSFinish: function (param) {
            lastError = '0';
            notify('LMSFinish', param);
            global.dispatchEvent(new CustomEvent('scorm:finish', { detail: store }));
            return 'true';
        },
        LMSGetValue: function (element) {
            lastError = '0';
            return store[element] !== undefined ? String(store[element]) : '';
        },
        LMSSetValue: function (element, value) {
            lastError = '0';
            store[element] = value;
            notify(element, value);

            if (element === 'cmi.core.lesson_status') {
                global.dispatchEvent(new CustomEvent('scorm:statusChange', { detail: { status: value, store } }));
            }
            return 'true';
        },
        LMSCommit: function (param) {
            lastError = '0';
            notify('LMSCommit', store);
            return 'true';
        },
        LMSGetLastError   : function () { return lastError; },
        LMSGetErrorString : function (code) { return errorStrings[code] || 'Unknown error'; },
        LMSGetDiagnostic  : function (code) { return ''; },
    };

    // -------------------------------------------------------------------------
    // SCORM 2004 API  (window.API_1484_11)
    // -------------------------------------------------------------------------
    const SCORM2004 = {
        Initialize: function (param) {
            lastError = '0';
            notify('Initialize', param);
            return 'true';
        },
        Terminate: function (param) {
            lastError = '0';
            notify('Terminate', param);
            global.dispatchEvent(new CustomEvent('scorm:finish', { detail: store }));
            return 'true';
        },
        GetValue: function (element) {
            lastError = '0';
            return store[element] !== undefined ? String(store[element]) : '';
        },
        SetValue: function (element, value) {
            lastError = '0';
            store[element] = value;
            notify(element, value);

            if (element === 'cmi.completion_status' || element === 'cmi.success_status') {
                global.dispatchEvent(new CustomEvent('scorm:statusChange', {
                    detail: {
                        completion: store['cmi.completion_status'],
                        success   : store['cmi.success_status'],
                        store,
                    },
                }));
            }
            return 'true';
        },
        Commit: function (param) {
            lastError = '0';
            notify('Commit', store);
            return 'true';
        },
        GetLastError   : function () { return lastError; },
        GetErrorString : function (code) { return errorStrings[code] || 'Unknown error'; },
        GetDiagnostic  : function (code) { return ''; },
    };

    const errorStrings = {
        '0'  : 'No Error',
        '101': 'General Exception',
        '201': 'Invalid argument error',
        '301': 'Not initialized',
        '401': 'Not implemented error',
        '101': 'General initialization failure',
    };

    // -------------------------------------------------------------------------
    // Expose both APIs on window (SCO discovery walks up the frame tree)
    // -------------------------------------------------------------------------
    global.API         = SCORM12;
    global.API_1484_11 = SCORM2004;

    // Helper for wrapper — read current data model snapshot
    global.getScormData = function () { return Object.assign({}, store); };

    // Helper — get elapsed seconds from session_time field
    global.getSessionSeconds = function () {
        const raw = store['cmi.session_time'] || store['cmi.core.session_time'] || '';
        return raw.includes('PT') ? parseISO8601Duration(raw) : parseHHMMSS(raw);
    };

}(window));
