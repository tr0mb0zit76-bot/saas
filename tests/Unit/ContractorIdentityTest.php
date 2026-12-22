<?php

namespace Tests\Unit;

use App\Support\ContractorIdentity;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContractorIdentityTest extends TestCase
{
    #[Test]
    public function it_normalizes_inn_to_digits_only(): void
    {
        $this->assertSame('7707083893', ContractorIdentity::normalizeInn('77 07 083893'));
        $this->assertSame('123456789012', ContractorIdentity::normalizeInn(' 123-456-789-012 '));
        $this->assertNull(ContractorIdentity::normalizeInn(''));
        $this->assertNull(ContractorIdentity::normalizeInn('   '));
        $this->assertNull(ContractorIdentity::normalizeInn(null));
    }

    #[Test]
    public function it_keeps_foreign_tax_id_for_non_resident(): void
    {
        $this->assertSame(
            '91150781MACFYMMY6A',
            ContractorIdentity::normalizeInn('91150781MACFYMMY6A', true),
        );
        $this->assertSame(
            '91150781MACFYMMY6A',
            ContractorIdentity::normalizeInn(' 91150781MACFYMMY6A ', true),
        );
        $this->assertTrue(ContractorIdentity::shouldSkipRussianPartyLookup('91150781MACFYMMY6A', true));
    }

    #[Test]
    public function it_does_not_strip_letters_from_foreign_tax_id_even_without_flag(): void
    {
        $this->assertSame(
            '91150781MACFYMMY6A',
            ContractorIdentity::normalizeInn('91150781MACFYMMY6A'),
        );
        $this->assertSame('911507816', preg_replace('/\D+/', '', '91150781MACFYMMY6A'));
    }

    #[Test]
    public function it_derives_non_resident_from_registration_country(): void
    {
        $this->assertSame(['RU', false], ContractorIdentity::resolveRegistration(null, false));
        $this->assertSame(['RU', false], ContractorIdentity::resolveRegistration('ru', true));
        $this->assertSame(['KZ', true], ContractorIdentity::resolveRegistration('kz', false));
        $this->assertSame([null, true], ContractorIdentity::resolveRegistration('', true));
        $this->assertTrue(ContractorIdentity::isRussianResident('RU'));
        $this->assertFalse(ContractorIdentity::isRussianResident(null, true));
        $this->assertSame('ИНН', ContractorIdentity::taxIdLabel('RU'));
        $this->assertSame('ИНН', ContractorIdentity::taxIdLabel(null, false));
        $this->assertSame('БИН / ИИН', ContractorIdentity::taxIdLabel('KZ'));
        $this->assertSame('Налоговый номер', ContractorIdentity::taxIdLabel('CN'));
        $this->assertSame('Налоговый номер', ContractorIdentity::taxIdLabel(null, true));
    }

    #[Test]
    public function it_keeps_letters_in_non_russian_account_numbers(): void
    {
        $this->assertSame('KZ86125KZT5004100100', ContractorIdentity::normalizeBankAccountNumber('KZ86 125KZT5004100100', 'KZ'));
        $this->assertSame('40702810900000000001', ContractorIdentity::normalizeBankAccountNumber('40702 810 9 0000 0000001', 'RU'));
        $this->assertSame('1234567890', ContractorIdentity::normalizeBankAccountNumber('1234-567890', 'CN'));
    }

    #[Test]
    public function it_trims_company_name(): void
    {
        $this->assertSame('ООО Ромашка', ContractorIdentity::normalizeName('  ООО Ромашка  '));
        $this->assertSame('', ContractorIdentity::normalizeName('   '));
    }
}
