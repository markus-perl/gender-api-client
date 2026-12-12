<?php

declare(strict_types=1);

namespace GenderApi\Client\Downloader;

use GenderApi\Client\ApiException;

/**
 * file_get_contents-based HTTP downloader for API v2 (fallback when curl is unavailable)
 */
class FileGetContents extends AbstractDownloader
{
    /**
     * @throws ApiException on 4xx answers with a problem-details body
     * @throws NetworkErrorException
     */
    public function request(string $url, string $method = 'GET', ?array $body = null): string
    {
        $headers = $this->getAuthHeaders();

        $options = [
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'timeout' => 10,
                'ignore_errors' => true, // Get response body even on error
            ]
        ];

        if ($method === 'POST') {
            $options['http']['content'] = $body !== null ? json_encode($body) : '{}';
        }

        if ($this->proxyHost !== null) {
            $options['http']['proxy'] = 'tcp://' . $this->proxyHost . ':' . $this->proxyPort;
            $options['http']['request_fulluri'] = true;
        }

        $context = stream_context_create($options);

        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            $lastError = error_get_last();
            $message = is_array($lastError)
                ? $lastError['message']
                : 'Unknown error';
            throw new NetworkErrorException($message . ' - ' . $url);
        }

        // Check for HTTP errors in response headers
        // The local $http_response_header is deprecated from PHP 8.5 (even naming it warns at compile time);
        // http_get_last_response_headers() exists from 8.4. PHP 8.3 still reads the local variable.
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : get_defined_vars()['http_response_header'];
        $statusLine = $responseHeaders[0] ?? '';
        if (preg_match('/HTTP\/\d\.\d\s+(\d+)/', $statusLine, $matches)) {
            $statusCode = (int) $matches[1];
            if ($statusCode >= 400) {
                $this->throwForHttpError($statusCode, $url, $response);
            }
        }

        return $response;
    }
}