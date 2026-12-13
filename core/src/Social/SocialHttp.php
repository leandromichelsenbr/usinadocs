<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

/**
 * Capture only what adapters need. Never follow a redirect or log provider payloads.
 * Captura apenas o necessário para os publicadores. Nunca segue redirecionamentos nem registra respostas.
 */
final class SocialHttp
{
    public static function request(string $method, string $url, array $headers, ?string $body): array
    {
        $received = [];
        $payload = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
                if (str_contains($line, ':')) {
                    [$name,$value] = explode(':',$line,2);
                    $received[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$payload): int {
                if (strlen($payload) + strlen($chunk) > 1000000) return 0;
                $payload .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($body !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        try {
            $status = curl_exec($curl) !== false ? curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0;
            return ['status'=>$status,'headers'=>$received,'body'=>$payload];
        } finally {
            unset($curl);
        }
    }
}
