<?php

declare(strict_types=1);

namespace GenderApi\Client;

/**
 * Exception thrown when the API returns an error
 *
 * For RFC 7807 problem-details answers (API v2) the exception code is the "status" of the
 * problem (e.g. 400 or 401), the message is the "detail" (falling back to the "title") and the
 * machine-readable error id (e.g. "invalid-country-code" or "limit-exceeded") is available
 * via getErrorCode().
 */
class ApiException extends Exception
{
    private ?string $errorCode = null;

    private ?string $type = null;

    /** @var array<string, mixed> */
    private array $problemDetails = [];

    /**
     * Machine-readable error id of the problem ("title" of the problem-details body),
     * e.g. "invalid-country-code". Null for errors that do not carry one.
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * Link to the error description ("type" of the problem-details body), if any
     */
    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * The complete problem-details body as array (includes extension members like "upgrade_url")
     *
     * @return array<string, mixed>
     */
    public function getProblemDetails(): array
    {
        return $this->problemDetails;
    }

    /**
     * Create an exception from a decoded JSON body, if the body is an RFC 7807 problem-details
     * object: an object with a non-empty string "title" and a numeric "status".
     * Returns null for everything else, so regular results are never mistaken for errors.
     */
    public static function fromProblemDetails(mixed $decoded): ?self
    {
        if (!$decoded instanceof \stdClass) {
            return null;
        }

        if (!isset($decoded->title) || !is_string($decoded->title) || $decoded->title === '') {
            return null;
        }

        if (!isset($decoded->status) || !is_numeric($decoded->status)) {
            return null;
        }

        $detail = isset($decoded->detail) && is_string($decoded->detail) ? $decoded->detail : '';
        $message = $detail !== '' ? $detail : $decoded->title;

        $exception = new self($message, (int) $decoded->status);
        $exception->errorCode = $decoded->title;
        $exception->type = isset($decoded->type) && is_string($decoded->type) ? $decoded->type : null;
        $exception->problemDetails = (array) $decoded;

        return $exception;
    }
}
