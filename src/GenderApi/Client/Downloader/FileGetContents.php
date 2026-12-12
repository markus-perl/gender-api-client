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

        // fopen + stream_get_meta_data() instead of file_get_contents: the response headers come from the
        // stream on every PHP version, without $http_response_header (deprecated from PHP 8.5).
        error_clear_last();
        $stream = @fopen($url, 'r', false, $context);
        $response = $stream !== false ? stream_get_contents($stream) : false;
        if ($stream === false || $response === false) {
            $lastError = error_get_last();
            $message = is_array($lastError)
                ? $lastError['message']
                : 'Unknown error';
            if ($stream !== false) {
                fclose($stream);
            }
            throw new NetworkErrorException($message . ' - ' . $url);
        }

        $meta = stream_get_meta_data($stream);
        fclose($stream);

        if (!empty($meta['timed_out'])) {
            throw new NetworkErrorException('Read timed out - ' . $url);
        }

        // The last status line is the final answer (earlier ones belong to redirects).
        $statusCode = 0;
        foreach ((array) ($meta['wrapper_data'] ?? []) as $headerLine) {
            if (is_string($headerLine) && preg_match('/^HTTP\/[\d.]+\s+(\d{3})/', $headerLine, $matches)) {
                $statusCode = (int) $matches[1];
            }
        }

        if ($statusCode >= 400) {
            $this->throwForHttpError($statusCode, $url, $response);
        }

        return $response;
    }
}