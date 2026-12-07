<?php

/**
 * VTB IBK Windows gateway agent.
 *
 * Pulls jobs from CRM, talks to h2h.db.vtb.ru via CryptoPro curl (GOST mTLS),
 * posts results back. Use mock=true without CryptoPro for dry runs.
 *
 * Usage:
 *   php gateway.php once
 *   php gateway.php loop
 *   php gateway.php listen
 *   php gateway.php sync
 */

declare(strict_types=1);

$configPath = $argv[2] ?? (__DIR__.DIRECTORY_SEPARATOR.'config.json');
$mode = $argv[1] ?? 'once';

if (! is_file($configPath)) {
    fwrite(STDERR, "Missing config: {$configPath}\nCopy config.example.json → config.json\n");
    exit(1);
}

/** @var array<string, mixed> $config */
$config = json_decode((string) file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
$agent = new VtbIbkGatewayAgent($config);

if ($mode === 'listen') {
    $agent->listen();
    exit(0);
}

if ($mode === 'sync') {
    $result = $agent->signedStatementNow();
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
    exit(($result['ok'] ?? false) ? 0 : 1);
}

if ($mode === 'loop') {
    $interval = max(5, (int) ($config['poll_interval_seconds'] ?? 20));
    while (true) {
        $agent->tick();
        sleep($interval);
    }
}

$agent->tick();

final class VtbIbkGatewayAgent
{
    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    /** @var array<string, mixed>|null */
    private ?array $leasedJob = null;

    private bool $leasedCompleted = false;

    public function tick(): void
    {
        $this->log('poll');
        $poll = $this->request('POST', '/api/integrations/vtb/gateway/poll', []);
        $job = $poll['job'] ?? null;
        if (! is_array($job)) {
            $this->log('idle');

            return;
        }

        $credentials = is_array($poll['credentials'] ?? null) ? $poll['credentials'] : [];
        $soapUrl = (string) data_get($poll, 'vtb.soap_url', 'https://h2h.db.vtb.ru/bss/s/bsi.dll?soap/');
        $type = (string) ($job['type'] ?? '');
        $this->log("job {$job['id']} type={$type}");

        try {
            $result = match ($type) {
                'auth_ping' => $this->runAuthPing($soapUrl, $credentials),
                'fetch_statement' => $this->runFetchStatement($soapUrl, $credentials, is_array($job['payload'] ?? null) ? $job['payload'] : []),
                default => throw new RuntimeException("Unknown job type [{$type}]"),
            };

            $this->request('POST', '/api/integrations/vtb/gateway/complete', [
                'job_id' => $job['id'],
                'lease_token' => $job['lease_token'],
                'status' => 'done',
                'result' => $result,
            ]);
            $this->log("job {$job['id']} done");
        } catch (Throwable $e) {
            $this->request('POST', '/api/integrations/vtb/gateway/complete', [
                'job_id' => $job['id'],
                'lease_token' => $job['lease_token'],
                'status' => 'failed',
                'error' => $this->redact($e->getMessage()),
            ]);
            $this->log("job {$job['id']} failed: ".$this->redact($e->getMessage()));
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    private function runAuthPing(string $soapUrl, array $credentials): array
    {
        if (! empty($this->config['mock'])) {
            return [
                'frontcookie_present' => true,
                'accounts' => [
                    ['Acc' => '40702810100000000000', 'CustomerName' => 'MOCK', 'Rest' => '1000.00'],
                ],
            ];
        }

        $frontcookie = $this->authenticate($soapUrl, $credentials);
        $accountsXml = $this->soapCall($soapUrl, $frontcookie, $this->getAccountsListBody($credentials));

        return [
            'frontcookie_present' => $frontcookie !== '',
            'accounts' => $this->parseAccounts($accountsXml),
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function runFetchStatement(string $soapUrl, array $credentials, array $payload): array
    {
        if (! empty($this->config['mock'])) {
            $account = (string) ($payload['account'] ?? '40702810100000000000');
            $day = (string) ($payload['date_from'] ?? date('Y-m-d', strtotime('-1 day')));

            return [
                'account' => $account,
                'sync_run_id' => $payload['sync_run_id'] ?? null,
                'lines' => [
                    [
                        'account' => $account,
                        'date' => $day,
                        'direction' => 'in',
                        'amount' => 1500.5,
                        'purpose' => 'MOCK поступление ВТБ ИБК',
                        'bank_tx_id' => 'mock-'.md5($account.$day.'in'),
                    ],
                    [
                        'account' => $account,
                        'date' => $day,
                        'direction' => 'out',
                        'amount' => 250.0,
                        'purpose' => 'MOCK списание ВТБ ИБК',
                        'bank_tx_id' => 'mock-'.md5($account.$day.'out'),
                    ],
                ],
            ];
        }

        $frontcookie = $this->authenticate($soapUrl, $credentials);
        // Live path: agent authenticates and returns empty lines until statement XML parser
        // is filled from bank Spec §6 (ImportSignedDocument → GetDocStatus → GetStatement).
        // Auth ping + accounts prove the channel; statement preorder needs signed XML per tenant cert.
        $accountsXml = $this->soapCall($soapUrl, $frontcookie, $this->getAccountsListBody($credentials));
        $accounts = $this->parseAccounts($accountsXml);
        $account = (string) ($payload['account'] ?? data_get($accounts, '0.Acc', ''));

        return [
            'account' => $account,
            'sync_run_id' => $payload['sync_run_id'] ?? null,
            'accounts' => $accounts,
            'lines' => [],
            'note' => 'Background fetch does not sign. Use php gateway.php listen and the Sync button on this PC.',
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function authenticate(string $soapUrl, array $credentials): string
    {
        $custId = (string) ($credentials['cust_id'] ?? '');
        $login = (string) ($credentials['login'] ?? '');
        $password = (string) ($credentials['password'] ?? '');
        if ($custId === '' || $login === '' || $password === '') {
            throw new RuntimeException('CRM did not return cust_id/login/password.');
        }

        $body = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENC="http://schemas.xmlsoap.org/soap/encoding/" xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
<SOAP-ENV:Body SOAP-ENC:encodingStyle="http://schemas.xmlsoap.org/soap/envelope/">
<NS1:Authentication xmlns:NS1="urn:WSAuthentication-Authentication">
<CustID xsi:type="xsd:int">{$custId}</CustID>
</NS1:Authentication>
</SOAP-ENV:Body>
</SOAP-ENV:Envelope>
XML;

        $authHeader = 'Basic '.base64_encode($login.':'.$password);
        $response = $this->cryptoproCurl($soapUrl, $body, [
            'Content-Type: text/xml',
            'Authorization: '.$authHeader,
        ], true);

        if (! preg_match('/frontcookie:\s*(.+)/i', $response['headers'], $m)) {
            throw new RuntimeException('No frontcookie in auth response. Body: '.mb_substr($response['body'], 0, 300));
        }

        return trim($m[1]);
    }

    private function soapCall(string $soapUrl, string $frontcookie, string $body, string $charset = 'UTF-8'): string
    {
        if (strtolower($charset) === 'windows-1251') {
            $encoded = iconv('UTF-8', 'Windows-1251//TRANSLIT', $body);
            if ($encoded === false) {
                throw new RuntimeException('Не удалось собрать SOAP в windows-1251.');
            }
            $body = $encoded;
        }

        $response = $this->cryptoproCurl($soapUrl, $body, [
            'Content-Type: text/xml; charset='.$charset,
            'frontcookie: '.$frontcookie,
            'source: 2fa',
        ], false);
        $httpCode = (int) ($response['http_code'] ?? 0);
        $bodyText = $this->toUtf8($response['body']);
        if ($httpCode >= 400) {
            $preview = trim(preg_replace('/\s+/', ' ', $bodyText) ?? $bodyText);
            throw new RuntimeException(
                'Банк вернул HTTP '.$httpCode.($preview !== '' ? ': '.$this->redact(mb_substr($preview, 0, 180)) : ''),
            );
        }

        return $bodyText;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function getAccountsListBody(array $credentials): string
    {
        $custId = htmlspecialchars((string) ($credentials['cust_id'] ?? ''), ENT_XML1);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENC="http://schemas.xmlsoap.org/soap/encoding/" xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
<SOAP-ENV:Body SOAP-ENC:encodingStyle="http://schemas.xmlsoap.org/soap/envelope/">
<NS1:GetAccountsList xmlns:NS1="urn:WSGetCustomerIntf-GetAccountsList">
<CustID xsi:type="xsd:int">{$custId}</CustID>
<Account xsi:type="xsd:string"><![CDATA[]]></Account>
<BIC xsi:type="xsd:string"><![CDATA[]]></BIC>
<RemoteUser xsi:type="xsd:string"><![CDATA[]]></RemoteUser>
</NS1:GetAccountsList>
</SOAP-ENV:Body>
</SOAP-ENV:Envelope>
XML;
    }

    /**
     * @return list<array<string, string>>
     */
    private function parseAccounts(string $xml): array
    {
        $payload = $this->extractAccountsPayload($xml);
        $accounts = [];

        if ($payload !== '' && preg_match_all('/<Account\b[^>]*>(.*?)<\/Account>/su', $payload, $blocks)) {
            foreach ($blocks[1] as $block) {
                $row = [];
                foreach (['Acc', 'CustID', 'CustomerName', 'BranchID', 'BranchBIC', 'BranchName', 'Rest'] as $field) {
                    if (preg_match('/<'.$field.'>([^<]*)<\/'.$field.'>/u', $block, $m)) {
                        $row[$field] = html_entity_decode($m[1], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    }
                }
                if (($row['Acc'] ?? '') !== '') {
                    $accounts[] = $row;
                }
            }
        }

        if ($accounts !== []) {
            return $accounts;
        }

        if (preg_match_all('/<Acc>([^<]+)<\/Acc>/u', $xml, $matches)) {
            foreach ($matches[1] as $acc) {
                $accounts[] = ['Acc' => html_entity_decode($acc, ENT_XML1 | ENT_QUOTES, 'UTF-8')];
            }
        }

        return $accounts;
    }

    private function extractAccountsPayload(string $xml): string
    {
        if (! preg_match('/<Accounts[^>]*>(.*)<\/Accounts>/su', $xml, $m)) {
            return '';
        }

        $inner = html_entity_decode($m[1], ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $inner = trim($inner);
        if (preg_match('/<!\[CDATA\[(.*)\]\]>/su', $inner, $cd)) {
            return trim($cd[1]);
        }

        return $inner;
    }

    /**
     * @param  list<string>  $headers
     * @return array{headers: string, body: string}
     */
    private function cryptoproCurl(string $url, string $body, array $headers, bool $includeHeaders): array
    {
        $curl = (string) ($this->config['cryptopro_curl'] ?? 'curl');
        $cert = (string) ($this->config['cert_thumbprint'] ?? '');
        if ($cert === '') {
            throw new RuntimeException('config.cert_thumbprint is required for live mode.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'vtb');
        if ($tmp === false) {
            throw new RuntimeException('tempnam failed');
        }
        file_put_contents($tmp, $body);

        $headerArgs = [];
        foreach ($headers as $header) {
            $headerArgs[] = '-H';
            $headerArgs[] = $header;
        }

        if (PHP_OS_FAMILY === 'Windows' && ! str_contains($cert, '\\')) {
            $cert = 'CurrentUser\\MY\\'.$cert;
        }

        $headerFile = $tmp.'.hdr';
        $cmd = array_merge(
            [$curl, '-sS', '--max-time', '60', '--dump-header', $headerFile, '--cert', $cert, '-d', '@'.$tmp],
            $headerArgs,
            [$url],
        );

        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $descriptor, $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($proc)) {
            @unlink($tmp);
            throw new RuntimeException('Failed to start CryptoPro curl.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $headerDump = is_file($headerFile) ? (string) file_get_contents($headerFile) : '';
        @unlink($tmp);
        @unlink($headerFile);

        if ($code !== 0) {
            throw new RuntimeException('curl exit '.$code.': '.mb_substr(trim($stderr.' '.$headerDump), 0, 500));
        }

        $httpCode = 0;
        if (preg_match('/HTTP\/\d(?:\.\d)?\s+(\d+)/', $headerDump, $hm) === 1) {
            $httpCode = (int) $hm[1];
        }

        return [
            'headers' => $headerDump !== '' ? $headerDump : $stderr,
            'body' => $stdout,
            'http_code' => $httpCode,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $payload): array
    {
        $base = rtrim((string) ($this->config['crm_base_url'] ?? ''), '/');
        $token = (string) ($this->config['gateway_token'] ?? '');
        if ($base === '' || $token === '') {
            throw new RuntimeException('crm_base_url and gateway_token are required.');
        }

        $url = $base.$path;
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer '.$token,
        ];

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($raw === false && str_contains($err, 'unexpected eof')) {
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
        }
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('CRM request failed: '.$err);
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true) ?? [];
        if ($status >= 400) {
            throw new RuntimeException('CRM HTTP '.$status.': '.mb_substr($raw, 0, 400));
        }

        return $decoded;
    }

    /**
     * @param  array{date_from?: string, date_to?: string, account?: string}  $options
     * @return array{ok: bool, error: ?string, message: ?string, lines_created: int, lines_skipped: int, accounts: int, reconcile_path: string}
     */
    public function signedStatementNow(array $options = []): array
    {
        $this->leasedJob = null;
        $this->leasedCompleted = false;

        try {
            return $this->performSignedStatement($options);
        } catch (Throwable $e) {
            $this->releaseLease($this->redact($e->getMessage()));

            return $this->publicResult(false, $this->redact($e->getMessage()), 0, 0, 0);
        }
    }

    public function listen(): void
    {
        $port = (int) ($this->config['listen_port'] ?? 17871);
        if ($port < 1 || $port > 65535) {
            $port = 17871;
        }

        $errno = 0;
        $err = '';
        $server = stream_socket_server('tcp://127.0.0.1:'.$port, $errno, $err);
        if ($server === false) {
            fwrite(STDERR, "Cannot listen on 127.0.0.1:{$port}: {$err}\n");
            exit(1);
        }

        $this->log("listen 127.0.0.1:{$port}");
        while (true) {
            $conn = @stream_socket_accept($server, 30);
            if (! is_resource($conn)) {
                continue;
            }
            try {
                $this->handleLocal($conn);
            } catch (Throwable $e) {
                $this->log('listen error: '.$this->redact($e->getMessage()));
            }
            fclose($conn);
        }
    }

    /**
     * @param  resource  $conn
     */
    private function handleLocal($conn): void
    {
        $request = $this->readHttp($conn);
        $origin = $request['origin'];
        if ($origin !== '' && ! $this->originAllowed($origin)) {
            $this->writeHttp($conn, 403, ['ok' => false, 'error' => 'Origin is not allowed.'], '');

            return;
        }

        if ($request['method'] === 'OPTIONS') {
            $this->writeHttp($conn, 204, [], $origin);

            return;
        }

        if ($request['method'] !== 'POST' || $request['path'] !== '/sync') {
            $this->writeHttp($conn, 404, ['ok' => false, 'error' => 'Use POST /sync.'], $origin);

            return;
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($request['body'], true) ?? [];
        $this->log('local sync');
        $result = $this->signedStatementNow([
            'date_from' => isset($payload['date_from']) ? (string) $payload['date_from'] : null,
            'date_to' => isset($payload['date_to']) ? (string) $payload['date_to'] : null,
            'account' => isset($payload['account']) ? (string) $payload['account'] : null,
        ]);
        $this->writeHttp($conn, 200, $result, $origin);
    }

    /**
     * @param  resource  $conn
     * @return array{method: string, path: string, origin: string, body: string}
     */
    private function readHttp($conn): array
    {
        stream_set_timeout($conn, 15);
        $raw = '';
        while (! str_contains($raw, "\r\n\r\n")) {
            $chunk = fread($conn, 8192);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $raw .= $chunk;
            if (strlen($raw) > 65536) {
                break;
            }
        }

        [$head, $body] = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');
        $length = 0;
        if (preg_match('/^Content-Length:\s*(\d+)/mi', $head, $m)) {
            $length = min(100000, (int) $m[1]);
        }
        while (strlen($body) < $length) {
            $chunk = fread($conn, $length - strlen($body));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $body .= $chunk;
        }

        $method = '';
        $path = '/';
        if (preg_match('/^(OPTIONS|POST|GET)\s+(\S+)/', $head, $rm)) {
            $method = $rm[1];
            $path = parse_url($rm[2], PHP_URL_PATH) ?: '/';
        }
        $origin = '';
        if (preg_match('/^Origin:\s*(\S+)/mi', $head, $om)) {
            $origin = $om[1];
        }

        return ['method' => $method, 'path' => $path, 'origin' => $origin, 'body' => $body];
    }

    /**
     * @param  resource  $conn
     * @param  array<string, mixed>  $payload
     */
    private function writeHttp($conn, int $status, array $payload, string $origin): void
    {
        $json = $status === 204 ? '' : (json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?: '{}');
        $reason = match ($status) {
            200 => 'OK',
            204 => 'No Content',
            403 => 'Forbidden',
            404 => 'Not Found',
            default => 'Error',
        };
        $headers = [
            "HTTP/1.1 {$status} {$reason}",
            'Content-Type: application/json; charset=utf-8',
            'Content-Length: '.strlen($json),
            'Connection: close',
            'Access-Control-Allow-Methods: POST, OPTIONS',
            'Access-Control-Allow-Headers: Content-Type, Accept',
            'Access-Control-Allow-Private-Network: true',
            'Access-Control-Max-Age: 600',
            'Vary: Origin',
        ];
        if ($origin !== '' && $this->originAllowed($origin)) {
            $headers[] = 'Access-Control-Allow-Origin: '.$origin;
        }

        fwrite($conn, implode("\r\n", $headers)."\r\n\r\n".$json);
    }

    private function originAllowed(string $origin): bool
    {
        $crm = (string) ($this->config['crm_base_url'] ?? '');
        $parts = parse_url($crm);
        $crmOrigin = '';
        if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
            $crmOrigin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        }

        return in_array($origin, array_filter([
            $crmOrigin,
            'https://orientum.traklo.pro',
            'http://saas.local',
            'https://saas.local',
            'http://localhost',
            'http://127.0.0.1',
        ]), true);
    }

    /**
     * @param  array{date_from?: string|null, date_to?: string|null, account?: string|null}  $options
     * @return array{ok: bool, error: ?string, message: ?string, lines_created: int, lines_skipped: int, accounts: int, reconcile_path: string}
     */
    private function performSignedStatement(array $options): array
    {
        if (! empty($this->config['mock'])) {
            return $this->publicResult(false, 'В config.json включён mock. Для подписи боевого запроса нужен mock:false.', 0, 0, 0);
        }

        $dateFromInput = trim((string) ($options['date_from'] ?? ''));
        $dateToInput = trim((string) ($options['date_to'] ?? ''));
        $dateFrom = $this->isoDate($dateFromInput !== '' ? $dateFromInput : date('Y-m-d', strtotime('-3 days')));
        $dateTo = $this->isoDate($dateToInput !== '' ? $dateToInput : date('Y-m-d'));
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $span = (int) round((strtotime($dateTo) - strtotime($dateFrom)) / 86400);
        if ($span > 31) {
            throw new RuntimeException('Период выписки не длиннее 31 дня.');
        }

        $onlyAccount = trim((string) ($options['account'] ?? ''));
        $ctx = $this->crmContext();
        $credentials = is_array($ctx['credentials'] ?? null) ? $ctx['credentials'] : [];
        $soapUrl = (string) data_get($ctx, 'vtb.soap_url', 'https://h2h.db.vtb.ru/bss/s/bsi.dll?soap/');

        $this->log('sign-sync auth');
        $cookie = $this->authenticate($soapUrl, $credentials);
        $accounts = $this->parseAccounts($this->soapCall($soapUrl, $cookie, $this->getAccountsListBody($credentials)));
        if ($onlyAccount !== '') {
            $accounts = array_values(array_filter(
                $accounts,
                fn (array $row): bool => (string) ($row['Acc'] ?? '') === $onlyAccount,
            ));
        }
        if ($accounts === []) {
            throw new RuntimeException('Банк не вернул счета для запроса выписки.');
        }

        $created = 0;
        $skipped = 0;
        $importId = null;
        $hardErrors = [];
        $notes = [];

        foreach ($accounts as $accountRow) {
            $account = (string) ($accountRow['Acc'] ?? '');
            $branch = trim((string) ($accountRow['BranchID'] ?? ''));
            $bic = trim((string) ($accountRow['BranchBIC'] ?? ''));
            if ($account === '' || $branch === '') {
                $hardErrors[] = 'У счёта нет номера или BranchID (KBOPID), запрос не подписан.';
                continue;
            }

            try {
                $recordId = $this->importSignedStatement($soapUrl, $cookie, $credentials, $account, $branch, $dateFrom, $dateTo);
                $this->waitStatementStatus($soapUrl, $cookie, $credentials, $recordId);
                $lines = [];
                for ($day = $dateFrom; $day <= $dateTo; $day = date('Y-m-d', strtotime($day.' +1 day'))) {
                    $doc = $this->fetchStatementDoc($soapUrl, $cookie, $credentials, $account, $bic, $day);
                    $parsed = $this->parseStatementLines($doc, $account, $day);
                    if ($parsed === [] && $this->hasUnparsedOperationRows($doc)) {
                        $tags = $this->tagNames($doc);
                        $notes[] = 'Банк вернул документ выписки, но строки операций не распознаны'
                            .($tags === [] ? '.' : '. Теги: '.implode(', ', $tags));
                    }
                    $lines = array_merge($lines, $parsed);
                }
                $pushed = $this->pushLines($account, $lines);
                $created += $pushed['lines_created'];
                $skipped += $pushed['lines_skipped'];
                if ($importId === null && $pushed['import_id'] !== null) {
                    $importId = $pushed['import_id'];
                }
                $this->log('sign-sync account lines='.count($lines));
            } catch (Throwable $e) {
                $hardErrors[] = $this->redact($e->getMessage());
                $this->log('sign-sync failed: '.$this->redact($e->getMessage()));
            }
        }

        $detail = implode(' ', array_values(array_unique(array_filter(
            array_merge($hardErrors, $notes),
            fn (string $item): bool => $item !== '',
        ))));
        $ok = $hardErrors === [] || $created > 0 || $notes !== [];
        if (! $this->leasedCompleted) {
            $this->releaseLease($ok ? null : $detail);
        }

        return $this->publicResult($ok, $detail !== '' ? $detail : null, $created, $skipped, count($accounts), $importId);
    }

    /**
     * @return array<string, mixed>
     */
    private function crmContext(): array
    {
        try {
            return $this->request('POST', '/api/integrations/vtb/gateway/credentials', []);
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
            $missing = preg_match('/CRM HTTP 404\b/', $message) === 1;
            $transport = str_contains($message, 'CRM request failed:');
            if (! $missing && ! $transport) {
                throw $e;
            }
            $this->log($missing ? 'credentials endpoint missing, using poll' : 'credentials transport failed, using poll');
        }

        $poll = $this->request('POST', '/api/integrations/vtb/gateway/poll', []);
        if (is_array($poll['job'] ?? null)) {
            $this->leasedJob = $poll['job'];
            $this->log('sign-sync picked pending job '.(string) ($this->leasedJob['id'] ?? ''));
        }

        return $poll;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function importSignedStatement(
        string $soapUrl,
        string $cookie,
        array $credentials,
        string $account,
        string $branch,
        string $dateFrom,
        string $dateTo,
    ): string {
        $package = $this->statementPackage($credentials, $account, $branch, $dateFrom, $dateTo);
        $last = 'Банк не принял подписанный запрос выписки.';
        foreach ([3, 2] as $index => $version) {
            $xml = $this->soapCall(
                $soapUrl,
                $cookie,
                $this->importEnvelope($credentials, $package['doc_data'], $package['sign_data'], $version),
            );
            $record = $this->xmlTag($xml, 'RecordID');
            $error = $this->bankError($xml) ?? '';
            if ($record !== '') {
                $this->log('import accepted version='.$version);

                return $record;
            }
            $fault = $this->xmlTag($xml, 'faultstring');
            if ($fault === '') {
                $fault = $this->xmlTag($xml, 'faultcode');
            }
            $tags = implode(', ', $this->tagNames($xml));
            $preview = trim(preg_replace('/\s+/', ' ', $xml) ?? $xml);
            $preview = $this->redact(mb_substr($preview, 0, 180));
            $this->log('import empty version='.$version.' bytes='.strlen($xml).' tags='.$tags.($fault !== '' ? ' fault='.$this->redact($fault) : '').' body='.$preview);
            $last = $error !== '' ? $error : 'ImportSignedDocument не вернул номер документа.';
            if ($fault !== '') {
                $last .= ' '.$fault;
            } elseif ($tags !== '') {
                $last .= ' Теги ответа: '.$tags;
            } else {
                $last .= ' Пустой ответ банка.';
            }
            $retry = $index === 0 && preg_match('/version|схем|DocVersion|формат/ui', $last);
            if (! $retry) {
                throw new RuntimeException($last);
            }
            $this->log('import retry DocVersion');
        }

        throw new RuntimeException($last);
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{doc_data: string, sign_data: string}
     */
    private function statementPackage(array $credentials, string $account, string $branch, string $dateFrom, string $dateTo): array
    {
        $custId = (string) ($credentials['cust_id'] ?? '');
        $docDate = date('d.m.Y');
        $number = (string) random_int(100000, 999999);
        $from = $this->dmy($dateFrom);
        $to = $this->dmy($dateTo);
        $fields = [
            ['DOCUMENTDATE', 'DATE', $docDate],
            ['DOCUMENTNUMBER', 'STRING', $number],
            ['CUSTID', 'INTEGER', $custId],
            ['SENDEROFFICIALS', 'STRING', ''],
            ['STATEMENTTYPE', 'INTEGER', '0'],
            ['ACCOUNT', 'STRING', $account],
            ['DATEFROM', 'DATE', $from],
            ['DATETO', 'DATE', $to],
            ['KBOPID', 'INTEGER', $branch],
        ];
        $body = $this->signedBody($fields);
        $signature = $this->signWindows1251($body);
        $signData = '<?xml version="1.0" encoding="windows-1251"?><SignInfo><SignDCMFields>'
            .'DOCUMENTDATE|DOCUMENTNUMBER|CUSTID|SENDEROFFICIALS|STATEMENTTYPE|ACCOUNT|DATEFROM|DATETO|KBOPID'
            .'</SignDCMFields><Sign SignNum="1" CryptLibID="8" UID="">'.$signature.'</Sign></SignInfo>';
        $docData = '<?xml version="1.0" encoding="windows-1251"?><BSDocument>'
            .'<DOCUMENTDATE>'.$docDate.'</DOCUMENTDATE>'
            .'<DOCUMENTNUMBER>'.$number.'</DOCUMENTNUMBER>'
            .'<CUSTID>'.htmlspecialchars($custId, ENT_XML1).'</CUSTID>'
            .'<SENDEROFFICIALS></SENDEROFFICIALS>'
            .'<STATEMENTTYPE>0</STATEMENTTYPE>'
            .'<ACCOUNT>'.htmlspecialchars($account, ENT_XML1).'</ACCOUNT>'
            .'<DATEFROM>'.$from.'</DATEFROM>'
            .'<DATETO>'.$to.'</DATETO>'
            .'<KBOPID>'.htmlspecialchars($branch, ENT_XML1).'</KBOPID>'
            .'<FGETPRINTFORM>0</FGETPRINTFORM>'
            .'</BSDocument>';

        return ['doc_data' => $docData, 'sign_data' => $signData];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $fields
     */
    private function signedBody(array $fields): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"windows-1251\"?>\r\n<Body>\r\n";
        foreach ($fields as [$name, $type, $value]) {
            $name = strtoupper($name);
            $type = strtoupper($type);
            if ($value === '') {
                if ($type === 'STRING') {
                    $xml .= " <Field FieldName=\"{$name}\" DataType=\"STRING\"><![CDATA[]]></Field>\r\n";
                } else {
                    $xml .= " <Field FieldName=\"{$name}\" DataType=\"{$type}\" NULL=\"true\"/>\r\n";
                }
                continue;
            }
            if ($type === 'STRING') {
                $xml .= " <Field FieldName=\"{$name}\" DataType=\"STRING\"><![CDATA[{$value}]]></Field>\r\n";
            } else {
                $xml .= " <Field FieldName=\"{$name}\" DataType=\"{$type}\">{$value}</Field>\r\n";
            }
        }
        $xml .= '</Body>';

        return $xml;
    }

    private function signWindows1251(string $utf8): string
    {
        $bytes = iconv('UTF-8', 'Windows-1251//TRANSLIT', $utf8);
        if ($bytes === false) {
            throw new RuntimeException('Не удалось перекодировать блок подписи в windows-1251.');
        }

        $thumb = (string) ($this->config['cert_thumbprint'] ?? '');
        if ($thumb === '') {
            throw new RuntimeException('В config.json не задан cert_thumbprint.');
        }

        $in = tempnam(sys_get_temp_dir(), 'vtbs');
        if ($in === false) {
            throw new RuntimeException('tempnam failed');
        }
        $out = $in.'.p7s';
        file_put_contents($in, $bytes);
        [$code, $stdout, $stderr] = $this->runProcess([
            $this->csptestPath(),
            '-sfsign', '-sign',
            '-in', $in,
            '-out', $out,
            '-my', $thumb,
            '-detached', '-add', '-base64',
            '-alg', 'GOST12_256',
            '-silent',
        ]);
        $sig = is_file($out) ? (string) file_get_contents($out) : '';
        @unlink($in);
        @unlink($out);
        if ($code !== 0 || trim($sig) === '') {
            $detail = trim($stderr.' '.$stdout);
            throw new RuntimeException('CryptoPro csptest: '.($detail !== '' ? $detail : 'код '.$code));
        }

        $sig = preg_replace('/\s+/', '', $sig) ?? $sig;

        return str_replace(['-----BEGINPKCS7-----', '-----ENDPKCS7-----'], '', $sig);
    }

    private function csptestPath(): string
    {
        $path = (string) ($this->config['csptest'] ?? '');
        if ($path !== '' && is_file($path)) {
            return $path;
        }
        $default = 'C:\\Program Files\\Crypto Pro\\CSP\\csptest.exe';
        if (is_file($default)) {
            return $default;
        }

        throw new RuntimeException('Не найден csptest.exe КриптоПро CSP.');
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function importEnvelope(array $credentials, string $docData, string $signData, int $version): string
    {
        $custId = htmlspecialchars((string) ($credentials['cust_id'] ?? ''), ENT_XML1);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:SOAP-ENC="http://schemas.xmlsoap.org/soap/encoding/">
<SOAP-ENV:Body SOAP-ENV:encodingStyle="http://schemas.xmlsoap.org/soap/encoding/">
<NS4:ImportSignedDocument xmlns:NS4="urn:WSImportSignedDocumentIntf-WSImportSignedDocument">
<CustID xsi:type="xsd:integer">{$custId}</CustID>
<DocScheme xsi:type="xsd:string">StatementQuery</DocScheme>
<DocVersion xsi:type="xsd:integer">{$version}</DocVersion>
<DocData xsi:type="xsd:string"><![CDATA[{$docData}]]></DocData>
<SignData xsi:type="xsd:string"><![CDATA[{$signData}]]></SignData>
<RemoteUser xsi:type="xsd:string"></RemoteUser>
<RecordID xsi:type="xsd:string"></RecordID>
<BSErrorCode xsi:type="xsd:string"></BSErrorCode>
<BSError xsi:type="xsd:string"></BSError>
</NS4:ImportSignedDocument>
</SOAP-ENV:Body>
</SOAP-ENV:Envelope>
XML;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function waitStatementStatus(string $soapUrl, string $cookie, array $credentials, string $recordId): void
    {
        $last = '';
        for ($i = 0; $i < 7; $i++) {
            $xml = $this->soapCall($soapUrl, $cookie, $this->docStatusBody($credentials, $recordId));
            $error = $this->bankError($xml);
            if ($error !== null) {
                throw new RuntimeException($error);
            }
            $last = $this->xmlTag($xml, 'DocStatus');
            $this->log('doc status='.($last !== '' ? $last : 'empty'));
            if (in_array($last, ['17043', '18013'], true)) {
                return;
            }
            if (in_array($last, ['13023', '15013', '15033', '17023', '17063', '17083', '16023', '16063'], true)) {
                $info = mb_substr($this->xmlTag($xml, 'DocInfo'), 0, 240);
                throw new RuntimeException('Банк отклонил выписку, статус '.$last.($info !== '' ? ': '.$info : ''));
            }
            if ($i < 6) {
                sleep(3);
            }
        }

        if (in_array($last, ['15003', '17013', '16013', '16043'], true)) {
            throw new RuntimeException('Подпись принята банком (статус '.$last.'), но выписка ещё формируется. Нажмите «Синхронизировать» ещё раз через минуту.');
        }

        throw new RuntimeException('Банк ещё не готов отдать выписку (статус '.($last !== '' ? $last : 'пустой').'). Нажмите «Синхронизировать» ещё раз.');
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function docStatusBody(array $credentials, string $recordId): string
    {
        $custId = htmlspecialchars((string) ($credentials['cust_id'] ?? ''), ENT_XML1);
        $record = htmlspecialchars($recordId, ENT_XML1);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:SOAP-ENC="http://schemas.xmlsoap.org/soap/encoding/" SOAP-ENV:encodingStyle="http://schemas.xmlsoap.org/soap/encoding/">
<SOAP-ENV:Body>
<NS1:GetDocStatus xmlns:NS1="urn:WSGetDocStatusIntf-WSGetDocStatus">
<CustID xsi:type="xsd:int">{$custId}</CustID>
<DocScheme xsi:type="xsd:string">StatementQuery</DocScheme>
<RecordID xsi:type="xsd:string">{$record}</RecordID>
<RemoteUser xsi:type="xsd:string"></RemoteUser>
</NS1:GetDocStatus>
</SOAP-ENV:Body>
</SOAP-ENV:Envelope>
XML;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function fetchStatementDoc(
        string $soapUrl,
        string $cookie,
        array $credentials,
        string $account,
        string $bic,
        string $day,
    ): string {
        $xml = $this->soapCall($soapUrl, $cookie, $this->statementBody($credentials, $account, $bic, $day));
        $error = $this->bankError($xml);
        if ($error !== null) {
            throw new RuntimeException($error);
        }

        return $this->xmlTag($xml, 'StatementDoc');
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function statementBody(array $credentials, string $account, string $bic, string $day): string
    {
        $custId = htmlspecialchars((string) ($credentials['cust_id'] ?? ''), ENT_XML1);
        $accountXml = htmlspecialchars($account, ENT_XML1);
        $bicXml = htmlspecialchars($bic, ENT_XML1);
        $dayXml = htmlspecialchars($day, ENT_XML1);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENC="http://schemas.xmlsoap.org/soap/encoding/" xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
<SOAP-ENV:Body SOAP-ENC:encodingStyle="http://schemas.xmlsoap.org/soap/envelope/">
<NS1:GetStatement xmlns:NS1="urn:WSGetStatementIntf-WSGetStatement">
<CustID xsi:type="xsd:int">{$custId}</CustID>
<Account xsi:type="xsd:string"><![CDATA[{$accountXml}]]></Account>
<BIC xsi:type="xsd:string"><![CDATA[{$bicXml}]]></BIC>
<StatementDate xsi:type="xsd:string"><![CDATA[{$dayXml}]]></StatementDate>
<StatementType xsi:type="xsd:string"><![CDATA[0]]></StatementType>
<StatementDoc xsi:type="xsd:string"><![CDATA[]]></StatementDoc>
<SignData xsi:type="xsd:string"><![CDATA[]]></SignData>
<BSError xsi:type="xsd:string"><![CDATA[]]></BSError>
<BSErrorCode xsi:type="xsd:string"><![CDATA[]]></BSErrorCode>
<RemoteUser xsi:type="xsd:string"><![CDATA[]]></RemoteUser>
</NS1:GetStatement>
</SOAP-ENV:Body>
</SOAP-ENV:Envelope>
XML;
    }

    /**
     * @return list<array{account: string, date: string, direction: string, amount: float, purpose: string, bank_tx_id: string}>
     */
    private function parseStatementLines(string $xml, string $account, string $fallbackDate): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $xml = html_entity_decode($xml, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $lines = [];
        $parents = [
            'in' => ['CREDITDOCUMENTS', 'CREDITDOCS', 'INDOCS'],
            'out' => ['DEBETDOCUMENTS', 'DEBITDOCUMENTS', 'DEBETDOCS', 'DEBITDOCS', 'OUTDOCS'],
        ];
        foreach ($parents as $direction => $names) {
            foreach ($names as $parent) {
                foreach ($this->containerRows($xml, $parent) as $fragment) {
                    $line = $this->lineFromFragment($fragment, $direction, $account, $fallbackDate);
                    if ($line !== null) {
                        $lines[] = $line;
                    }
                }
            }
        }

        if ($lines !== []) {
            return $lines;
        }

        foreach ($this->operationFragments($xml) as $fragment) {
            $direction = $this->guessDirection($fragment);
            if ($direction === null) {
                continue;
            }
            $line = $this->lineFromFragment($fragment, $direction, $account, $fallbackDate);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * A statement header with empty credit/debit sections is a valid empty day.
     * The note is only for a section that contains row elements we could not map.
     */
    private function hasUnparsedOperationRows(string $xml): bool
    {
        $xml = html_entity_decode($xml, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $parents = [
            'CREDITDOCUMENTS', 'CREDITDOCS', 'INDOCS',
            'DEBETDOCUMENTS', 'DEBITDOCUMENTS', 'DEBETDOCS', 'DEBITDOCS', 'OUTDOCS',
        ];
        foreach ($parents as $parent) {
            foreach ($this->containerRows($xml, $parent) as $fragment) {
                if (trim(strip_tags($fragment)) !== '') {
                    return true;
                }
            }
        }

        return $this->operationFragments($xml) !== [];
    }

    /**
     * Repeating child rows inside a statement section. One wrapper level is unwrapped.
     *
     * @return list<string>
     */
    private function containerRows(string $xml, string $parent): array
    {
        if (! preg_match('/<'.preg_quote($parent, '/').'\b[^>]*>(.*)<\/'.preg_quote($parent, '/').'>/su', $xml, $m)) {
            return [];
        }

        $rows = $this->repeatingElements($m[1]);
        if (count($rows) === 1) {
            $deeper = $this->repeatingElements($rows[0]);
            if (count($deeper) > 1) {
                return $deeper;
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function repeatingElements(string $innerXml): array
    {
        $dom = new DOMDocument();
        $loaded = $dom->loadXML('<?xml version="1.0" encoding="UTF-8"?><root>'.$innerXml.'</root>', LIBXML_NONET);
        if ($loaded === false) {
            return [];
        }

        $counts = [];
        $saved = [];
        foreach ($dom->documentElement->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $counts[$node->nodeName] = ($counts[$node->nodeName] ?? 0) + 1;
            $saved[$node->nodeName][] = $dom->saveXML($node) ?: '';
        }
        if ($counts === []) {
            return [];
        }

        arsort($counts);
        $name = (string) array_key_first($counts);
        if (($counts[$name] ?? 0) < 1) {
            return [];
        }

        return array_values(array_filter($saved[$name] ?? []));
    }

    /**
     * @return list<string>
     */
    private function operationFragments(string $xml): array
    {
        if (! preg_match_all('/<(?:DOCUMENT|DOC|OPERATION|TRANSINFO)\b[^>]*>(.*?)<\/(?:DOCUMENT|DOC|OPERATION|TRANSINFO)>/su', $xml, $found)) {
            return [];
        }

        return $found[1];
    }

    private function guessDirection(string $fragment): ?string
    {
        $dc = strtoupper($this->xmlTag($fragment, 'DC').$this->xmlTag($fragment, 'DIRECTION').$this->xmlTag($fragment, 'TRANSTYPE'));
        if (in_array($dc, ['1', 'C', 'CR', 'CREDIT', 'IN', 'К'], true)) {
            return 'in';
        }
        if (in_array($dc, ['2', 'D', 'DR', 'DEBIT', 'DEBET', 'OUT', 'Д'], true)) {
            return 'out';
        }
        $credit = $this->amountFrom($fragment, ['AMOUNTCREDIT', 'CREDITAMOUNT', 'SUMPR']);
        $debit = $this->amountFrom($fragment, ['AMOUNTDEBIT', 'DEBITAMOUNT', 'DEBETAMOUNT', 'SUMRASH']);
        if ($credit > 0 && $debit <= 0) {
            return 'in';
        }
        if ($debit > 0 && $credit <= 0) {
            return 'out';
        }

        return null;
    }

    /**
     * @return array{account: string, date: string, direction: string, amount: float, purpose: string, bank_tx_id: string}|null
     */
    private function lineFromFragment(string $fragment, string $direction, string $account, string $fallbackDate): ?array
    {
        $amount = $this->amountFrom($fragment, ['AMOUNT', 'SUM', 'DOCSUM', 'AMOUNTCREDIT', 'AMOUNTDEBIT', 'CREDITAMOUNT', 'DEBITAMOUNT']);
        if ($amount <= 0) {
            $amount = $direction === 'in'
                ? $this->amountFrom($fragment, ['AMOUNTCREDIT', 'CREDITAMOUNT'])
                : $this->amountFrom($fragment, ['AMOUNTDEBIT', 'DEBITAMOUNT', 'DEBETAMOUNT']);
        }
        $date = $this->toIsoDate($this->xmlTag($fragment, 'DOCUMENTDATE')
            ?: $this->xmlTag($fragment, 'ACCEPTDOCDATE')
            ?: $this->xmlTag($fragment, 'DOCDATE')
            ?: $this->xmlTag($fragment, 'OPERDATE')
            ?: $this->xmlTag($fragment, 'VALUEDATE')
            ?: $this->xmlTag($fragment, 'DATE')
            ?: $fallbackDate);
        if ($amount <= 0 || $date === '') {
            return null;
        }

        $purpose = $this->xmlTag($fragment, 'GROUND')
            ?: $this->xmlTag($fragment, 'PURPOSE')
            ?: $this->xmlTag($fragment, 'PAYMENTDETAILS')
            ?: $this->xmlTag($fragment, 'NAZN');
        $tx = $this->xmlTag($fragment, 'DOCREF')
            ?: $this->xmlTag($fragment, 'REF')
            ?: $this->xmlTag($fragment, 'DOCUMENTNUMBER');

        return [
            'account' => $account,
            'date' => $date,
            'direction' => $direction,
            'amount' => $amount,
            'purpose' => $purpose,
            'bank_tx_id' => $tx !== '' ? $account.'|'.$date.'|'.$direction.'|'.$tx : '',
        ];
    }

    /**
     * @param  list<string>  $tags
     */
    private function amountFrom(string $xml, array $tags): float
    {
        foreach ($tags as $tag) {
            $raw = str_replace([' ', "\xc2\xa0"], '', str_replace(',', '.', $this->xmlTag($xml, $tag)));
            if ($raw !== '' && is_numeric($raw)) {
                return round(abs((float) $raw), 2);
            }
        }

        return 0.0;
    }

    /**
     * @return list<string>
     */
    private function tagNames(string $xml): array
    {
        if (! preg_match_all('/<\/([A-Za-z][A-Za-z0-9_:-]{0,40})>/', $xml, $m)) {
            return [];
        }

        $names = array_values(array_unique($m[1]));
        sort($names);

        return array_slice($names, 0, 25);
    }

    /**
     * @return array{lines_created: int, lines_skipped: int, import_id: int|null}
     */
    private function pushLines(string $account, array $lines): array
    {
        if ($lines === []) {
            return ['lines_created' => 0, 'lines_skipped' => 0, 'import_id' => null];
        }

        if ($this->leasedJob !== null && ! $this->leasedCompleted && (string) ($this->leasedJob['type'] ?? '') === 'fetch_statement') {
            $response = $this->request('POST', '/api/integrations/vtb/gateway/complete', [
                'job_id' => $this->leasedJob['id'],
                'lease_token' => $this->leasedJob['lease_token'],
                'status' => 'done',
                'result' => [
                    'account' => $account,
                    'lines' => $lines,
                    'sync_run_id' => data_get($this->leasedJob, 'payload.sync_run_id'),
                ],
            ]);
            $this->leasedCompleted = true;

            return $this->ingestCounts($response);
        }

        $response = $this->request('POST', '/api/integrations/vtb/gateway/ingest', [
            'account' => $account,
            'lines' => $lines,
        ]);

        return $this->ingestCounts($response);
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{lines_created: int, lines_skipped: int, import_id: int|null}
     */
    private function ingestCounts(array $response): array
    {
        $ingest = is_array($response['ingest'] ?? null) ? $response['ingest'] : [];

        return [
            'lines_created' => (int) ($ingest['lines_created'] ?? 0),
            'lines_skipped' => (int) ($ingest['lines_skipped'] ?? 0),
            'import_id' => is_numeric($ingest['import_id'] ?? null) ? (int) $ingest['import_id'] : null,
        ];
    }

    private function releaseLease(?string $error): void
    {
        if ($this->leasedJob === null || $this->leasedCompleted) {
            return;
        }

        try {
            $failed = $error !== null && $error !== '';
            $this->request('POST', '/api/integrations/vtb/gateway/complete', [
                'job_id' => $this->leasedJob['id'],
                'lease_token' => $this->leasedJob['lease_token'],
                'status' => $failed ? 'failed' : 'done',
                'error' => $failed ? $this->redact($error) : null,
                'result' => [
                    'lines' => [],
                    'sync_run_id' => data_get($this->leasedJob, 'payload.sync_run_id'),
                ],
            ]);
            $this->leasedCompleted = true;
        } catch (Throwable $e) {
            $this->log('lease release failed: '.$this->redact($e->getMessage()));
        }
    }

    /**
     * @return array{ok: bool, error: ?string, message: ?string, lines_created: int, lines_skipped: int, accounts: int, reconcile_path: string}
     */
    private function publicResult(bool $ok, ?string $message, int $created, int $skipped, int $accounts, ?int $importId = null): array
    {
        $message = $message !== null && $message !== '' ? $this->redact($message) : null;

        return [
            'ok' => $ok,
            'error' => $ok ? null : $message,
            'message' => $ok ? $message : null,
            'lines_created' => $created,
            'lines_skipped' => $skipped,
            'accounts' => $accounts,
            'reconcile_path' => $importId !== null
                ? '/finance/management-accounting/imports/'.$importId.'?filter=pending'
                : '/finance?section=cashflow&cashflow_tab=reconcile',
        ];
    }

    private function isoDate(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new RuntimeException('Дата должна быть в формате ГГГГ-ММ-ДД.');
        }

        return $value;
    }

    private function dmy(string $iso): string
    {
        $dt = date_create($iso);
        if ($dt === false) {
            throw new RuntimeException('Некорректная дата выписки.');
        }

        return $dt->format('d.m.Y');
    }

    private function toIsoDate(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m) === 1) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }

        return '';
    }

    private function bankError(string $xml): ?string
    {
        $code = trim($this->xmlTag($xml, 'BSErrorCode'));
        $text = trim($this->xmlTag($xml, 'BSError'));
        $noCode = $code === '' || $code === '0' || $code === '00';
        if ($noCode && $text === '') {
            return null;
        }

        return trim(($noCode ? '' : $code.' ').$text);
    }

    private function xmlTag(string $xml, string $tag): string
    {
        $q = preg_quote($tag, '/');
        if (! preg_match('/<(?:[\w.-]+:)?'.$q.'\b[^>]*>(.*?)<\/(?:[\w.-]+:)?'.$q.'>/su', $xml, $m)) {
            return '';
        }
        $value = trim($m[1]);
        if (preg_match('/^<!\[CDATA\[(.*)\]\]>$/su', $value, $cd) === 1) {
            $value = trim($cd[1]);
        }

        return trim(html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    private function toUtf8(string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        if (preg_match('/encoding\s*=\s*["\']windows-1251["\']/i', substr($raw, 0, 180)) === 1
            || ! mb_check_encoding($raw, 'UTF-8')) {
            $converted = iconv('Windows-1251', 'UTF-8//IGNORE', $raw);

            return $converted === false ? $raw : $converted;
        }

        return $raw;
    }

    /**
     * @param  list<string>  $cmd
     * @return array{0: int, 1: string, 2: string}
     */
    private function runProcess(array $cmd): array
    {
        $proc = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($proc)) {
            throw new RuntimeException('Не удалось запустить '.basename($cmd[0]));
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($proc), $stdout, $stderr];
    }

    private function redact(string $message): string
    {
        $message = preg_replace('/Bearer\s+\S+/i', 'Bearer [hidden]', $message) ?? $message;
        $message = preg_replace('/Basic\s+\S+/i', 'Basic [hidden]', $message) ?? $message;
        $message = preg_replace('/(password|frontcookie|gateway_token)\s*[:=]\s*\S+/i', '$1 [hidden]', $message) ?? $message;

        return mb_substr($message, 0, 500);
    }

    private function log(string $message): void
    {
        $line = '['.date('c').'] '.$message.PHP_EOL;
        $file = (string) ($this->config['log_file'] ?? '');
        if ($file !== '') {
            $path = str_contains($file, DIRECTORY_SEPARATOR) || str_contains($file, '/')
                ? $file
                : (__DIR__.DIRECTORY_SEPARATOR.$file);
            file_put_contents($path, $line, FILE_APPEND);
        }
        echo $line;
    }
}

/**
 * @param  mixed  $target
 * @param  mixed  $default
 */
function data_get(mixed $target, string $path, mixed $default = null): mixed
{
    $segments = explode('.', $path);
    $value = $target;
    foreach ($segments as $segment) {
        if (is_array($value) && array_key_exists($segment, $value)) {
            $value = $value[$segment];
            continue;
        }

        return $default;
    }

    return $value;
}
