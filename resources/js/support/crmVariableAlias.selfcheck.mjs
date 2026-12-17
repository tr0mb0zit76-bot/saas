/**
 * Run: node resources/js/support/crmVariableAlias.selfcheck.mjs
 */
import assert from 'node:assert/strict';
import {
    CRM_VAR_CHIP_ATTR,
    CRM_VAR_CHIP_CLASS,
    aliasChipsToTokens,
    buildCrmVariableChipHtml,
    buildCrmVariableLabelIndex,
    formatCrmVariableToken,
    insertChipIntoHtml,
    parseCrmVariablePath,
    tokensToAliasChips,
} from './crmVariableAlias.js';

assert.equal(formatCrmVariableToken('counterparty.contact_person'), '{counterparty.contact_person}');
assert.equal(parseCrmVariablePath('{counterparty.contact_person}'), 'counterparty.contact_person');
assert.equal(parseCrmVariablePath('counterparty.contact_person'), 'counterparty.contact_person');

const index = buildCrmVariableLabelIndex([
    { path: 'counterparty.contact_person', label: 'Контрагент: Контактное лицо' },
    { path: 'offer.price', label: 'Ставка' },
]);
assert.equal(index.get('counterparty.contact_person'), 'Контрагент: Контактное лицо');

const chip = buildCrmVariableChipHtml('counterparty.contact_person', 'Контрагент: Контактное лицо');
assert.match(chip, new RegExp(CRM_VAR_CHIP_CLASS));
assert.match(chip, new RegExp(`${CRM_VAR_CHIP_ATTR}="counterparty\\.contact_person"`));
assert.match(chip, /Контрагент: Контактное лицо/);
assert.match(chip, /title="\{counterparty\.contact_person\}"/);
assert.equal(
    chip.replace(/ title="[^"]*"/, '').includes('{counterparty.contact_person}'),
    false,
);

const htmlIn = '<p>Уважаемый {counterparty.contact_person}! Цена {offer.price} {unknown.field}</p>';
const withChips = tokensToAliasChips(htmlIn, index);
assert.match(withChips, /Контрагент: Контактное лицо/);
assert.match(withChips, /Ставка/);
assert.match(withChips, /\{unknown\.field\}/);
assert.match(withChips, new RegExp(CRM_VAR_CHIP_ATTR));
assert.equal(withChips.includes('>{counterparty.contact_person}<'), false);
assert.equal(withChips.includes('>{offer.price}<'), false);

const restored = aliasChipsToTokens(withChips);
assert.equal(restored, htmlIn);

const nested = tokensToAliasChips(
    '<td style="color:red">{counterparty.contact_person}</td>',
    index,
);
assert.match(nested, new RegExp(CRM_VAR_CHIP_ATTR));
assert.equal(aliasChipsToTokens(nested), '<td style="color:red">{counterparty.contact_person}</td>');

// Word: selection replace only — neighbors stay
const greet = 'Добрый день, [Имя Отчество]! Спасибо.';
const sel = insertChipIntoHtml(greet, chip, { selectedText: '[Имя Отчество]' });
assert.equal(sel.changed, true);
assert.equal(sel.html, `Добрый день, ${chip}! Спасибо.`);

// Word: caret insert at plain offset — do not eat greeting / later sentence
const caretAt = 'Hello world'.indexOf('world');
const caret = insertChipIntoHtml('Hello world', chip, { atPlainOffset: caretAt });
assert.equal(caret.html, `Hello ${chip}world`);

// Without selection/caret offset — no silent […] rewrite (not Word)
const noOp = insertChipIntoHtml('Добрый день, [Имя Отчество]!', chip);
assert.equal(noOp.changed, false);
assert.equal(noOp.html, 'Добрый день, [Имя Отчество]!');

console.log('crmVariableAlias.selfcheck: ok');
