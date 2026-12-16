/**
 * Runnable check for crmVariableDrag (node --test or plain assert).
 * Run: node resources/js/support/crmVariableDrag.selfcheck.mjs
 */
import assert from 'node:assert/strict';
import {
    CRM_VARIABLE_MIME,
    clearCrmVariableDrag,
    formatCrmVariableToken,
    isCrmVariableDragActive,
    readCrmVariableDragToken,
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
writeCrmVariableDrag(dt, 'counterparty.name');
assert.equal(isCrmVariableDragActive(), true);
assert.equal(dt.effectAllowed, 'copy');
assert.equal(store.get(CRM_VARIABLE_MIME), 'counterparty.name');
assert.equal(store.get('text/plain'), '{counterparty.name}');
assert.equal(readCrmVariableDragToken(dt), '{counterparty.name}');
clearCrmVariableDrag();
assert.equal(isCrmVariableDragActive(), false);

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
    resolveCrmVariableInsertMode({
        hasRangeSelection: true,
        hasCollapsedCaret: false,
        dropOnOrNearSelectedText: false,
    }),
    'replace-selection',
);

console.log('crmVariableDrag.selfcheck: ok');
