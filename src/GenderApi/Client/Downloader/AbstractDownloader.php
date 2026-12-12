<?php

declare(strict_types=1);

namespace GenderApi\Client\Downloader;

use GenderApi\Client\ApiException;
use GenderApi\Client\InvalidArgumentException;

/**
 * Abstract base class for HTTP downloaders
 */
abstract class AbstractDownloader
{
    protected ?string $proxyHost = null;

    protected ?int $proxyPort = null;

    protected ?string $apiKey = null;

    /**
     * Execute an HTTP request
     *
     * @param string $url The URL to request
     * @param string $method HTTP method (GET or POST)
     * @param array<string, mixed>|null $body JSON body for POST requests
     * @return string Response body
     * @throws ApiException on 4xx answers with a problem-details body
     * @throws NetworkErrorException
     */
    abstract public function request(string $url, string $method = 'GET', ?array $body = null): string;

    /**
     * Set the API key for Bearer authentication
     */
    public function setApiKey(string $apiKey): void
    {
        $this->apiKey = $apiKey;
    }

    /**
     * Get the API key
     */
    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    /**
     * Set a proxy server for every request.
     *
     * @throws InvalidArgumentException
     */
    public function setProxy(?string $host = null, ?int $port = null): void
    {
        if ($host === null) {
            $this->proxyHost = null;
            $this->proxyPort = null;
            return;
        }

        $this->proxyHost = $host;
        $this->proxyPort = $port ?? 3128;
    }

    public function getProxy(): ?string
    {
        if ($this->proxyHost !== null) {
            return $this->proxyHost . ':' . $this->proxyPort;
        }

        return null;
    }

    /**
     * Turn an HTTP error status (>= 400) into an exception.
     *
     * A 4xx answer with an RFC 7807 problem-details JSON body (e.g. invalid country code or
     * limit exceeded) is an API error and becomes an ApiException. Everything else (5xx, proxy
     * or gateway pages, non-JSON bodies) is a transport problem and becomes a NetworkErrorException.
     *
     * @throws ApiException
     * @throws NetworkErrorException
     */
    protected function throwForHttpError(int $statusCode, string $url, string $response): void
    {
        if ($statusCode >= 400 && $statusCode < 500) {
            $apiException = ApiException::fromProblemDetails(json_decode($response));
            if ($apiException !== null) {
                throw $apiException;
            }
        }

        throw new NetworkErrorException('HTTP ' . $statusCode . ' - ' . $url . ' - ' . $response);
    }

    /**
     * Build authorization headers
     *
     * @return array<string>
     */
    protected function getAuthHeaders(): array
    {
        $headers = [
            'User-Agent: gender-api-client/2.0',
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        if ($this->apiKey !== null) {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }

        return $headers;
    }
}