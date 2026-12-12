<?php

declare(strict_types=1);

namespace GenderApi\Client\Downloader;

use GenderApi\Client\ApiException;
use GenderApiTest\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests for the HTTP error handling shared by the downloaders (API v2)
 */
class AbstractDownloaderTest extends TestCase
{
    private function createDownloader(): AbstractDownloader
    {
        return new class extends AbstractDownloader {
            public function request(string $url, string $method = 'GET', ?array $body = null): string
            {
                return '';
            }

            public function fail(int $statusCode, string $url, string $response): void
            {
                $this->throwForHttpError($statusCode, $url, $response);
            }
        };
    }

    #[Test]
    public function testProblemDetailsWith400ThrowsApiException(): void
    {
        $body = '{"status":400,"title":"invalid-country-code","detail":"The given country code is not valid.","type":"https://gender-api.com/en/api-docs/v2/index/problem-details/invalid-country-code","input":{"first_name":"markus","country":"XX"}}';

        try {
            $this->createDownloader()->fail(400, 'https://gender-api.com/v2/gender/by-first-name', $body);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertEquals('The given country code is not valid.', $e->getMessage());
            $this->assertEquals(400, $e->getCode());
            $this->assertEquals('invalid-country-code', $e->getErrorCode());
            $this->assertEquals(
                'https://gender-api.com/en/api-docs/v2/index/problem-details/invalid-country-code',
                $e->getType()
            );
            $this->assertEquals('markus', $e->getProblemDetails()['input']->first_name);
        }
    }

    #[Test]
    public function testProblemDetailsWithoutDetailFallsBackToTitle(): void
    {
        try {
            $this->createDownloader()->fail(400, 'https://gender-api.com/v2/gender/by-first-name', '{"status":400,"title":"invalid-json","detail":""}');
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertEquals('invalid-json', $e->getMessage());
            $this->assertEquals('invalid-json', $e->getErrorCode());
        }
    }

    #[Test]
    public function testLimitExceededWith401ThrowsApiException(): void
    {
        $body = '{"status":401,"title":"limit-exceeded","detail":"Your account has no requests left.","upgrade_url":"https://gender-api.com/en/account/upgrade"}';

        try {
            $this->createDownloader()->fail(401, 'https://gender-api.com/v2/gender/by-first-name', $body);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertEquals('Your account has no requests left.', $e->getMessage());
            $this->assertEquals(401, $e->getCode());
            $this->assertEquals('limit-exceeded', $e->getErrorCode());
            $this->assertEquals('https://gender-api.com/en/account/upgrade', $e->getProblemDetails()['upgrade_url']);
        }
    }

    #[Test]
    public function testNonJsonErrorBodyThrowsNetworkErrorException(): void
    {
        $this->expectException(NetworkErrorException::class);
        $this->expectExceptionMessage('HTTP 400 - https://gender-api.com/v2/gender/by-first-name - Bad Request');

        $this->createDownloader()->fail(400, 'https://gender-api.com/v2/gender/by-first-name', 'Bad Request');
    }

    #[Test]
    public function testJsonWithoutProblemDetailsThrowsNetworkErrorException(): void
    {
        $this->expectException(NetworkErrorException::class);

        $this->createDownloader()->fail(404, 'https://gender-api.com/v2/gender/by-first-name', '{"message":"not found"}');
    }

    #[Test]
    public function testServerErrorWithProblemDetailsStaysNetworkErrorException(): void
    {
        $this->expectException(NetworkErrorException::class);

        $this->createDownloader()->fail(
            503,
            'https://gender-api.com/v2/gender/by-first-name',
            '{"status":503,"title":"generic-error","detail":"Service unavailable"}'
        );
    }
}
