<?php

declare(strict_types=1);

namespace GenderApi\Client;

use GenderApi\Client\Downloader\FileGetContents;
use GenderApi\Client\Downloader\NetworkErrorException;
use GenderApi\Client\Result\SingleName;
use GenderApiTest\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests for Query class (API v2)
 */
class QueryTest extends TestCase
{
    #[Test]
    public function testBodyParams(): void
    {
        $downloader = $this->createMock(FileGetContents::class);
        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');

        $query->setBodyParam('first_name', 'Sandra');
        $query->setBodyParam('country', 'US');

        $this->assertEquals([
            'first_name' => 'Sandra',
            'country' => 'US',
        ], $query->getBody());
    }

    #[Test]
    public function testEndpoint(): void
    {
        $downloader = $this->createMock(FileGetContents::class);
        $query = new Query('/mock-url', $downloader, '/gender/by-first-name');

        $this->assertEquals('/gender/by-first-name', $query->getEndpoint());

        $query->setEndpoint('/gender/by-email-address');
        $this->assertEquals('/gender/by-email-address', $query->getEndpoint());
    }

    #[Test]
    public function testExecute(): void
    {
        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willReturn('{"input":{"first_name":"johanna"},"details":{"credits_used":1,"duration":"15ms","samples":15895},"result_found":true,"first_name":"Johanna","probability":0.98,"gender":"female"}');

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');
        $query->setBodyParam('first_name', 'johanna');

        $result = new SingleName();
        $query->execute($result);

        $this->assertEquals('female', $result->getGender());
    }

    #[Test]
    public function testExecuteWithError(): void
    {
        $this->expectException(ApiException::class);

        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willReturn('{"errmsg":"limit reached","errno":30}');

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');
        $query->setBodyParam('first_name', 'markus');

        $result = new SingleName();
        $query->execute($result);
    }

    #[Test]
    public function testExecuteWithProblemDetailsBody(): void
    {
        // Servers that do not answer 4xx yet send the problem-details body with HTTP 200
        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willReturn('{"status":400,"title":"invalid-country-code","detail":"The given country code is not valid.","type":"https://gender-api.com/en/api-docs/v2/index/problem-details/invalid-country-code","input":{"first_name":"markus","country":"XX"}}');

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');
        $query->setBodyParam('first_name', 'markus');

        try {
            $query->execute(new SingleName());
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertEquals('The given country code is not valid.', $e->getMessage());
            $this->assertEquals(400, $e->getCode());
            $this->assertEquals('invalid-country-code', $e->getErrorCode());
        }
    }

    #[Test]
    public function testExecuteWithProblemDetailsBodyWithoutDetail(): void
    {
        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willReturn('{"status":400,"title":"mandatory-parameter-missing"}');

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');

        try {
            $query->execute(new SingleName());
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertEquals('mandatory-parameter-missing', $e->getMessage());
            $this->assertEquals('mandatory-parameter-missing', $e->getErrorCode());
        }
    }

    #[Test]
    public function testExecuteWithApiExceptionFromDownloader(): void
    {
        // Limit exceeded: 401 with a problem-details body, thrown by the downloader
        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willThrowException(ApiException::fromProblemDetails(
                json_decode('{"status":401,"title":"limit-exceeded","detail":"Your account has no requests left."}')
            ));

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');

        try {
            $query->execute(new SingleName());
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertEquals(401, $e->getCode());
            $this->assertEquals('limit-exceeded', $e->getErrorCode());
        }
    }

    #[Test]
    public function testExecuteWithNetworkError(): void
    {
        $this->expectException(NetworkErrorException::class);

        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willThrowException(new NetworkErrorException('Connection refused'));

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');
        $query->execute(new SingleName());
    }

    #[Test]
    public function testResultWithTitleButNoStatusIsNotAnError(): void
    {
        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willReturn('{"title":"Mr","input":{"first_name":"johanna"},"details":{"credits_used":1,"duration":"15ms","samples":15895},"result_found":true,"first_name":"Johanna","probability":0.98,"gender":"female"}');

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');
        $result = new SingleName();
        $query->execute($result);

        $this->assertEquals('female', $result->getGender());
    }

    #[Test]
    public function testExecuteWithInvalidJson(): void
    {
        $this->expectException(RuntimeException::class);

        $downloader = $this->createMock(FileGetContents::class);
        $downloader->method('request')
            ->willReturn('503 internal server error');

        $query = new Query('/mock-url/', $downloader, '/gender/by-first-name');
        $query->setBodyParam('first_name', 'markus');

        $result = new SingleName();
        $query->execute($result);
    }
}