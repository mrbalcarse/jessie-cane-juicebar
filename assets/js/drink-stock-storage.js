/**
 * Per-branch drink stock in localStorage (jessieDrinkStockStatus).
 * Legacy flat { itemId: boolean } is migrated once to byBranch for Fairview + SJDM.
 */
(function (global) {
    var STORAGE_KEY = 'jessieDrinkStockStatus';
    var CHANNEL = 'jessie-drink-stock';
    var BRANCH_FAIRVIEW = 'SM Fairview';
    var BRANCH_SJDM = 'SM San Jose del Monte';

    function readRaw() {
        try {
            return JSON.parse(global.localStorage.getItem(STORAGE_KEY) || '{}');
        } catch (_) {
            return {};
        }
    }

    function isPlainObject(o) {
        return o && typeof o === 'object' && !Array.isArray(o);
    }

    function isLegacyFlatMap(raw) {
        if (!isPlainObject(raw)) return false;
        if (raw.byBranch && typeof raw.byBranch === 'object') return false;
        return true;
    }

    function migrateIfNeeded() {
        var raw = readRaw();
        if (isPlainObject(raw) && isPlainObject(raw.byBranch)) {
            return;
        }
        var next = { byBranch: {} };
        next.byBranch[BRANCH_FAIRVIEW] = {};
        next.byBranch[BRANCH_SJDM] = {};
        if (isLegacyFlatMap(raw)) {
            var legacy = {};
            Object.keys(raw).forEach(function (k) {
                if (k === 'byBranch') return;
                legacy[k] = raw[k];
            });
            next.byBranch[BRANCH_FAIRVIEW] = Object.assign({}, legacy);
            next.byBranch[BRANCH_SJDM] = Object.assign({}, legacy);
        }
        global.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
        notifyListeners();
    }

    function notifyListeners() {
        try {
            if (!global.__jessieDrinkStockBC) {
                global.__jessieDrinkStockBC = new global.BroadcastChannel(CHANNEL);
            }
            global.__jessieDrinkStockBC.postMessage({ type: 'drink-stock', t: Date.now() });
        } catch (_) {}
    }

    function canonicalBranch(branch) {
        var s = String(branch || '').toLowerCase();
        if (s.indexOf('san jose') !== -1 || s.indexOf('sjdm') !== -1) return BRANCH_SJDM;
        if (s.indexOf('fairview') !== -1) return BRANCH_FAIRVIEW;
        if (branch === BRANCH_SJDM || branch === BRANCH_FAIRVIEW) return branch;
        return '';
    }

    function writeByBranch(byBranch) {
        var payload = { byBranch: byBranch };
        global.localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
        notifyListeners();
    }

    function getBranchMap(branch) {
        migrateIfNeeded();
        var c = canonicalBranch(branch);
        if (!c) return {};
        var raw = readRaw();
        var slice = (raw.byBranch && raw.byBranch[c]) || {};
        return Object.assign({}, slice);
    }

    function getItemAvailability(branch, itemId) {
        var m = getBranchMap(branch);
        var k = String(itemId);
        if (Object.prototype.hasOwnProperty.call(m, k)) return !!m[k];
        return true;
    }

    function setItemAvailability(branch, itemId, isAvailable) {
        migrateIfNeeded();
        var c = canonicalBranch(branch);
        if (!c) return;
        var raw = readRaw();
        var by = Object.assign({}, raw.byBranch || {});
        by[c] = Object.assign({}, by[c] || {});
        by[c][String(itemId)] = !!isAvailable;
        writeByBranch(by);
    }

    /**
     * Merge stock flags into menu items for one branch. Missing branch = no overlay (defaults).
     */
    function applyBranchStockToMenu(menuItems, branch) {
        var b = canonicalBranch(branch);
        if (!b || !Array.isArray(menuItems)) return menuItems || [];
        return menuItems.map(function (item) {
            if (!item || item.id == null) return item;
            var avail = getItemAvailability(b, item.id);
            return Object.assign({}, item, { isAvailable: avail });
        });
    }

    function subscribe(callback) {
        if (typeof callback !== 'function') return function () {};
        global.__jessieDrinkStockListeners = global.__jessieDrinkStockListeners || [];
        global.__jessieDrinkStockListeners.push(callback);
        function runAll() {
            var list = global.__jessieDrinkStockListeners || [];
            for (var i = 0; i < list.length; i++) {
                try {
                    list[i]();
                } catch (_) {}
            }
        }
        try {
            if (!global.__jessieDrinkStockBCSub) {
                global.__jessieDrinkStockBCSub = new global.BroadcastChannel(CHANNEL);
                global.__jessieDrinkStockBCSub.onmessage = function () {
                    runAll();
                };
            }
        } catch (_) {}
        if (!global.__jessieDrinkStockStorageHooked) {
            global.__jessieDrinkStockStorageHooked = true;
            global.addEventListener('storage', function (e) {
                if (e.key === STORAGE_KEY) runAll();
            });
        }
        return function () {
            var list = global.__jessieDrinkStockListeners || [];
            var idx = list.indexOf(callback);
            if (idx !== -1) list.splice(idx, 1);
        };
    }

    global.DrinkStockStorage = {
        STORAGE_KEY: STORAGE_KEY,
        BRANCH_FAIRVIEW: BRANCH_FAIRVIEW,
        BRANCH_SJDM: BRANCH_SJDM,
        migrateIfNeeded: migrateIfNeeded,
        getBranchMap: getBranchMap,
        getItemAvailability: getItemAvailability,
        setItemAvailability: setItemAvailability,
        applyBranchStockToMenu: applyBranchStockToMenu,
        subscribe: subscribe
    };
})(typeof window !== 'undefined' ? window : this);
