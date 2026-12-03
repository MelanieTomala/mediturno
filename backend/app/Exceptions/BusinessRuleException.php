<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Domain rule violation (e.g. slot taken, cancellation window closed).
 *
 * Rendered as: { "message": ..., "code": ..., ...$extra } with the given HTTP status.
 * Use 409 for scheduling conflicts and 422 for other business rules.
 */
class BusinessRuleException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra  Additional payload merged into the response (e.g. "conflicts").
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function conflict(string $message, string $errorCode, array $extra = []): self
    {
        return new self($message, $errorCode, 409, $extra);
    }

    public static function unprocessable(string $message, string $errorCode, array $extra = []): self
    {
        return new self($message, $errorCode, 422, $extra);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            ...$this->extra,
        ], $this->status);
    }
}
