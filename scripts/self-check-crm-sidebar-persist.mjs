import assert from 'node:assert/strict';
import {
    mergeRequiredExpandedGroups,
    readSidebarShellCollapsedFromStorage,
    readStringArrayFromStorage,
    sidebarPrefStorageKey,
    toggleExpandedGroupState,
} from '../resources/js/support/crmSidebarMenuPersist.js';

assert.equal(sidebarPrefStorageKey('crm-sidebar-expanded-groups-v1', 42), 'crm-sidebar-expanded-groups-v1_42');
assert.equal(sidebarPrefStorageKey('crm-sidebar-expanded-groups-v1', null), null);
assert.equal(sidebarPrefStorageKey('crm-sidebar-expanded-groups-v1', ''), null);

assert.deepEqual(
    mergeRequiredExpandedGroups(['favorites'], ['finance', 'favorites'], ['finance']),
    ['favorites'],
);
assert.deepEqual(
    mergeRequiredExpandedGroups(['favorites'], ['finance', 'favorites'], []),
    ['favorites', 'finance'],
);

assert.deepEqual(
    toggleExpandedGroupState(['finance', 'planning'], [], 'finance'),
    { expanded: ['planning'], userCollapsed: ['finance'] },
);
assert.deepEqual(
    toggleExpandedGroupState(['planning'], ['finance'], 'finance'),
    { expanded: ['planning', 'finance'], userCollapsed: [] },
);

const mem = new Map();
const storage = {
    getItem: (k) => (mem.has(k) ? mem.get(k) : null),
    setItem: (k, v) => { mem.set(k, String(v)); },
};
storage.setItem('crm-sidebar-expanded-groups', JSON.stringify(['reports']));
assert.deepEqual(
    readStringArrayFromStorage(storage, 'crm-sidebar-expanded-groups-v1_7', 'crm-sidebar-expanded-groups'),
    ['reports'],
);
assert.equal(mem.get('crm-sidebar-expanded-groups-v1_7'), JSON.stringify(['reports']));

storage.setItem('crm-sidebar-collapsed', '1');
assert.equal(
    readSidebarShellCollapsedFromStorage(storage, 'crm-sidebar-collapsed-v1_7', 'crm-sidebar-collapsed'),
    true,
);
assert.equal(mem.get('crm-sidebar-collapsed-v1_7'), '1');

console.log('self-check-crm-sidebar-persist: ok');
