<?php

namespace App\Cms\Api;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Понятный ответ об ошибке: {"error": {"code": "not_found", "message": "..."}}. */
class ApiError extends RuntimeException
{
    public function __construct(protected int $status, protected string $name, string $message)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return self::response($this->status, $this->name, $this->getMessage());
    }

    public function report(): bool
    {
        return true;
    }

    public static function response(int $status, string $name, string $message, array $headers = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $name, 'message' => $message]], $status, $headers + ['Cache-Control' => 'no-store']);
    }
}
