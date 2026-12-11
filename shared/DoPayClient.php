<?php
namespace R97\Payment;

/** Shared Brazil DoPay transport. Sign and verify the exact JSON bytes. */
class DoPayClient
{
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public static function publicKey(array $config)
    {
        return !empty(trim(isset($config['public_key']) ? $config['public_key'] : ''))
            ? $config['public_key'] : (isset($config['signkey']) ? $config['signkey'] : '');
    }

    public static function privateKey(array $config)
    {
        return !empty(trim(isset($config['private_key']) ? $config['private_key'] : ''))
            ? $config['private_key'] : (isset($config['appsecret']) ? $config['appsecret'] : '');
    }

    private static function pem($key, $private)
    {
        if (!is_string($key) || trim($key) === '') {
            throw new \InvalidArgumentException('DoPay RSA key is missing');
        }
        $key = str_replace(array('\\r\\n', '\\n', "\r\n"), "\n", trim($key));
        if (strpos($key, '-----BEGIN ') === 0) { return $key; }
        $key = preg_replace('/\s+/', '', $key);
        if (base64_decode($key, true) === false) {
            throw new \InvalidArgumentException('Invalid DoPay RSA key');
        }
        $label = $private ? 'PRIVATE KEY' : 'PUBLIC KEY';
        return '-----BEGIN ' . $label . "-----\n" . chunk_split($key, 64, "\n") . '-----END ' . $label . '-----';
    }

    public static function sign($body, $privateKey)
    {
        $key = @openssl_pkey_get_private(self::pem($privateKey, true));
        $details = $key ? openssl_pkey_get_details($key) : false;
        if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] !== 2048) {
            throw new \InvalidArgumentException('DoPay requires a 2048-bit RSA private key');
        }
        $signature = '';
        if (!openssl_sign($body, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('DoPay request signing failed');
        }
        return base64_encode($signature);
    }

    public static function verify($body, $signature, $publicKey)
    {
        if (!is_string($body) || !is_string($signature) || trim($signature) === '') { return false; }
        $decoded = base64_decode(trim($signature), true);
        if ($decoded === false || strlen($decoded) !== 256) { return false; }
        try {
            $key = @openssl_pkey_get_public(self::pem($publicKey, false));
            $details = $key ? openssl_pkey_get_details($key) : false;
            return $details && $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] === 2048
                && @openssl_verify($body, $decoded, $key, OPENSSL_ALGO_SHA256) === 1;
        } catch (\InvalidArgumentException $e) {
            return false;
        }
    }

    public static function endpoint($configured, $path)
    {
        $configured = rtrim(trim((string) $configured), '/');
        if ($configured === '') {
            throw new \InvalidArgumentException('DoPay gateway URL is missing');
        }
        $parts = parse_url($configured);
        if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array(isset($parts['scheme']) ? $parts['scheme'] : '', array('https', 'http'), true)
            || ($parts['scheme'] === 'http' && !in_array($parts['host'], array('localhost', '127.0.0.1', '[::1]'), true))) {
            throw new \InvalidArgumentException('Invalid DoPay gateway (HTTPS required)');
        }
        if (!in_array($path, array('/in/submit', '/in/query', '/out/submit', '/out/query', '/amount/query', '/proof/query'), true)) {
            throw new \InvalidArgumentException('Unknown DoPay endpoint');
        }
        return preg_replace('~/(?:in/(?:submit|query)|out/(?:submit|query)|amount/query|proof/query)$~', '', $configured) . $path;
    }

    /** Money is yuan; database decimals with trailing zeroes are accepted. */
    public static function amount($value)
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException('Invalid DoPay amount');
        }
        if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,2})0*)?$/D', (string) $value, $match)) {
            throw new \InvalidArgumentException('DoPay amount must have at most two nonzero decimals');
        }
        $integer = ltrim($match[1], '0');
        $amount = ($integer === '' ? '0' : $integer) . '.' . str_pad(isset($match[2]) ? $match[2] : '', 2, '0');
        if ($amount === '0.00') { throw new \InvalidArgumentException('DoPay amount must be positive'); }
        return $amount;
    }

    public static function matchesOrder($payload, $mchId, $orderId, $amount)
    {
        if (!is_array($payload) || !isset($payload['mchId'], $payload['mchOrderNo'], $payload['amount'], $payload['orderNo'])
            || !is_int($payload['mchId']) || !is_string($payload['mchOrderNo'])
            || !is_string($payload['orderNo']) || trim($payload['orderNo']) === ''
            || (string) $payload['mchId'] !== (string) $mchId || $payload['mchOrderNo'] !== $orderId) {
            return false;
        }
        try { return self::amount($payload['amount']) === self::amount($amount); }
        catch (\InvalidArgumentException $e) { return false; }
    }

    public static function payoutStatus($status)
    {
        if (!is_string($status)) { return 7; }
        switch ($status) {
            case 'PAID': return 2;
            case 'FAILED': case 'REFUND': return 3;
            case 'CREATED': case 'PAYING': return 1;
            default: return 7;
        }
    }

    /** Throw for transport, format or signature faults: a payout outcome remains uncertain. */
    public function request($url, array $payload)
    {
        self::endpoint($url, '/amount/query'); // validates the configured destination
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) { throw new \InvalidArgumentException('DoPay JSON encoding failed'); }
        $signature = self::sign($body, self::privateKey($this->config));
        $responseSignature = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json;charset=utf-8', 'Signature: ' . $signature),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$responseSignature) {
                if (preg_match('~^HTTP/\S+\s+\d+~i', $header)) { $responseSignature = ''; }
                elseif (stripos($header, 'Signature:') === 0) {
                    $responseSignature = trim(substr($header, strlen('Signature:')));
                }
                return strlen($header);
            },
        ));
        $response = curl_exec($curl);
        $http = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $failed = curl_errno($curl);
        curl_close($curl);
        if ($response === false || $failed || $http < 200 || $http >= 300) {
            throw new \RuntimeException('DoPay transport failed; query the same order before retrying');
        }
        if (!self::verify($response, $responseSignature, self::publicKey($this->config))) {
            throw new \RuntimeException('DoPay response signature verification failed');
        }
        $result = json_decode($response, true);
        if (!is_array($result) || !isset($result['code'], $result['message'])
            || !is_int($result['code']) || !is_string($result['message'])
            || ($result['code'] === 0 && (!isset($result['data']) || !is_array($result['data'])))) {
            throw new \RuntimeException('Invalid DoPay response');
        }
        return $result;
    }
}
