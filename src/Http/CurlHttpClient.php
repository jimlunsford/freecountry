<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * HttpClient on PHP's curl extension. HTTPS only, certificates checked, no redirects followed.
 */
final class CurlHttpClient implements HttpClient
{
    public function get(string $url, array $headers, int $timeoutSeconds): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new HttpException('Only https:// addresses are allowed.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new HttpException('Could not start curl.');
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);

        if (!is_string($body)) {
            throw new HttpException('No answer from ' . (string) parse_url($url, PHP_URL_HOST) . ': ' . $error);
        }

        return ['status' => $status, 'body' => $body];
    }
}
