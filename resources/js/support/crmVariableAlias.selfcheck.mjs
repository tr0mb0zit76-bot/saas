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
// Visible body is the alias (token only in title=)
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
// Bare merge tokens for known paths are gone (only remain inside title="…")
assert.equal(withChips.includes('>{counterparty.contact_person}<'), false);
assert.equal(withChips.includes('>{offer.price}<'), false);

const restored = aliasChipsToTokens(withChips);
assert.equal(restored, htmlIn);

// Round-trip with nested tags / attrs
const nested = tokensToAliasChips(
    '<td style="color:red">{counterparty.contact_person}</td>',
    index,
);
assert.match(nested, new RegExp(CRM_VAR_CHIP_ATTR));
assert.equal(aliasChipsToTokens(nested), '<td style="color:red">{counterparty.contact_person}</td>');

// Inline insert must keep surrounding greeting text
const greet = '<div>Добрый день, <strong>[Имя Отчество]</strong>!</div>';
const greetChip = insertChipIntoHtml(greet, chip);
assert.equal(greetChip.changed, true);
assert.match(greetChip.html, /Добрый день,/);
assert.match(greetChip.html, new RegExp(CRM_VAR_CHIP_ATTR));
assert.doesNotMatch(greetChip.html, /\[Имя Отчество\]/);
assert.match(greetChip.html, /!/);

const selectedReplace = insertChipIntoHtml(
    'Добрый день, [Имя Отчество]!',
    chip,
    { selectedText: '[Имя Отчество]' },
);
assert.equal(selectedReplace.html, `Добрый день, ${chip}!`);

// Must not wipe neighbors when content is only greeting + punct
const punctOnly = insertChipIntoHtml('Добрый день,!', chip);
assert.equal(punctOnly.html, `Добрый день,${chip}!`);

console.log('crmVariableAlias.selfcheck: ok');
