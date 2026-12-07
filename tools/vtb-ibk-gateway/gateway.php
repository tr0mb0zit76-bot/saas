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
                'error' => $e->getMessage(),
            ]);
            $this->log("job {$job['id']} failed: ".$e->getMessage());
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
            'note' => 'Live statement XML import requires signed ImportSignedDocument; channel auth OK. Use mock=true for ingest smoke or extend parser with bank Spec §6.',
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
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:bss="http://bssys.com">
  <soapenv:Header/>
  <soapenv:Body>
    <bss:Authentication>
      <bss:CustID>{$custId}</bss:CustID>
    </bss:Authentication>
  </soapenv:Body>
</soapenv:Envelope>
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

    private function soapCall(string $soapUrl, string $frontcookie, string $body): string
    {
        $response = $this->cryptoproCurl($soapUrl, $body, [
            'Content-Type: text/xml',
            'frontcookie: '.$frontcookie,
            'source: 2fa',
        ], false);

        return $response['body'];
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function getAccountsListBody(array $credentials): string
    {
        $custId = htmlspecialchars((string) ($credentials['cust_id'] ?? ''), ENT_XML1);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:bss="http://bssys.com">
  <soapenv:Header/>
  <soapenv:Body>
    <bss:GetAccountsList>
      <bss:CustID>{$custId}</bss:CustID>
    </bss:GetAccountsList>
  </soapenv:Body>
</soapenv:Envelope>
XML;
    }

    /**
     * @return list<array<string, string>>
     */
    private function parseAccounts(string $xml): array
    {
        $accounts = [];
        if (preg_match_all('/<Acc>([^<]+)<\/Acc>/u', $xml, $matches)) {
            foreach ($matches[1] as $i => $acc) {
                $accounts[] = ['Acc' => $acc];
            }
        }

        return $accounts;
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

        $cmd = array_merge(
            [$curl, '-sS', '-vvv', '--cert', $cert, '-d', '@'.$tmp],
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
        @unlink($tmp);

        if ($code !== 0) {
            throw new RuntimeException('curl exit '.$code.': '.mb_substr($stderr, 0, 500));
        }

        return [
            'headers' => $stderr,
            'body' => $stdout,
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
            CURLOPT_TIMEOUT => 60,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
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
