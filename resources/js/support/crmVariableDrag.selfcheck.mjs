/**
 * Runnable check for crmVariableDrag (node --test or plain assert).
 * Run: node resources/js/support/crmVariableDrag.selfcheck.mjs
 */
import assert from 'node:assert/strict';
import {
    CRM_VARIABLE_MIME,
    clearCrmVariableDrag,
    formatCrmVariableToken,
    getActiveCrmVariableDrag,
    isCrmVariableDragActive,
    readCrmVariableDragToken,
    resolveCrmVariableDropMode,
    resolveCrmVariableInsertMode,
    writeCrmVariableDrag,
} from './crmVariableDrag.js';

assert.equal(formatCrmVariableToken('offer.price'), '{offer.price}');
assert.equal(formatCrmVariableToken('  route.city  '), '{route.city}');
assert.equal(formatCrmVariableToken(''), '');

const store = new Map();
const dt = {
    effectAllowed: 'none',
    setData(type, value) {
        store.set(type, value);
    },
    getData(type) {
        return store.get(type) ?? '';
    },
};

assert.equal(isCrmVariableDragActive(), false);
writeCrmVariableDrag(dt, 'counterparty.name', { label: 'Контрагент: Наименование' });
assert.equal(isCrmVariableDragActive(), true);
assert.deepEqual(getActiveCrmVariableDrag(), {
    path: 'counterparty.name',
    label: 'Контрагент: Наименование',
});
assert.equal(dt.effectAllowed, 'copy');
assert.equal(store.get(CRM_VARIABLE_MIME), 'counterparty.name');
assert.equal(store.get('text/plain'), 'Контрагент: Наименование');
assert.notEqual(store.get('text/plain'), '{counterparty.name}');
assert.equal(readCrmVariableDragToken(dt), '{counterparty.name}');

// Iframe drop often has empty DataTransfer — memory fallback must still resolve.
const emptyDt = {
    getData() {
        return '';
    },
};
assert.equal(readCrmVariableDragToken(emptyDt), '{counterparty.name}');
assert.equal(readCrmVariableDragToken(null), '{counterparty.name}');

clearCrmVariableDrag();
assert.equal(isCrmVariableDragActive(), false);
assert.equal(getActiveCrmVariableDrag(), null);
assert.equal(readCrmVariableDragToken(emptyDt), '');

store.clear();
writeCrmVariableDrag(dt, 'offer.price');
assert.equal(store.get('text/plain'), 'offer.price');
assert.equal(readCrmVariableDragToken(dt), '{offer.price}');
clearCrmVariableDrag();

assert.equal(
    resolveCrmVariableInsertMode({
        hasRangeSelection: true,
        hasCollapsedCaret: false,
        dropOnOrNearSelectedText: true,
    }),
    'replace-selection',
);
assert.equal(
    resolveCrmVariableInsertMode({
        hasRangeSelection: false,
        hasCollapsedCaret: true,
        dropOnOrNearSelectedText: true,
    }),
    'insert-at-caret',
);
assert.equal(
    resolveCrmVariableInsertMode({
        hasRangeSelection: false,
        hasCollapsedCaret: false,
        dropOnOrNearSelectedText: true,
    }),
    'append-selected',
);
assert.equal(
    resolveCrmVariableInsertMode({
        hasRangeSelection: false,
        hasCollapsedCaret: false,
        dropOnOrNearSelectedText: false,
    }),
    'insert-new',
);

assert.equal(
    resolveCrmVariableDropMode({
        hasTextHost: true,
        hasDropPointCaret: true,
        hasRangeSelection: true,
        rangeInSameHost: true,
    }),
    'replace-selection',
);
assert.equal(
    resolveCrmVariableDropMode({
        hasTextHost: true,
        hasDropPointCaret: true,
        hasRangeSelection: false,
        rangeInSameHost: false,
    }),
    'insert-at-caret',
);
assert.equal(
    resolveCrmVariableDropMode({
        hasTextHost: true,
        hasDropPointCaret: false,
        hasRangeSelection: false,
        rangeInSameHost: false,
    }),
    'append-host',
);
assert.equal(
    resolveCrmVariableDropMode({
        hasTextHost: false,
        hasDropPointCaret: false,
        hasRangeSelection: false,
        rangeInSameHost: false,
    }),
    'insert-new',
);

console.log('crmVariableDrag.selfcheck: ok');
