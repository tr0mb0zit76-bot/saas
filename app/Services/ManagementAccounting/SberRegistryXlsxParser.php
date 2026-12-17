<?php

namespace App\Services\ManagementAccounting;

/**
 * @deprecated Prefer BankStatementXlsxParser (supports Sber + VTB + ATB/faktura).
 */
class SberRegistryXlsxParser
{
    public const BANK_REGISTRY_V1 = BankStatementXlsxParser::FORMAT_SBER_REGISTRY;

    /** @deprecated Use BANK_REGISTRY_V1 */
    public const FORMAT = self::BANK_REGISTRY_V1;

    public function __construct(
        private readonly BankStatementXlsxParser $parser = new BankStatementXlsxParser,
    ) {}

    /**
     * @return array{
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    public function parse(string $path): array
    {
        $parsed = $this->parser->parse($path);

        return [
            'account_number' => $parsed['account_number'],
            'period_from' => $parsed['period_from'],
            'period_to' => $parsed['period_to'],
            'lines' => $parsed['lines'],
        ];
    }
}
