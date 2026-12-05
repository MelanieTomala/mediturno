<?php

namespace App\Exceptions;

use App\Modules\Tenancy\Exceptions\MissingTenantContextException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every API error with the uniform contract defined in docs/api.md:
 * { "message": string, "code": string, "errors"?: { field: string[] } }.
 */
class ApiExceptionRenderer
{
    private const HTTP_CODES = [
        401 => 'UNAUTHENTICATED',
        403 => 'FORBIDDEN',
        404 => 'NOT_FOUND',
        405 => 'METHOD_NOT_ALLOWED',
        409 => 'CONFLICT',
        422 => 'VALIDATION_ERROR',
        429 => 'TOO_MANY_REQUESTS',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof BusinessRuleException => $e->render(),

            $e instanceof MissingTenantContextException => response()->json([
                'message' => 'Tenant context is required for this operation.',
                'code' => 'TENANT_CONTEXT_MISSING',
            ], 500),

            $e instanceof ValidationException => response()->json([
                'message' => $e->getMessage(),
                'code' => 'VALIDATION_ERROR',
                'errors' => $e->errors(),
            ], $e->status),

            $e instanceof AuthenticationException => $this->json('Unauthenticated.', 401),

            $e instanceof HttpExceptionInterface => $this->json(
                $this->httpMessage($e),
                $e->getStatusCode(),
                $e->getHeaders(),
            ),

            default => null, // Let Laravel render 500s (with debug info only when APP_DEBUG=true).
        };
    }

    private function httpMessage(HttpExceptionInterface $e): string
    {
        $message = $e instanceof Throwable ? $e->getMessage() : '';

        // Hide internal details such as "No query results for model [App\Models\X] 1".
        if ($e->getStatusCode() === 404 || $message === '') {
            return match ($e->getStatusCode()) {
                403 => 'This action is unauthorized.',
                404 => 'Resource not found.',
                429 => 'Too many requests.',
                default => 'HTTP error.',
            };
        }

        return $message;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function json(string $message, int $status, array $headers = []): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => self::HTTP_CODES[$status] ?? 'HTTP_ERROR',
        ], $status, $headers);
    }
}
