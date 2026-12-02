<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiSummarizationException extends Exception
{
    public function __construct(
        string $message = 'Unable to summarize clinical notes at this time.',
        int $code = 502,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => 'AI_SUMMARIZATION_FAILED',
            'message' => $this->getMessage(),
        ], 502);
    }
}
