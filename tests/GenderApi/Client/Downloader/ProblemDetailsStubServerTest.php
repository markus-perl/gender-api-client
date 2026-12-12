<?php

declare(strict_types=1);

namespace GenderApi\Client\Downloader;

use GenderApi\Client\ApiException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real downloaders (Curl, FileGetContents) against a local `php -S` stub that answers like the
 * Gender-API v2 error paths: a 4xx problem-details body must become an ApiException, anything else stays
 * a NetworkErrorException.
 */
class ProblemDetailsStubServerTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) stream_socket_get_name($socket, false), strrpos((string) stream_socket_get_name($socket, false), ':') + 1);
        fclose($socket);

        $command = sprintf(
            '%s -S 127.0.0.1:%d %s',
            escapeshellarg(PHP_BINARY),
            $port,
            escapeshellarg(__DIR__ . '/fixtures/problem-stub.php')
        );
        self::$server = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::$baseUrl = 'http://127.0.0.1:' . $port;

        // Wait until the stub accepts connections.
        for ($i = 0; $i < 50; $i++) {
            $connection = @fsockopen('127.0.0.1', $port);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(100000);
        }

        self::fail('The php -S stub server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    /** @return array<string, array{AbstractDownloader}> */
    public static function downloaders(): array
    {
        return [
            'curl' => [new Curl()],
            'file_get_contents' => [new FileGetContents()],
        ];
    }

    #[DataProvider('downloaders')]
    public function testSuccessReturnsBody(AbstractDownloader $downloader): void
    {
        $downloader->setApiKey('test');

        $this->assertStringContainsString('"gender":"male"', $downloader->request(self::$baseUrl . '/ok', 'POST', ['first_name' => 'Markus']));
    }

    #[DataProvider('downloaders')]
    public function testProblemDetails400ThrowsApiException(AbstractDownloader $downloader): void
    {
        $downloader->setApiKey('test');

        try {
            $downloader->request(self::$baseUrl . '/invalid-country', 'POST', ['first_name' => 'Markus', 'country' => 'XX']);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->getCode());
            $this->assertSame('invalid-country-code', $e->getErrorCode());
            $this->assertSame('The given country code is not valid.', $e->getMessage());
        }
    }

    #[DataProvider('downloaders')]
    public function testLimitExceeded401ThrowsApiException(AbstractDownloader $downloader): void
    {
        $downloader->setApiKey('test');

        try {
            $downloader->request(self::$baseUrl . '/limit-exceeded', 'GET');
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->getCode());
            $this->assertSame('limit-exceeded', $e->getErrorCode());
        }
    }

    #[DataProvider('downloaders')]
    public function testHtmlErrorPageThrowsNetworkErrorException(AbstractDownloader $downloader): void
    {
        $downloader->setApiKey('test');

        $this->expectException(NetworkErrorException::class);
        $downloader->request(self::$baseUrl . '/html-error', 'GET');
    }
}
