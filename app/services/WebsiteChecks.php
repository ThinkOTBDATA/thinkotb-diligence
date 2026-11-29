<?php
declare(strict_types=1);

/**
 * Live technical checks on a domain. No API keys needed.
 * Each check returns: key, category, label, status (pass|warn|fail|info|error), score (0-100|null), summary, detail.
 */
final class WebsiteChecks
{
    public static function run(string $domain, ?callable $onStep = null): array
    {
        $out = [];
        $labels = [
            'dns' => "Resolving $domain",
            'domainAge' => 'Querying domain registry (RDAP)',
            'tls' => 'Inspecting TLS certificate',
            'headers' => 'Probing HTTP security headers',
            'emailAuth' => 'Checking SPF and DMARC records',
        ];
        foreach ($labels as $fn => $label) {
            if ($onStep) {
                $onStep($label);
            }
            try {
                $out[] = self::$fn($domain);
            } catch (Throwable $e) {
                $out[] = self::result($fn, 'cyber', ucfirst($fn), 'error', null, 'Check could not run: ' . $e->getMessage());
            }
        }
        return $out;
    }

    private static function result(string $key, string $cat, string $label, string $status, ?int $score, string $summary, array $detail = []): array
    {
        return compact('key', 'label', 'status', 'score', 'summary', 'detail') + ['category' => $cat];
    }

    private static function dns(string $domain): array
    {
        $a = @dns_get_record($domain, DNS_A) ?: [];
        $aaaa = @dns_get_record($domain, DNS_AAAA) ?: [];
        $ips = array_merge(array_column($a, 'ip'), array_column($aaaa, 'ipv6'));
        if (!$ips) {
            return self::result('dns', 'identity', 'Domain resolves', 'fail', 10, "$domain does not resolve to any server.");
        }
        return self::result('dns', 'identity', 'Domain resolves', 'pass', 100, 'Resolves to ' . implode(', ', array_slice($ips, 0, 3)) . '.', ['ips' => $ips]);
    }

    private static function domainAge(string $domain): array
    {
        $body = Http::get('https://rdap.org/domain/' . rawurlencode($domain), [], 15);
        $data = json_decode($body['body'] ?? '', true);
        if (!is_array($data)) {
            return self::result('domain_age', 'identity', 'Domain age (RDAP)', 'info', null,
                'Registry data not available for this domain extension.');
        }
        $reg = $exp = null;
        foreach ($data['events'] ?? [] as $ev) {
            if (($ev['eventAction'] ?? '') === 'registration') {
                $reg = $ev['eventDate'] ?? null;
            }
            if (($ev['eventAction'] ?? '') === 'expiration') {
                $exp = $ev['eventDate'] ?? null;
            }
        }
        $registrar = null;
        foreach ($data['entities'] ?? [] as $ent) {
            if (in_array('registrar', $ent['roles'] ?? [], true)) {
                $registrar = $ent['vcardArray'][1][1][3] ?? ($ent['handle'] ?? null);
                foreach ($ent['vcardArray'][1] ?? [] as $vc) {
                    if (($vc[0] ?? '') === 'fn') {
                        $registrar = $vc[3];
                    }
                }
            }
        }
        $detail = ['registered' => $reg, 'expires' => $exp, 'registrar' => $registrar, 'status' => $data['status'] ?? []];
        if (!$reg) {
            return self::result('domain_age', 'identity', 'Domain age (RDAP)', 'info', null, 'Registration date not published.', $detail);
        }
        $days = (int) floor((time() - strtotime($reg)) / 86400);
        $years = round($days / 365, 1);
        [$status, $score] = match (true) {
            $days < 30 => ['fail', 10],
            $days < 180 => ['warn', 40],
            $days < 365 => ['warn', 60],
            $days < 1095 => ['pass', 80],
            default => ['pass', 95],
        };
        $age = $days < 365 ? "$days days" : "$years years";
        return self::result('domain_age', 'identity', 'Domain age (RDAP)', $status, $score,
            "Registered " . date('j M Y', strtotime($reg)) . " ($age ago)" . ($registrar ? " via $registrar" : '') . '.',
            $detail + ['age_days' => $days]);
    }

    private static function tls(string $domain): array
    {
        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true, 'verify_peer' => true, 'verify_peer_name' => true,
            'SNI_enabled' => true, 'peer_name' => $domain,
        ]]);
        $errno = 0;
        $errstr = '';
        $s = @stream_socket_client("ssl://$domain:443", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) {
            return self::result('tls', 'cyber', 'SSL/TLS certificate', 'fail', 0,
                'No valid HTTPS certificate' . ($errstr ? " ($errstr)" : '') . '.');
        }
        $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null;
        fclose($s);
        $info = $cert ? openssl_x509_parse($cert) : null;
        if (!$info) {
            return self::result('tls', 'cyber', 'SSL/TLS certificate', 'warn', 50, 'Certificate present but unreadable.');
        }
        $daysLeft = (int) floor(($info['validTo_time_t'] - time()) / 86400);
        $issuer = $info['issuer']['O'] ?? ($info['issuer']['CN'] ?? 'unknown issuer');
        $detail = ['issuer' => $issuer, 'valid_to' => date('Y-m-d', $info['validTo_time_t']), 'subject' => $info['subject']['CN'] ?? null];
        if ($daysLeft < 0) {
            return self::result('tls', 'cyber', 'SSL/TLS certificate', 'fail', 0, 'Certificate expired.', $detail);
        }
        if ($daysLeft < 14) {
            return self::result('tls', 'cyber', 'SSL/TLS certificate', 'warn', 60, "Valid, but expires in $daysLeft days ($issuer).", $detail);
        }
        return self::result('tls', 'cyber', 'SSL/TLS certificate', 'pass', 100, "Valid certificate from $issuer, $daysLeft days left.", $detail);
    }

    private static function headers(string $domain): array
    {
        $r = Http::get("https://$domain/", [], 15, true);
        if (!$r['ok'] && !$r['status']) {
            $r = Http::get("https://www.$domain/", [], 15, true);
        }
        if (!$r['status']) {
            return self::result('headers', 'cyber', 'Website security headers', 'fail', 10, 'Website did not respond over HTTPS.');
        }
        $h = array_change_key_case($r['headers']);
        $want = [
            'strict-transport-security' => 'HSTS',
            'content-security-policy' => 'Content-Security-Policy',
            'x-content-type-options' => 'X-Content-Type-Options',
            'x-frame-options' => 'X-Frame-Options',
            'referrer-policy' => 'Referrer-Policy',
        ];
        $present = $missing = [];
        foreach ($want as $k => $label) {
            if (isset($h[$k]) || ($k === 'x-frame-options' && str_contains($h['content-security-policy'] ?? '', 'frame-ancestors'))) {
                $present[] = $label;
            } else {
                $missing[] = $label;
            }
        }
        $score = (int) round(30 + 70 * count($present) / count($want));
        $status = $score >= 75 ? 'pass' : ($score >= 50 ? 'warn' : 'fail');
        $server = $h['server'] ?? null;
        return self::result('headers', 'cyber', 'Website security headers', $status, $score,
            'HTTP ' . $r['status'] . '. ' . count($present) . ' of ' . count($want) . ' recommended headers present'
            . ($missing ? ' (missing: ' . implode(', ', $missing) . ')' : '') . '.',
            ['http_status' => $r['status'], 'present' => $present, 'missing' => $missing, 'server' => $server, 'final_url' => $r['url']]);
    }

    private static function emailAuth(string $domain): array
    {
        $mx = @dns_get_record($domain, DNS_MX) ?: [];
        $txt = @dns_get_record($domain, DNS_TXT) ?: [];
        $dmarcTxt = @dns_get_record('_dmarc.' . $domain, DNS_TXT) ?: [];
        $spf = null;
        foreach ($txt as $t) {
            if (str_starts_with(strtolower($t['txt'] ?? ''), 'v=spf1')) {
                $spf = $t['txt'];
            }
        }
        $dmarc = null;
        foreach ($dmarcTxt as $t) {
            if (str_starts_with(strtolower($t['txt'] ?? ''), 'v=dmarc1')) {
                $dmarc = $t['txt'];
            }
        }
        $policy = null;
        if ($dmarc && preg_match('/\bp=(none|quarantine|reject)/i', $dmarc, $m)) {
            $policy = strtolower($m[1]);
        }
        $score = 20 + ($mx ? 10 : 0) + ($spf ? 30 : 0) + ($dmarc ? 20 : 0) + (in_array($policy, ['quarantine', 'reject'], true) ? 20 : 0);
        $score = min(100, $score);
        $status = $score >= 80 ? 'pass' : ($score >= 50 ? 'warn' : 'fail');
        $parts = [];
        $parts[] = $mx ? 'mail servers configured' : 'no mail servers';
        $parts[] = $spf ? 'SPF present' : 'no SPF record';
        $parts[] = $dmarc ? "DMARC policy \"" . ($policy ?? 'unset') . "\"" : 'no DMARC record';
        return self::result('email_auth', 'cyber', 'Email spoofing protection', $status, $score,
            ucfirst(implode(', ', $parts)) . '.',
            ['mx' => array_column($mx, 'target'), 'spf' => $spf, 'dmarc' => $dmarc]);
    }
}

final class Http
{
    /** @return array{ok:bool,status:int,headers:array,body:string,url:string} */
    public static function get(string $url, array $headers = [], int $timeout = 15, bool $headOnlyBody = false): array
    {
        return self::request('GET', $url, null, $headers, $timeout, $headOnlyBody);
    }

    public static function postJson(string $url, array $payload, array $headers = [], int $timeout = 20): array
    {
        return self::request('POST', $url, json_encode($payload), array_merge(['Content-Type: application/json'], $headers), $timeout);
    }

    private static function request(string $method, string $url, ?string $body, array $headers, int $timeout, bool $limitBody = false): array
    {
        $respHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'ThinkOTB-Diligence/' . APP_VERSION,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[trim($parts[0])] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $respHeaders = []; // reset on redirect so we keep the final response's headers
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if ($limitBody) {
            curl_setopt($ch, CURLOPT_RANGE, '0-65535');
        }
        $res = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        return [
            'ok' => $res !== false && $status >= 200 && $status < 400,
            'status' => $status,
            'headers' => $respHeaders,
            'body' => is_string($res) ? $res : '',
            'url' => $final,
        ];
    }
}
